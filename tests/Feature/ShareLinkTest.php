<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\Setting;
use App\Models\User;
use App\Models\Volunteer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ShareLinkTest extends TestCase
{
    use RefreshDatabase;

    // --- management (authenticated) ---

    public function test_guests_cannot_manage_share_links(): void
    {
        $department = Department::factory()->create();

        $this->post(route('departments.share.store', $department))->assertRedirect(route('login'));
    }

    public function test_a_manager_can_generate_and_rotate_a_token(): void
    {
        $department = Department::factory()->create();
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('departments.share.store', $department))->assertRedirect();
        $first = $department->refresh()->share_token;
        $this->assertNotNull($first);
        $this->assertNotNull($department->share_token_created_at);

        $this->actingAs($user)->post(route('departments.share.store', $department))->assertRedirect();
        $this->assertNotSame($first, $department->refresh()->share_token);
    }

    public function test_a_manager_can_set_and_remove_a_passphrase(): void
    {
        $department = Department::factory()->create(['share_token' => 'tok']);
        $user = User::factory()->create();

        $this->actingAs($user)->put(route('departments.share.update', $department), ['passphrase' => 'let-me-in'])->assertRedirect();
        $this->assertTrue(Hash::check('let-me-in', $department->refresh()->share_passphrase_hash));

        $this->actingAs($user)->put(route('departments.share.update', $department), ['passphrase' => ''])->assertRedirect();
        $this->assertNull($department->refresh()->share_passphrase_hash);
    }

    public function test_a_manager_can_revoke_the_link(): void
    {
        $department = Department::factory()->create(['share_token' => 'tok', 'share_passphrase_hash' => Hash::make('x')]);
        $user = User::factory()->create();

        $this->actingAs($user)->delete(route('departments.share.destroy', $department))->assertRedirect();

        $department->refresh();
        $this->assertNull($department->share_token);
        $this->assertNull($department->share_passphrase_hash);
    }

    public function test_the_edit_page_renders_the_share_section(): void
    {
        $user = User::factory()->create();

        $without = Department::factory()->create();
        $this->actingAs($user)->get(route('departments.edit', $without))
            ->assertOk()
            ->assertSee('Shareable overseer link')
            ->assertSee('Generate share link');

        $with = Department::factory()->create(['share_token' => 'existing-token', 'share_token_created_at' => now()]);
        $this->actingAs($user)->get(route('departments.edit', $with))
            ->assertOk()
            ->assertSee('existing-token')
            ->assertSee('Rotate link');
    }

    // --- public page ---

    public function test_unknown_token_is_404(): void
    {
        $this->get(route('share.show', 'nope'))->assertNotFound();
    }

    public function test_public_page_shows_the_list_hides_internal_notes_and_is_noindex(): void
    {
        $department = Department::factory()->create(['share_token' => 'sharetoken123']);
        $volunteer = Volunteer::factory()->create([
            'first_name' => 'Pat', 'last_name' => 'Public', 'status' => 'waiting',
            'notes_public' => 'arrives Friday', 'notes_internal' => 'SECRET internal note',
        ]);
        $volunteer->departments()->attach($department);

        $response = $this->get(route('share.show', 'sharetoken123'));

        $response->assertOk()
            ->assertSee('Pat Public')
            ->assertSee('arrives Friday')          // public note shown
            ->assertDontSee('SECRET internal note'); // internal note never exposed

        $this->assertSame('noindex, nofollow', $response->headers->get('X-Robots-Tag'));
    }

    public function test_passphrase_protected_page_requires_the_passphrase(): void
    {
        $department = Department::factory()->create(['share_token' => 'prot', 'share_passphrase_hash' => Hash::make('open-sesame')]);
        $volunteer = Volunteer::factory()->create(['first_name' => 'Hidden', 'last_name' => 'Person']);
        $volunteer->departments()->attach($department);

        // Locked: the unlock form, not the list.
        $this->get(route('share.show', 'prot'))
            ->assertOk()
            ->assertSee('Enter passphrase')
            ->assertDontSee('Hidden Person');

        // Wrong passphrase is rejected.
        $this->post(route('share.unlock', 'prot'), ['passphrase' => 'wrong'])
            ->assertSessionHasErrors('passphrase');

        // Correct passphrase unlocks in this browser (a cookie since T-112; the test
        // client doesn't keep cookies by itself).
        $unlock = $this->post(route('share.unlock', 'prot'), ['passphrase' => 'open-sesame'])
            ->assertRedirect(route('share.show', 'prot'));

        $this->withCookie('share_unlock', $unlock->getCookie('share_unlock')->getValue())
            ->get(route('share.show', 'prot'))
            ->assertOk()
            ->assertSee('Hidden Person');
    }

    // --- passphrase minimum ---

    public function test_passphrase_must_be_at_least_8_characters(): void
    {
        $department = Department::factory()->create(['share_token' => 'tok']);
        $user = User::factory()->create();

        $this->actingAs($user)->from(route('departments.edit', $department))
            ->put(route('departments.share.update', $department), ['passphrase' => '1234567'])
            ->assertRedirect(route('departments.edit', $department))
            ->assertSessionHasErrors('passphrase');
        $this->assertNull($department->refresh()->share_passphrase_hash);

        $this->actingAs($user)->put(route('departments.share.update', $department), ['passphrase' => '12345678'])
            ->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('12345678', $department->refresh()->share_passphrase_hash));
    }

    public function test_passphrase_error_is_shown_and_tied_to_the_field(): void
    {
        $department = Department::factory()->create(['share_token' => 'tok', 'share_token_created_at' => now()]);
        $user = User::factory()->create();

        $this->actingAs($user)->from(route('departments.edit', $department))
            ->followingRedirects()
            ->put(route('departments.share.update', $department), ['passphrase' => 'short'])
            ->assertSee('id="passphrase-error"', false)
            ->assertSee('aria-describedby="passphrase-error passphrase-hint"', false)
            ->assertSee('The passphrase must be at least 8 characters.');
    }

    // --- department scope (D-003) ---

    public function test_public_page_never_shows_a_volunteers_other_departments(): void
    {
        $shared = Department::factory()->create(['name' => 'Attendant Dept', 'share_token' => 'scope-token']);
        $other = Department::factory()->create(['name' => 'Secret Parking Dept']);
        $volunteer = Volunteer::factory()->create(['first_name' => 'Dana', 'last_name' => 'Both', 'status' => 'approved']);
        $volunteer->departments()->attach([$shared->id, $other->id]);
        $outsider = Volunteer::factory()->create(['first_name' => 'Olly', 'last_name' => 'Outsider']);
        $outsider->departments()->attach($other);

        $this->get(route('share.show', 'scope-token'))
            ->assertOk()
            ->assertSee('Dana Both')
            ->assertDontSee('Secret Parking Dept')
            ->assertDontSee('Olly Outsider');
    }

    // --- expiry ---

    public function test_expiry_boundaries_use_the_settings_timezone(): void
    {
        Setting::set('timezone', 'America/Chicago');
        // 03:00 UTC on Dec 12 is still Dec 11 in Chicago.
        Carbon::setTestNow(Carbon::parse('2026-12-12 03:00:00', 'UTC'));

        $department = Department::factory()->create(['share_token' => 'tz-token', 'share_expires_on' => '2026-12-11']);
        $this->get(route('share.show', 'tz-token'))->assertOk();

        Carbon::setTestNow(Carbon::parse('2026-12-12 06:00:00', 'UTC')); // Dec 12, 00:00 Chicago
        $this->get(route('share.show', 'tz-token'))->assertStatus(410);

        Carbon::setTestNow();
        $this->assertTrue($department->refresh()->shareLinkExpired());
    }

    public function test_link_works_on_its_expiry_day_and_with_no_expiry(): void
    {
        $today = Department::shareToday();
        Department::factory()->create(['share_token' => 'today-token', 'share_expires_on' => $today]);
        Department::factory()->create(['share_token' => 'future-token', 'share_expires_on' => Carbon::parse($today)->addDay()->toDateString()]);
        Department::factory()->create(['share_token' => 'open-token', 'share_expires_on' => null]);

        $this->get(route('share.show', 'today-token'))->assertOk();
        $this->get(route('share.show', 'future-token'))->assertOk();
        $this->get(route('share.show', 'open-token'))->assertOk();
    }

    public function test_expired_link_shows_the_expired_page_without_department_data(): void
    {
        $yesterday = Carbon::parse(Department::shareToday())->subDay()->toDateString();
        $department = Department::factory()->create([
            'name' => 'Expired Dept', 'share_token' => 'old-token', 'share_expires_on' => $yesterday,
            'share_passphrase_hash' => Hash::make('open-sesame'),
        ]);
        $volunteer = Volunteer::factory()->create(['first_name' => 'Gone', 'last_name' => 'Person']);
        $volunteer->departments()->attach($department);

        $response = $this->get(route('share.show', 'old-token'));
        $response->assertStatus(410)
            ->assertSee('<h1', false)
            ->assertSee('This link has expired')
            ->assertSee('If you still need it, ask the Information &amp; Volunteer Services desk for a new link.', false)
            ->assertSeeText('If you still need it, ask the Information & Volunteer Services desk for a new link.')
            ->assertDontSee('Expired Dept')
            ->assertDontSee('Gone Person')
            ->assertDontSee('Enter passphrase');
        $this->assertSame('noindex, nofollow', $response->headers->get('X-Robots-Tag'));

        // The passphrase cannot be used to get round the expiry either.
        $this->post(route('share.unlock', 'old-token'), ['passphrase' => 'open-sesame'])
            ->assertStatus(410)
            ->assertCookieMissing('share_unlock');
    }

    public function test_a_manager_can_set_change_and_clear_the_expiry(): void
    {
        $department = Department::factory()->create(['share_token' => 'tok', 'share_token_created_at' => now()]);
        $user = User::factory()->create();
        $today = Carbon::parse(Department::shareToday());

        $this->actingAs($user)->put(route('departments.share.expiry', $department), ['share_expires_on' => $today->toDateString()])
            ->assertSessionHasNoErrors();
        $this->assertSame($today->toDateString(), $department->refresh()->share_expires_on->toDateString());

        $later = $today->copy()->addDays(10);
        $this->actingAs($user)->put(route('departments.share.expiry', $department), ['share_expires_on' => $later->toDateString()])
            ->assertSessionHasNoErrors();
        $this->assertSame($later->toDateString(), $department->refresh()->share_expires_on->toDateString());

        $this->actingAs($user)->get(route('departments.edit', $department))
            ->assertOk()
            ->assertSee('Expires on (optional)')
            ->assertSee('Leave empty for no expiry. The link stops working after 11:59 pm on this date ('.Department::shareTimezone().').')
            ->assertSee('works until the end of '.$later->format('F j, Y'))
            ->assertSee('value="'.$later->toDateString().'"', false)
            ->assertSee('Remove expiry date');

        $this->actingAs($user)->put(route('departments.share.expiry', $department), ['share_expires_on' => ''])
            ->assertSessionHasNoErrors();
        $this->assertNull($department->refresh()->share_expires_on);

        $this->actingAs($user)->get(route('departments.edit', $department))
            ->assertSee('No expiry date')
            ->assertDontSee('Remove expiry date');
    }

    public function test_expiry_must_be_a_valid_date_today_or_later(): void
    {
        $department = Department::factory()->create(['share_token' => 'tok', 'share_token_created_at' => now()]);
        $user = User::factory()->create();
        $yesterday = Carbon::parse(Department::shareToday())->subDay()->toDateString();

        foreach ([$yesterday, 'not-a-date', '2026-02-30'] as $bad) {
            $this->actingAs($user)->put(route('departments.share.expiry', $department), ['share_expires_on' => $bad])
                ->assertSessionHasErrors('share_expires_on');
        }
        $this->assertNull($department->refresh()->share_expires_on);

        $this->actingAs($user)->from(route('departments.edit', $department))
            ->followingRedirects()
            ->put(route('departments.share.expiry', $department), ['share_expires_on' => $yesterday])
            ->assertSee('The expiry date must be today or later.')
            ->assertSee('aria-describedby="share_expires_on-error share_expires_on-hint share-expiry-status"', false)
            ->assertSee('aria-invalid="true"', false);
    }

    public function test_guests_cannot_change_the_expiry(): void
    {
        $department = Department::factory()->create(['share_token' => 'tok']);

        $this->put(route('departments.share.expiry', $department), ['share_expires_on' => Department::shareToday()])
            ->assertRedirect(route('login'));
        $this->assertNull($department->refresh()->share_expires_on);
    }

    public function test_rotating_keeps_the_expiry_and_revoking_clears_it(): void
    {
        $date = Carbon::parse(Department::shareToday())->addDays(5)->toDateString();
        $department = Department::factory()->create(['share_token' => 'tok', 'share_expires_on' => $date]);
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('departments.share.store', $department));
        $this->assertSame($date, $department->refresh()->share_expires_on->toDateString());

        $this->actingAs($user)->delete(route('departments.share.destroy', $department));
        $this->assertNull($department->refresh()->share_expires_on);
    }

    public function test_expiry_migration_rolls_back_and_forward(): void
    {
        // Run this migration's own down()/up() so later migrations don't affect the test.
        $migration = require database_path('migrations/2026_12_12_100000_add_share_expires_on_to_departments_table.php');
        $this->assertTrue(Schema::hasColumn('departments', 'share_expires_on'));

        $migration->down();
        $this->assertFalse(Schema::hasColumn('departments', 'share_expires_on'));

        $migration->up();
        $this->assertTrue(Schema::hasColumn('departments', 'share_expires_on'));
    }
}
