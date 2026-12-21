<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/** T-070: share-link changes are written to the activity log, never with secrets. */
class ShareLinkActivityTest extends TestCase
{
    use RefreshDatabase;

    private const PASSPHRASE = 'correct horse battery';

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /** Share-link entries for the department, oldest first. */
    private function shareEntries(Department $department)
    {
        return Activity::query()
            ->where('subject_type', $department->getMorphClass())
            ->where('subject_id', $department->id)
            ->where('description', 'like', '%share%')
            ->oldest('id')
            ->get();
    }

    private function assertOneEntry(Department $department, User $user, string $description): Activity
    {
        $entries = $this->shareEntries($department);
        $this->assertCount(1, $entries, 'Expected exactly one share-link entry.');

        $entry = $entries->first();
        $this->assertSame($description, $entry->description);
        $this->assertSame('updated', $entry->event);
        $this->assertTrue($entry->causer->is($user));
        $this->assertNotNull($entry->created_at);

        return $entry;
    }

    /** Nothing in the activity table may contain the token, the passphrase or its hash. */
    private function assertNoSecretsLogged(array $secrets): void
    {
        $dump = Activity::all()->map(fn (Activity $a) => json_encode($a->getAttributes()))->implode("\n");

        foreach (array_filter($secrets) as $secret) {
            $this->assertStringNotContainsString($secret, $dump);
        }
    }

    public function test_generating_a_link_is_logged(): void
    {
        $department = Department::factory()->create();
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('departments.share.store', $department))->assertRedirect();

        $this->assertOneEntry($department, $user, 'generated a share link');
        $this->assertNoSecretsLogged([$department->refresh()->share_token]);
    }

    public function test_rotating_a_link_is_logged(): void
    {
        $department = Department::factory()->create(['share_token' => str_repeat('a', 48)]);
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('departments.share.store', $department))->assertRedirect();

        $this->assertOneEntry($department, $user, 'rotated the share link');
        $this->assertNoSecretsLogged([str_repeat('a', 48), $department->refresh()->share_token]);
    }

    public function test_revoking_a_link_is_logged(): void
    {
        $hash = Hash::make(self::PASSPHRASE);
        $department = Department::factory()->create([
            'share_token' => str_repeat('b', 48),
            'share_passphrase_hash' => $hash,
            'share_expires_on' => '2099-01-01',
        ]);
        $user = User::factory()->create();

        $this->actingAs($user)->delete(route('departments.share.destroy', $department))->assertRedirect();

        $this->assertOneEntry($department, $user, 'revoked the share link');
        $this->assertNoSecretsLogged([str_repeat('b', 48), self::PASSPHRASE, $hash]);
    }

    public function test_revoking_when_there_is_no_link_logs_nothing(): void
    {
        $department = Department::factory()->create();

        $this->actingAs(User::factory()->create())->delete(route('departments.share.destroy', $department));

        $this->assertCount(0, $this->shareEntries($department));
    }

    public function test_setting_a_passphrase_is_logged(): void
    {
        $department = Department::factory()->create(['share_token' => str_repeat('c', 48)]);
        $user = User::factory()->create();

        $this->actingAs($user)->put(route('departments.share.update', $department), ['passphrase' => self::PASSPHRASE])->assertRedirect();

        $this->assertOneEntry($department, $user, 'set a share-link passphrase');
        $this->assertNoSecretsLogged([str_repeat('c', 48), self::PASSPHRASE, $department->refresh()->share_passphrase_hash]);
    }

    public function test_changing_a_passphrase_is_logged(): void
    {
        $old = Hash::make('old passphrase');
        $department = Department::factory()->create(['share_token' => str_repeat('d', 48), 'share_passphrase_hash' => $old]);
        $user = User::factory()->create();

        $this->actingAs($user)->put(route('departments.share.update', $department), ['passphrase' => self::PASSPHRASE])->assertRedirect();

        $this->assertOneEntry($department, $user, 'changed the share-link passphrase');
        $this->assertNoSecretsLogged([str_repeat('d', 48), 'old passphrase', $old, self::PASSPHRASE, $department->refresh()->share_passphrase_hash]);
    }

    public function test_removing_a_passphrase_is_logged(): void
    {
        $hash = Hash::make(self::PASSPHRASE);
        $department = Department::factory()->create(['share_token' => str_repeat('e', 48), 'share_passphrase_hash' => $hash]);
        $user = User::factory()->create();

        $this->actingAs($user)->put(route('departments.share.update', $department), ['passphrase' => ''])->assertRedirect();

        $this->assertOneEntry($department, $user, 'removed the share-link passphrase');
        $this->assertNoSecretsLogged([str_repeat('e', 48), self::PASSPHRASE, $hash]);
    }

    public function test_removing_a_passphrase_that_was_never_set_logs_nothing(): void
    {
        $department = Department::factory()->create(['share_token' => str_repeat('f', 48)]);

        $this->actingAs(User::factory()->create())->put(route('departments.share.update', $department), ['passphrase' => '']);

        $this->assertCount(0, $this->shareEntries($department));
    }

    public function test_a_rejected_passphrase_logs_nothing(): void
    {
        $department = Department::factory()->create(['share_token' => str_repeat('g', 48)]);

        $this->actingAs(User::factory()->create())->put(route('departments.share.update', $department), ['passphrase' => 'short'])
            ->assertSessionHasErrors('passphrase');

        $this->assertCount(0, $this->shareEntries($department));
    }

    public function test_setting_changing_and_clearing_the_expiry_are_logged_with_the_dates(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-01 12:00', 'UTC'));
        $department = Department::factory()->create(['share_token' => str_repeat('h', 48)]);
        $user = User::factory()->create();
        $route = route('departments.share.expiry', $department);

        $this->actingAs($user)->put($route, ['share_expires_on' => '2026-12-20'])->assertRedirect();
        $entry = $this->assertOneEntry($department, $user, 'set a share-link expiry date');
        $this->assertSame(['share_expires_on' => '2026-12-20'], $entry->attribute_changes['attributes']);
        $this->assertSame(['share_expires_on' => null], $entry->attribute_changes['old']);
        $entry->delete();

        // Saving the same date again changes nothing.
        $this->actingAs($user)->put($route, ['share_expires_on' => '2026-12-20'])->assertRedirect();
        $this->assertCount(0, $this->shareEntries($department));

        $this->actingAs($user)->put($route, ['share_expires_on' => '2026-12-27'])->assertRedirect();
        $entry = $this->assertOneEntry($department, $user, 'changed the share-link expiry date');
        $this->assertSame(['share_expires_on' => '2026-12-27'], $entry->attribute_changes['attributes']);
        $this->assertSame(['share_expires_on' => '2026-12-20'], $entry->attribute_changes['old']);
        $entry->delete();

        $this->actingAs($user)->put($route, ['share_expires_on' => ''])->assertRedirect();
        $entry = $this->assertOneEntry($department, $user, 'removed the share-link expiry date');
        $this->assertSame(['share_expires_on' => null], $entry->attribute_changes['attributes']);
        $this->assertSame(['share_expires_on' => '2026-12-27'], $entry->attribute_changes['old']);

        $this->assertNoSecretsLogged([str_repeat('h', 48)]);
    }

    public function test_entries_read_well_in_the_activity_log(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-01 12:00', 'UTC'));
        $department = Department::factory()->create(['name' => 'Parking']);
        $user = User::factory()->create(['name' => 'Desk Person']);

        $this->actingAs($user)->post(route('departments.share.store', $department));
        $this->actingAs($user)->put(route('departments.share.update', $department), ['passphrase' => self::PASSPHRASE]);
        $this->actingAs($user)->put(route('departments.share.expiry', $department), ['share_expires_on' => '2026-12-20']);
        $token = $department->refresh()->share_token;

        // Department entries are visible to every signed-in user, not only admins (D-005).
        $this->actingAs(User::factory()->create(['is_admin' => false]))->get(route('activity.index'))
            ->assertOk()
            ->assertSeeInOrder(['Set a share-link expiry date', 'share expires on:', '2026-12-20'])
            ->assertSee('Set a share-link passphrase')
            ->assertSee('Generated a share link')
            ->assertSee('Desk Person')
            ->assertSee('Parking')
            ->assertDontSee($token)
            ->assertDontSee(self::PASSPHRASE);
    }

    public function test_the_admin_passphrase_field_is_masked_and_labelled(): void
    {
        $department = Department::factory()->create(['share_token' => str_repeat('i', 48), 'share_token_created_at' => now()]);
        $user = User::factory()->create();

        $html = $this->actingAs($user)->get(route('departments.edit', $department))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<input type="password" id="passphrase" name="passphrase"[^>]*autocomplete="new-password"/', $html);
        $this->assertStringContainsString('<label for="passphrase"', $html);
        $this->assertMatchesRegularExpression('/id="passphrase"[^>]*aria-describedby="passphrase-hint"/', $html);
        $this->assertStringContainsString('id="passphrase-hint"', $html);
    }

    public function test_a_rejected_passphrase_is_not_flashed_to_the_session(): void
    {
        $department = Department::factory()->create(['share_token' => str_repeat('j', 48)]);

        $this->actingAs(User::factory()->create())
            ->from(route('departments.edit', $department))
            ->put(route('departments.share.update', $department), ['passphrase' => 'short'])
            ->assertSessionHasErrors('passphrase')
            ->assertSessionMissing('_old_input.passphrase');

        $this->assertStringNotContainsString('short', json_encode(session()->all()));
    }

    public function test_a_removed_expiry_reads_none_in_the_activity_log(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-01 12:00', 'UTC'));
        $department = Department::factory()->create(['share_token' => str_repeat('k', 48), 'share_expires_on' => '2026-12-20']);
        $user = User::factory()->create();

        $this->actingAs($user)->put(route('departments.share.expiry', $department), ['share_expires_on' => ''])->assertRedirect();

        $this->actingAs($user)->get(route('activity.index'))
            ->assertOk()
            ->assertSeeTextInOrder(['Removed the share-link expiry date', 'share expires on:', '2026-12-20', 'changed to', 'none']);
    }
}
