<?php

namespace Tests\Feature;

use App\Models\Congregation;
use App\Models\Department;
use App\Models\EditLock;
use App\Models\User;
use App\Models\Volunteer;
use App\Support\EditLockService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** F-10 and the T-005 follow-ups: predictable edit locks. */
class EditLockRobustnessTest extends TestCase
{
    use RefreshDatabase;

    private EditLockService $locks;

    protected function setUp(): void
    {
        parent::setUp();
        $this->locks = app(EditLockService::class);
    }

    public function test_an_admins_page_leave_beacon_does_not_remove_someone_elses_lock(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $uma = User::factory()->create();
        $volunteer = Volunteer::factory()->create();

        // The admin's lease expired (sleeping laptop) and Uma took over.
        $this->locks->acquire($volunteer, $admin);
        EditLock::query()->update(['expires_at' => now()->subMinute()]);
        $this->locks->acquire($volunteer, $uma);

        // The admin's tab then fires its pagehide release (no force flag).
        $this->actingAs($admin)->deleteJson(route('volunteers.lock.destroy', $volunteer))->assertOk();

        $this->assertSame($uma->id, EditLock::sole()->user_id);
        $this->actingAs($uma)->postJson(route('volunteers.lock.heartbeat', $volunteer))->assertJson(['ok' => true]);
    }

    public function test_only_admins_can_force_unlock(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $volunteer = Volunteer::factory()->create();
        $this->locks->acquire($volunteer, $owner);

        $this->actingAs($other)->deleteJson(route('volunteers.lock.destroy', [$volunteer, 'force' => 1]))->assertOk();
        $this->assertDatabaseCount('edit_locks', 1);

        $admin = User::factory()->create(['is_admin' => true]);
        $this->actingAs($admin)->deleteJson(route('volunteers.lock.destroy', [$volunteer, 'force' => 1]))->assertOk();
        $this->assertDatabaseCount('edit_locks', 0);
    }

    /** @return array<string, array{0: string, 1: \Closure}> */
    public static function lockables(): array
    {
        return [
            'volunteer' => ['volunteers', fn () => Volunteer::factory()->create(['first_name' => 'Old'])],
            'congregation' => ['congregations', fn () => Congregation::factory()->create(['name' => 'Old'])],
            'department' => ['departments', fn () => tap(Department::factory()->create(['name' => 'Old']), fn ($d) => $d->overseers()->create(['name' => 'Bro A']))],
        ];
    }

    private function updatePayload(string $resource): array
    {
        return match ($resource) {
            'volunteers' => ['first_name' => 'New', 'last_name' => 'Name', 'status' => 'waiting', 'departments' => [Department::factory()->create()->id], 'version' => 0],
            'congregations' => ['name' => 'New', 'version' => 0],
            'departments' => ['name' => 'New', 'overseers' => [['name' => 'Bro A']], 'version' => 0],
        };
    }

    private function nameOf(Model $model): string
    {
        return $model->fresh()->first_name ?? $model->fresh()->name;
    }

    #[DataProvider('lockables')]
    public function test_a_stale_tab_cannot_save_while_someone_else_holds_the_lock(string $resource, \Closure $make): void
    {
        $stale = User::factory()->create();
        $holder = User::factory()->create(['name' => 'Holly Holder']);
        $model = $make();
        $this->locks->acquire($model, $holder);

        $this->actingAs($stale)
            ->from(route("{$resource}.edit", $model))
            ->put(route("{$resource}.update", $model), $this->updatePayload($resource))
            ->assertRedirect(route("{$resource}.edit", $model))
            ->assertSessionHas('error', fn ($message) => str_contains($message, 'Holly Holder is editing this now'));

        $this->assertSame('Old', $this->nameOf($model));
    }

    #[DataProvider('lockables')]
    public function test_saving_works_when_the_lock_is_yours_or_free(string $resource, \Closure $make): void
    {
        $user = User::factory()->create();
        $model = $make();

        // Free (e.g. an expired lease nobody took over): the version check still guards it.
        $this->actingAs($user)->put(route("{$resource}.update", $model), $this->updatePayload($resource))
            ->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->assertSame('New', $this->nameOf($model));
    }

    public function test_simultaneous_acquire_returns_the_winners_lock_instead_of_a_500(): void
    {
        $winner = User::factory()->create();
        $loser = User::factory()->create();
        $volunteer = Volunteer::factory()->create();
        $this->locks->acquire($volunteer, $winner);

        // Simulate the race: the loser's first look happens before the winner's row is
        // visible (SQLite ignores lockForUpdate), so its insert hits the unique index.
        $racing = new class(120) extends EditLockService
        {
            public int $calls = 0;

            public function current(Model $lockable, bool $lockForUpdate = false): ?EditLock
            {
                return ++$this->calls === 1 ? null : parent::current($lockable, $lockForUpdate);
            }
        };

        $lock = $racing->acquire($volunteer, $loser);

        $this->assertSame($winner->id, $lock->user_id);
        $this->assertDatabaseCount('edit_locks', 1);
    }

    public function test_lock_endpoints_answer_fetch_callers_with_json_errors(): void
    {
        $volunteer = Volunteer::factory()->create();

        // Signed out: JSON 401 instead of a redirect to the login page.
        $this->getJson(route('volunteers.lock.show', $volunteer))->assertUnauthorized()->assertJsonStructure(['message']);
        $this->postJson(route('volunteers.lock.heartbeat', $volunteer))->assertUnauthorized();

        // Missing record: JSON 404.
        $this->actingAs(User::factory()->create())->getJson('/volunteers/999999/lock')->assertNotFound()->assertJsonStructure(['message']);
    }

    public function test_a_lost_heartbeat_reports_ok_false_and_the_page_has_the_warning_region(): void
    {
        $me = User::factory()->create();
        $volunteer = Volunteer::factory()->create();

        $html = $this->actingAs($me)->get(route('volunteers.edit', $volunteer))->getContent();
        $this->assertStringContainsString('<div data-edit-lock-lost role="alert"></div>', $html);
        $this->assertStringContainsString('<template id="edit-lock-lost-message">', $html);
        $this->assertStringContainsString('data-edit-lock-reload', $html);

        // An admin force-unlocks and someone else opens the record.
        EditLock::query()->delete();
        $this->locks->acquire($volunteer, User::factory()->create());

        $this->actingAs($me)->postJson(route('volunteers.lock.heartbeat', $volunteer))->assertJson(['ok' => false]);
    }
}
