<?php

namespace Tests\Feature;

use App\Models\Congregation;
use App\Models\Department;
use App\Models\User;
use App\Models\Volunteer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Assigning a congregation to a user (T-085 §1/§4, T-086), the "Assigned to" list column
 * and the Emails-page badge, plus the To/Subject add-on labels (§2).
 */
class CongregationAssignmentTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['name' => 'Jason Desk', 'email' => 'jason@example.com']);
    }

    public function test_the_form_has_an_assigned_to_select_sorted_by_name_with_not_assigned_first(): void
    {
        User::factory()->create(['name' => 'zoë Last']);
        User::factory()->create(['name' => 'Ann First']);
        $congregation = Congregation::factory()->create();

        foreach ([route('congregations.create'), route('congregations.edit', $congregation)] as $url) {
            $html = $this->actingAs($this->user)->get($url)->assertOk()->getContent();

            $this->assertStringContainsString('<label for="assigned_user_id"', $html);
            $this->assertStringContainsString('>Assigned to</label>', $html);
            $this->assertStringContainsString('aria-describedby="assigned_user_id-help"', $html);
            $this->assertStringContainsString('The staff member who looks after this congregation.', $html);
            preg_match('/<select id="assigned_user_id" name="assigned_user_id".*?<\/select>/s', $html, $select);
            preg_match_all('/<option value="([^"]*)"[^>]*>([^<]*)<\/option>/', $select[0], $options);
            $this->assertSame(['Not assigned', 'Ann First', 'Jason Desk', 'zoë Last'], $options[2]);
            $this->assertSame('', $options[1][0]);
        }
    }

    public function test_users_sharing_a_name_are_told_apart_by_email(): void
    {
        User::factory()->create(['name' => 'jason desk', 'email' => 'other@example.com']);
        User::factory()->create(['name' => 'Priya']);

        $html = $this->actingAs($this->user)->get(route('congregations.create'))->assertOk()->getContent();

        $this->assertStringContainsString('>Jason Desk (jason@example.com)</option>', $html);
        $this->assertStringContainsString('>jason desk (other@example.com)</option>', $html);
        $this->assertStringContainsString('>Priya</option>', $html);
    }

    public function test_the_current_assignee_is_selected_on_edit(): void
    {
        $congregation = Congregation::factory()->create(['assigned_user_id' => $this->user->id]);

        $this->actingAs($this->user)->get(route('congregations.edit', $congregation))->assertOk()
            ->assertSee('<option value="'.$this->user->id.'" selected>Jason Desk</option>', false);
    }

    public function test_saving_sets_and_clears_the_assignment(): void
    {
        $this->actingAs($this->user)
            ->post(route('congregations.store'), ['name' => 'Ely', 'assigned_user_id' => (string) $this->user->id])
            ->assertRedirect(route('congregations.index'));
        $congregation = Congregation::where('name', 'Ely')->sole();
        $this->assertSame($this->user->id, $congregation->assigned_user_id);

        $this->actingAs($this->user)
            ->put(route('congregations.update', $congregation), ['name' => 'Ely', 'assigned_user_id' => '', 'version' => $congregation->version])
            ->assertRedirect(route('congregations.index'));
        $this->assertNull($congregation->fresh()->assigned_user_id);
    }

    public function test_the_quick_add_json_create_is_not_assigned(): void
    {
        $this->actingAs($this->user)->postJson(route('congregations.store'), ['name' => 'Quick'])->assertCreated();

        $this->assertNull(Congregation::where('name', 'Quick')->value('assigned_user_id'));
    }

    /** @return array<string, array{0: mixed}> */
    public static function badAssignees(): array
    {
        return ['unknown id' => ['99999'], 'not a number' => ['abc'], 'array' => [['1']]];
    }

    #[DataProvider('badAssignees')]
    public function test_a_bad_assignee_gets_the_exact_message_never_a_500(mixed $value): void
    {
        $this->actingAs($this->user)->from(route('congregations.create'))
            ->post(route('congregations.store'), ['name' => 'Ely', 'assigned_user_id' => $value])
            ->assertRedirect(route('congregations.create'))
            ->assertSessionHasErrors(['assigned_user_id' => 'Choose a person from the list, or Not assigned.']);

        $this->actingAs($this->user)->from(route('congregations.create'))
            ->post(route('congregations.store'), ['name' => 'Ely', 'assigned_user_id' => $value]);
        $html = $this->get(route('congregations.create'))->assertOk()->getContent();
        $this->assertStringContainsString('href="#assigned_user_id"', $html); // error summary link
        $this->assertStringContainsString('aria-describedby="assigned_user_id-error assigned_user_id-help"', $html);
        $this->assertSame(0, Congregation::count());
    }

    public function test_deleting_the_assigned_user_unassigns_the_congregation_and_keeps_contact_names(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $congregation = Congregation::factory()->create(['assigned_user_id' => $this->user->id]);
        $congregation->contacts()->create(['contacted_on' => '2026-12-01', 'user_id' => $this->user->id, 'contacted_by_name' => 'Jason Desk']);

        $this->actingAs($admin)->delete(route('users.destroy', $this->user))->assertRedirect();

        $this->assertNull($congregation->fresh()->assigned_user_id);
        $contact = $congregation->contacts()->sole();
        $this->assertNull($contact->user_id);
        $this->assertSame('Jason Desk', $contact->contacted_by_name);
    }

    public function test_assignment_changes_are_logged_with_names(): void
    {
        $priya = User::factory()->create(['name' => 'Priya']);
        $congregation = Congregation::factory()->create(['name' => 'Ely']);
        $this->actingAs($this->user);

        $congregation->update(['assigned_user_id' => $priya->id]);
        $congregation->update(['assigned_user_id' => $this->user->id]);
        $congregation->update(['assigned_user_id' => null]);

        $html = $this->get(route('activity.index'))->assertOk()->getContent();
        $text = preg_replace('/\s+/', ' ', strip_tags($html));

        $this->assertStringContainsString('assigned to: from Jason Desk changed to Not assigned', $text);
        $this->assertStringContainsString('assigned to: from Priya changed to Jason Desk', $text);
        $this->assertStringContainsString('assigned to: from Not assigned changed to Priya', $text);
        $this->assertDoesNotMatchRegularExpression('/assigned to: [^a-zA-Z]*\d/', $text);

        $priya->delete();
        $text = preg_replace('/\s+/', ' ', strip_tags($this->get(route('activity.index'))->getContent()));
        $this->assertStringContainsString('assigned to: from a deleted user changed to Jason Desk', $text);
    }

    public function test_the_list_links_names_and_shows_who_is_assigned(): void
    {
        $assigned = Congregation::factory()->create(['name' => "St Mark's", 'assigned_user_id' => $this->user->id]);
        Congregation::factory()->create(['name' => 'Ely']);

        $html = $this->actingAs($this->user)->get(route('congregations.index'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<th scope="col"[^>]*>Assigned to<\/th>/', $html);
        $this->assertMatchesRegularExpression('/<th scope="row"[^>]*><a href="'.preg_quote(e(route('congregations.show', $assigned)), '/').'"[^>]*>St Mark&#039;s<\/a><\/th>/', $html);
        $this->assertStringContainsString('Jason Desk', $html);
        $this->assertStringContainsString('<span class="text-gray-600 dark:text-gray-400">Not assigned</span>', $html);
    }

    public function test_the_department_list_links_names_to_the_department_page(): void
    {
        $department = Department::factory()->create(['name' => 'Parking']);

        $this->actingAs($this->user)->get(route('departments.index'))->assertOk()
            ->assertSee('<a href="'.e(route('departments.show', $department)).'"', false);
    }

    public function test_the_congregation_page_shows_details(): void
    {
        $congregation = Congregation::factory()->create(['name' => 'Ely', 'email' => 'ely@example.org', 'assigned_user_id' => $this->user->id]);

        $text = preg_replace('/\s+/', ' ', strip_tags($this->actingAs($this->user)->get(route('congregations.show', $congregation))->assertOk()->getContent()));

        $this->assertStringContainsString('Email ely@example.org', $text);
        $this->assertStringContainsString('Assigned to Jason Desk', $text);
        $this->assertStringContainsString('Volunteers 0', $text);
        $this->assertStringContainsString('Last contacted Not contacted yet', $text);
        $this->assertStringContainsString('Edit congregation', $text);
    }

    public function test_the_department_page_shows_overseers(): void
    {
        $department = Department::factory()->create(['name' => 'Parking']);
        $department->overseers()->create(['name' => 'Bro A', 'email' => 'a@example.org']);
        $department->overseers()->create(['name' => 'Bro B']);

        $text = preg_replace('/\s+/', ' ', strip_tags($this->actingAs($this->user)->get(route('departments.show', $department))->assertOk()->getContent()));

        $this->assertStringContainsString('Overseers Bro A (a@example.org) Bro B (no email on file)', $text);
        $this->assertStringContainsString('Edit department', $text);
    }

    public function test_emails_page_buttons_name_the_assignee_or_not_assigned(): void
    {
        $department = Department::factory()->create();
        $mine = Congregation::factory()->create(['name' => "St Mark's", 'assigned_user_id' => $this->user->id]);
        $nobody = Congregation::factory()->create(['name' => 'Ely']);
        foreach ([$mine, $nobody, null] as $congregation) {
            Volunteer::factory()->create(['congregation_id' => $congregation?->id])->departments()->attach($department);
        }

        $html = $this->actingAs($this->user)->get(route('dashboard'))->assertOk()->getContent();

        $names = [];
        preg_match_all('/<button type="button" id="(boe-\d+)-button".*?>(.*?)<\/button>/s', $html, $buttons, PREG_SET_ORDER);
        foreach ($buttons as [, $id, $inner]) {
            $names[$id] = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags(preg_replace('/<svg.*?<\/svg>/s', '', $inner)), ENT_QUOTES)));
        }

        // Index 0 is the unknown group (no assignee badge), then names in order.
        $this->assertStringStartsWith('Unknown congregation Assign congregations', $names['boe-0']);
        $this->assertSame('Ely, Not assigned', str_replace(' , ', ', ', $names['boe-1']));
        $this->assertSame("St Mark's, assigned to Jason Desk", preg_replace('/\s*,\s*/', ', ', preg_replace('/to\s+/', 'to ', $names['boe-2'])));
        $this->assertStringNotContainsString('assigned to', $names['boe-0']);
        // The comma follows the name directly, inline (clipped, not an absolutely positioned
        // sr-only span), so the accessible name has no space before it (T-086 review).
        $this->assertStringContainsString('<span>St Mark&#039;s<span class="whitespace-nowrap [clip-path:inset(50%)]">,</span></span>', $html);
        // The Overseer tab's buttons have no assignee.
        $this->assertDoesNotMatchRegularExpression('/id="ov-\d+-button"[^>]*>.*?(Not assigned|assigned to).*?<\/button>/s', $html);
    }

    public function test_copy_field_labels_stay_real_labels_for_their_inputs(): void
    {
        $department = Department::factory()->create(['share_token' => str_repeat('a', 48), 'share_token_created_at' => now()]);
        $department->overseers()->create(['name' => 'Bro A', 'email' => 'a@example.org']);
        $congregation = Congregation::factory()->create(['email' => 'c@example.org']);
        Volunteer::factory()->for($congregation)->create()->departments()->attach($department);

        $dashboard = $this->actingAs($this->user)->get(route('dashboard'))->assertOk()->getContent();
        foreach (['boe-0-to', 'boe-0-subject', 'ov-0-to', 'ov-0-subject'] as $id) {
            $this->assertMatchesRegularExpression('/<label for="'.$id.'" class="[^"]*sm:rounded-l-md[^"]*sm:min-w-32/', $dashboard);
            $this->assertMatchesRegularExpression('/<input type="text" id="'.$id.'"[^>]*sm:rounded-l-none/s', $dashboard);
        }

        $edit = $this->get(route('departments.edit', $department))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<label for="share-link-url" class="[^"]*sm:rounded-l-md[^"]*sm:min-w-20/', $edit);
    }
}
