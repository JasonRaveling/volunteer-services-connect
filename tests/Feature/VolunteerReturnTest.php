<?php

namespace Tests\Feature;

use App\Models\Congregation;
use App\Models\Department;
use App\Models\User;
use App\Models\Volunteer;
use App\Support\SafeReturnPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Editing a volunteer from the dashboard's unknown-congregation list returns there (T-028). */
class VolunteerReturnTest extends TestCase
{
    use RefreshDatabase;

    private function payload(Volunteer $volunteer, array $extra = []): array
    {
        return [
            'first_name' => $volunteer->first_name,
            'last_name' => $volunteer->last_name,
            'status' => $volunteer->status,
            'congregation_id' => Congregation::factory()->create()->id,
            'departments' => [Department::factory()->create()->id],
            'version' => $volunteer->version ?? 0,
            'allow_duplicate' => 1,
        ] + $extra;
    }

    public function test_the_edit_page_carries_the_return_target_into_the_form_and_cancel_link(): void
    {
        $volunteer = Volunteer::factory()->create(['congregation_id' => null]);

        $this->actingAs(User::factory()->create())
            ->get(route('volunteers.edit', ['volunteer' => $volunteer, 'return' => '/?open=unknown']))
            ->assertOk()
            ->assertSee('<input type="hidden" name="return" value="/?open=unknown">', false)
            ->assertSee('<a href="/?open=unknown" class="', false)
            ->assertSeeInOrder(['<a href="/?open=unknown"', '>Cancel</a>'], false);
    }

    public function test_saving_goes_back_to_the_dashboard_with_the_unknown_group_open(): void
    {
        $volunteer = Volunteer::factory()->create(['congregation_id' => null]);

        $this->actingAs(User::factory()->create())
            ->put(route('volunteers.update', $volunteer), $this->payload($volunteer, ['return' => '/?open=unknown']))
            ->assertSessionHasNoErrors()
            ->assertRedirect(url('/?open=unknown'))
            ->assertSessionHas('status');

        $this->assertNotNull($volunteer->fresh()->congregation_id);
    }

    public function test_without_a_return_target_saving_goes_to_the_volunteer_list_as_before(): void
    {
        $volunteer = Volunteer::factory()->create();

        $this->actingAs(User::factory()->create())
            ->put(route('volunteers.update', $volunteer), $this->payload($volunteer))
            ->assertRedirect(route('volunteers.index'));
    }

    /** @return array<string, array{0: mixed}> */
    public static function unsafeTargets(): array
    {
        return [
            'absolute url' => ['https://evil.example/phish'],
            'protocol-relative' => ['//evil.example'],
            'backslash host' => ['/\\evil.example'],
            'slash then backslash' => ['/\\/evil.example'],
            'tab trick' => ["/\t/evil.example"],
            'javascript' => ['javascript:alert(1)'],
            'bare host' => ['evil.example'],
            'array' => [['/']],
            'too long' => ['/'.str_repeat('a', 600)],
        ];
    }

    #[DataProvider('unsafeTargets')]
    public function test_unsafe_return_targets_are_ignored(mixed $target): void
    {
        $volunteer = Volunteer::factory()->create();
        $user = User::factory()->create();

        $this->actingAs($user)
            ->put(route('volunteers.update', $volunteer), $this->payload($volunteer, ['return' => $target]))
            ->assertRedirect(route('volunteers.index'));

        if (is_string($target)) {
            $this->actingAs($user)
                ->get(route('volunteers.edit', ['volunteer' => $volunteer, 'return' => $target]))
                ->assertOk()
                ->assertDontSee('name="return"', false);
        }

        $this->assertNull(SafeReturnPath::from($target));
    }

    public function test_safe_internal_paths_are_accepted(): void
    {
        foreach (['/', '/?open=unknown', '/volunteers?q=smith', '/a?b=//c'] as $path) {
            $this->assertSame($path, SafeReturnPath::from($path));
        }

        // Not reachable through a request (TrimStrings trims input first), but rejected anyway.
        $this->assertNull(SafeReturnPath::from(' /evil'));
    }
}
