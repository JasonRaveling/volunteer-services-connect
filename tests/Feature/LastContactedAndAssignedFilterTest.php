<?php

namespace Tests\Feature;

use App\Models\Congregation;
use App\Models\Contact;
use App\Models\Department;
use App\Models\Setting;
use App\Models\User;
use App\Models\Volunteer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The "Last contacted" column on the congregation and department lists (T-089 §1) and the
 * "Assigned to me" filter on the Emails page (§2).
 */
class LastContactedAndAssignedFilterTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['name' => 'Jason Desk']);
        Setting::set('timezone', 'America/Chicago');
        Carbon::setTestNow(Carbon::parse('2026-12-20 18:00:00', 'UTC'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return array<string, array{0: string}> */
    public static function lists(): array
    {
        return ['congregations' => ['congregation'], 'departments' => ['department']];
    }

    private function makeRecord(string $kind, string $name): Congregation|Department
    {
        return $kind === 'congregation'
            ? Congregation::factory()->create(['name' => $name])
            : Department::factory()->create(['name' => $name]);
    }

    private function indexUrl(string $kind): string
    {
        return route($kind.'s.index');
    }

    private function recordContact(Model $model, string $date, ?User $by = null): Contact
    {
        $by ??= $this->user;

        return $model->contacts()->create(['contacted_on' => $date, 'user_id' => $by->id, 'contacted_by_name' => $by->name]);
    }

    /** A congregation with one volunteer, so it shows on the Emails page. */
    private function congregationWithVolunteer(string $name, ?User $assignee = null): Congregation
    {
        $congregation = Congregation::factory()->create(['name' => $name, 'assigned_user_id' => $assignee?->id]);
        Volunteer::factory()->for($congregation)->create();

        return $congregation;
    }

    /** @return array<string, string> filter link href => its other attributes */
    private function filterLinks(string $html): array
    {
        preg_match_all('/<a href="([^"]*#congregation-filter)"([^>]*)>/', $html, $m);

        return array_combine(array_map('html_entity_decode', $m[1]), $m[2]);
    }

    // §1: the "Last contacted" column

    #[DataProvider('lists')]
    public function test_the_list_shows_the_latest_contact_by_date_or_not_contacted_yet(string $kind): void
    {
        $contacted = $this->makeRecord($kind, 'Alpha');
        $this->makeRecord($kind, 'Beta');
        $this->recordContact($contacted, '2026-12-19');
        // A back-filled older date, saved later by someone else, doesn't win (T-085 D2).
        $this->recordContact($contacted, '2026-11-02', User::factory()->create(['name' => 'Other Person']));

        $html = $this->actingAs($this->user)->get($this->indexUrl($kind))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<th scope="col"[^>]*>\s*Last contacted\s*<\/th>/', $html);
        $this->assertStringContainsString('<time datetime="2026-12-19">December 19, 2026</time>', $html);
        $this->assertStringContainsString('<span class="block">by Jason Desk</span>', $html);
        $this->assertStringNotContainsString('November 2, 2026', $html);
        $this->assertStringNotContainsString('Other Person', $html);
        $this->assertSame(1, substr_count($html, 'Not contacted yet'));
        // Beta (not contacted) comes after Alpha's date.
        $this->assertLessThan(strpos($html, 'Not contacted yet'), strpos($html, 'December 19, 2026'));
    }

    #[DataProvider('lists')]
    public function test_the_column_sits_after_assigned_to_or_overseers(string $kind): void
    {
        $this->makeRecord($kind, 'Alpha');

        $html = $this->actingAs($this->user)->get($this->indexUrl($kind))->assertOk()->getContent();
        preg_match_all('/<th scope="col"[^>]*>\s*(.*?)\s*<\/th>/s', $html, $m);
        $headers = array_map(fn ($h) => trim(strip_tags($h)), $m[1]);

        $expected = $kind === 'congregation'
            ? ['Name', 'Email', 'Assigned to', 'Last contacted', 'Volunteers', 'Actions']
            : ['Name', 'Overseer(s)', 'Last contacted', 'Volunteers', 'Actions'];
        $this->assertSame($expected, $headers);
    }

    #[DataProvider('lists')]
    public function test_a_deleted_users_contact_keeps_the_saved_name(string $kind): void
    {
        $model = $this->makeRecord($kind, 'Alpha');
        $gone = User::factory()->create(['name' => "Zoë O'Brien"]);
        $this->recordContact($model, '2026-12-01', $gone);
        $gone->delete();

        $html = $this->actingAs($this->user)->get($this->indexUrl($kind))->assertOk()->getContent();

        $this->assertStringContainsString('<span class="block">by '.e("Zoë O'Brien").'</span>', $html);
        $this->assertStringNotContainsString('former user', $html);
    }

    #[DataProvider('lists')]
    public function test_the_list_runs_the_same_number_of_queries_for_one_row_or_five(string $kind): void
    {
        $count = function () use ($kind): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->actingAs($this->user)->get($this->indexUrl($kind))->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        $first = $this->makeRecord($kind, 'Row 0');
        $this->recordContact($first, '2026-12-01');
        $one = $count();

        foreach (range(1, 4) as $i) {
            $model = $this->makeRecord($kind, "Row {$i}");
            $this->recordContact($model, '2026-12-0'.($i + 1));
            $this->recordContact($model, '2026-11-0'.($i + 1));
        }
        $five = $count();

        $this->assertSame($one, $five);
    }

    // §2: the "Assigned to me" filter

    public function test_unfiltered_the_filter_shows_all_congregations_as_current_and_no_count(): void
    {
        $this->congregationWithVolunteer('Mine', $this->user);
        $this->congregationWithVolunteer('Theirs', User::factory()->create());

        $html = $this->actingAs($this->user)->get(route('dashboard'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<div role="group" aria-labelledby="congregation-filter-label"/', $html);
        $this->assertStringContainsString('<span id="congregation-filter-label"', $html);
        $links = $this->filterLinks($html);
        $this->assertCount(2, $links);
        $this->assertStringContainsString('aria-current="page"', $links[route('dashboard').'#congregation-filter']);
        $this->assertStringNotContainsString('aria-current', $links[route('dashboard', ['assigned' => 'me']).'#congregation-filter']);
        $this->assertStringNotContainsString('congregation-filter-count', $html);
        $this->assertStringContainsString('Mine', $html);
        $this->assertStringContainsString('Theirs', $html);
        $this->assertStringNotContainsString('Emails: assigned to me', $html);
        $this->assertStringNotContainsString('name="assigned"', $html);
    }

    public function test_filtered_only_my_congregations_and_the_unknown_group_are_shown(): void
    {
        $this->congregationWithVolunteer('Mine One', $this->user);
        $this->congregationWithVolunteer('Mine Two', $this->user);
        $this->congregationWithVolunteer('Theirs Here', User::factory()->create());
        $this->congregationWithVolunteer('Nobody Has It');
        Volunteer::factory()->create(); // no congregation: the unknown group

        $html = $this->actingAs($this->user)->get(route('dashboard', ['assigned' => 'me']))->assertOk()->getContent();

        $this->assertStringContainsString('Unknown congregation', $html);
        $this->assertStringContainsString('Mine One', $html);
        $this->assertStringContainsString('Mine Two', $html);
        $this->assertStringNotContainsString('Theirs Here', $html);
        $this->assertStringNotContainsString('Nobody Has It', $html);
        $links = $this->filterLinks($html);
        $this->assertStringContainsString('aria-current="page"', $links[route('dashboard', ['assigned' => 'me']).'#congregation-filter']);
        $this->assertStringNotContainsString('aria-current', $links[route('dashboard').'#congregation-filter']);
        $this->assertStringContainsString('<p id="congregation-filter-count" class="m-0 mt-2 text-sm/6 text-gray-600 dark:text-gray-400">Showing 2 of 4 congregations.</p>', $html);
        $this->assertMatchesRegularExpression('/<title>Emails: assigned to me\b/', $html);
        // Ids are numbered from the shown items: unknown, then my two.
        $this->assertStringContainsString('id="boe-2"', $html);
        $this->assertStringNotContainsString('id="boe-3"', $html);
    }

    public function test_the_count_uses_the_singular_for_one_congregation(): void
    {
        $this->congregationWithVolunteer('Only One', $this->user);

        $this->actingAs($this->user)->get(route('dashboard', ['assigned' => 'me']))
            ->assertOk()->assertSee('Showing 1 of 1 congregation.');
    }

    public function test_empty_state_when_nothing_is_assigned_to_me(): void
    {
        $this->congregationWithVolunteer('Theirs', User::factory()->create());

        $html = $this->actingAs($this->user)->get(route('dashboard', ['assigned' => 'me']))->assertOk()->getContent();

        $this->assertStringContainsString('No congregations are assigned to you. To take one on, choose your name under "Assigned to" when editing it on the', $html);
        $this->assertStringContainsString('href="'.e(route('congregations.index')).'"', $html);
        $this->assertStringNotContainsString('congregation-filter-count', $html);
        $this->assertStringNotContainsString('No volunteers yet', $html);
        $this->assertStringContainsString('id="congregation-filter"', $html);
    }

    public function test_empty_state_when_my_congregations_have_no_volunteers(): void
    {
        $this->congregationWithVolunteer('Theirs', User::factory()->create());
        Congregation::factory()->create(['name' => 'Mine, empty', 'assigned_user_id' => $this->user->id]);
        Volunteer::factory()->create(); // the unknown group still shows

        $html = $this->actingAs($this->user)->get(route('dashboard', ['assigned' => 'me']))->assertOk()->getContent();

        $this->assertStringContainsString('None of the congregations assigned to you have volunteers yet, so there are no emails to send.', $html);
        $this->assertStringContainsString('Unknown congregation', $html);
        $this->assertStringNotContainsString('congregation-filter-count', $html);
        $this->assertStringNotContainsString('No congregations are assigned to you', $html);
    }

    /** @return array<string, array{0: string}> */
    public static function otherValues(): array
    {
        return ['another string' => ['assigned=other'], 'array' => ['assigned[]=me'], 'empty' => ['assigned='], 'nested' => ['assigned[k][j]=me']];
    }

    #[DataProvider('otherValues')]
    public function test_any_other_value_means_unfiltered(string $query): void
    {
        $this->congregationWithVolunteer('Mine', $this->user);
        $this->congregationWithVolunteer('Theirs', User::factory()->create());

        $html = $this->actingAs($this->user)->get('/?'.$query)->assertOk()->getContent();

        $this->assertStringContainsString('Theirs', $html);
        $this->assertStringNotContainsString('congregation-filter-count', $html);
        $this->assertStringContainsString('aria-current="page"', $this->filterLinks($html)[route('dashboard').'#congregation-filter']);
    }

    public function test_no_filter_without_real_congregation_groups(): void
    {
        Volunteer::factory()->create(); // only the unknown group

        foreach ([route('dashboard'), route('dashboard', ['assigned' => 'me'])] as $url) {
            $html = $this->actingAs($this->user)->get($url)->assertOk()->getContent();
            $this->assertStringNotContainsString('congregation-filter', $html);
            $this->assertStringContainsString('Unknown congregation', $html);
        }

        $this->actingAs($this->user)->get(route('dashboard', ['assigned' => 'me']))
            ->assertOk()->assertDontSee('No congregations are assigned to you');
    }

    public function test_the_departments_tab_is_not_filtered(): void
    {
        $theirs = $this->congregationWithVolunteer('Theirs', User::factory()->create());
        $this->congregationWithVolunteer('Mine', $this->user);
        $theirs->volunteers()->first()->departments()->attach(Department::factory()->create(['name' => 'Parking Lots']));

        $html = $this->actingAs($this->user)->get(route('dashboard', ['assigned' => 'me']))->assertOk()->getContent();

        $pane = substr($html, strpos($html, 'id="overseer-pane"'));
        $this->assertStringContainsString('Parking Lots', $pane);
        $this->assertStringNotContainsString('congregation-filter', $pane);
        $this->assertSame(1, substr_count($html, 'id="congregation-filter"'));
        // Every contact form (both tabs) keeps the filter for a no-JS save.
        $this->assertSame(2, substr_count($html, '<input type="hidden" name="assigned" value="me">'));
    }

    public function test_a_no_js_save_from_the_filtered_page_comes_back_filtered(): void
    {
        $congregation = $this->congregationWithVolunteer('Mine', $this->user);
        $url = route('congregations.contacts.store', $congregation);
        $key = $congregation->contactKey();

        $this->actingAs($this->user)->post($url, ['contacted_on' => '2026-12-19', 'assigned' => 'me'])
            ->assertRedirect(route('dashboard', ['open' => $key, 'assigned' => 'me']));

        $this->post($url, ['contacted_on' => 'nope', 'assigned' => 'me'])
            ->assertRedirect(route('dashboard', ['open' => $key, 'assigned' => 'me']));

        $this->post($url, ['contacted_on' => '2026-12-18'])
            ->assertRedirect(route('dashboard', ['open' => $key]));

        $this->post($url, ['contacted_on' => '2026-12-17', 'assigned' => ['me']])
            ->assertRedirect(route('dashboard', ['open' => $key]));

        $this->post($url, ['contacted_on' => '2026-12-17', 'assigned' => 'other'])
            ->assertRedirect(route('dashboard', ['open' => $key]));
    }

    public function test_the_rate_limit_redirect_keeps_the_filter(): void
    {
        $department = Department::factory()->create();
        $url = route('departments.contacts.store', $department);

        for ($i = 0; $i < 30; $i++) {
            $this->actingAs($this->user)->post($url, ['contacted_on' => '2026-12-19', 'assigned' => 'me']);
        }

        $this->post($url, ['contacted_on' => '2026-12-19', 'assigned' => 'me'])
            ->assertRedirect(route('dashboard', ['open' => $department->contactKey(), 'assigned' => 'me']));
    }
}
