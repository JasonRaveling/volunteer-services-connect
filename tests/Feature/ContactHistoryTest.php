<?php

namespace Tests\Feature;

use App\Models\Congregation;
use App\Models\Contact;
use App\Models\Department;
use App\Models\EditLock;
use App\Models\Setting;
use App\Models\User;
use App\Models\Volunteer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/**
 * "Contacted on" saves and the contact history (T-085 §3/§5, T-086), for congregations
 * and departments alike: every test runs for both.
 */
class ContactHistoryTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['name' => 'Jason Desk']);
        Setting::set('timezone', 'America/Chicago');
        Carbon::setTestNow(Carbon::parse('2026-12-20 18:00:00', 'UTC')); // noon in Chicago
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return array<string, array{0: string}> */
    public static function kinds(): array
    {
        return ['congregation' => ['congregation'], 'department' => ['department']];
    }

    /** A congregation or department with one volunteer, so it shows on the Emails page. */
    private function make(string $kind, array $attributes = []): Congregation|Department
    {
        if ($kind === 'congregation') {
            $congregation = Congregation::factory()->create($attributes + ['name' => "St Mark's"]);
            Volunteer::factory()->for($congregation)->create()->departments()->attach(Department::factory()->create());

            return $congregation;
        }

        $department = Department::factory()->create($attributes + ['name' => 'Parking & Lots']);
        Volunteer::factory()->for(Congregation::factory())->create()->departments()->attach($department);

        return $department;
    }

    private function storeUrl(Model $model): string
    {
        return route($model->contactNoun().'s.contacts.store', $model);
    }

    private function recordContact(Model $model, string $date, ?User $by = null, ?Carbon $at = null): Contact
    {
        $by ??= $this->user;
        $contact = $model->contacts()->make(['contacted_on' => $date, 'user_id' => $by->id, 'contacted_by_name' => $by->name]);
        if ($at) {
            $contact->created_at = $contact->updated_at = $at;
        }
        $contact->save();

        return $contact;
    }

    #[DataProvider('kinds')]
    public function test_a_json_save_records_the_signed_in_user_and_logs_it(string $kind): void
    {
        $model = $this->make($kind);
        $other = User::factory()->create();

        $this->actingAs($this->user)
            ->postJson($this->storeUrl($model), ['contacted_on' => '2026-12-18', 'user_id' => $other->id])
            ->assertOk()
            ->assertExactJson([
                'last' => ['date_iso' => '2026-12-18', 'date_label' => 'December 18, 2026', 'by' => 'Jason Desk'],
                'saved_label' => 'December 18, 2026',
                'became_latest' => true,
                'message' => 'Contact date saved.',
            ]);

        $contact = $model->contacts()->sole();
        $this->assertSame('2026-12-18', $contact->contacted_on->toDateString());
        $this->assertSame($this->user->id, $contact->user_id); // never the posted user_id
        $this->assertSame('Jason Desk', $contact->contacted_by_name);

        $activity = Activity::where('description', 'recorded contact')->sole();
        $this->assertTrue($activity->subject->is($model));
        $this->assertSame($this->user->id, $activity->causer_id);
        $this->assertSame('2026-12-18', $activity->properties->get('contacted_on'));

        $this->get(route('activity.index'))->assertOk()
            ->assertSeeInOrder(['Recorded contact', e($model->name), 'contacted on:', 'December 18, 2026'], false);
    }

    #[DataProvider('kinds')]
    public function test_a_posted_record_type_id_name_or_time_is_ignored(string $kind): void
    {
        $model = $this->make($kind);
        $other = $kind === 'congregation' ? Department::factory()->create() : Congregation::factory()->create();

        $this->actingAs($this->user)->postJson($this->storeUrl($model), [
            'contacted_on' => '2026-12-18',
            'contactable_type' => $other::class,
            'contactable_id' => $other->id,
            'contacted_by_name' => 'Someone Else',
            'user_id' => User::factory()->create()->id,
            'created_at' => '2001-01-01 00:00:00',
        ])->assertOk();

        $contact = Contact::sole();
        $this->assertTrue($contact->contactable->is($model));
        $this->assertSame(0, $other->contacts()->count());
        $this->assertSame('Jason Desk', $contact->contacted_by_name);
        $this->assertSame($this->user->id, $contact->user_id);
        $this->assertSame('2026-12-20', $contact->created_at->toDateString());
    }

    #[DataProvider('kinds')]
    public function test_the_31st_save_in_a_minute_is_refused_with_a_wait_message(string $kind): void
    {
        $model = $this->make($kind);
        $message = 'Too many saves in a short time. Wait a minute, then try again.';
        $this->actingAs($this->user);
        for ($i = 0; $i < 30; $i++) {
            $this->postJson($this->storeUrl($model), ['contacted_on' => '2026-12-18'])->assertOk();
        }

        $this->postJson($this->storeUrl($model), ['contacted_on' => '2026-12-18'])
            ->assertStatus(429)->assertExactJson(['message' => $message]);

        // Without JavaScript: back to the open item with the message in its status line.
        $key = $model->contactKey();
        $this->post($this->storeUrl($model), ['contacted_on' => '2026-12-18'])
            ->assertRedirect(route('dashboard', ['open' => $key]))
            ->assertSessionHas('contact_status', ['key' => $key, 'message' => $message, 'state' => 'error']);
        $html = $this->get(route('dashboard', ['open' => $key]))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/role="status"\s+data-state="error"[^>]*data-contact-status>\s*<svg class="icon icon-save-failed.*?<\/svg>\s*'.preg_quote($message, '/').'/s', $html);
        $this->assertSame(30, $model->contacts()->count());
    }

    #[DataProvider('kinds')]
    public function test_a_back_filled_older_date_does_not_replace_the_latest(string $kind): void
    {
        $model = $this->make($kind);
        $this->recordContact($model, '2026-12-19', User::factory()->create(['name' => 'Priya']));

        $this->actingAs($this->user)
            ->postJson($this->storeUrl($model), ['contacted_on' => '2026-12-01'])
            ->assertOk()
            ->assertJsonPath('last.date_iso', '2026-12-19')
            ->assertJsonPath('last.by', 'Priya')
            ->assertJsonPath('became_latest', false)
            ->assertJsonPath('message', 'Saved December 1, 2026. The last contact is still December 19, 2026 by Priya.');

        $this->assertSame(2, $model->contacts()->count());
        $this->assertSame('2026-12-19', $model->latestContact()->first()->contacted_on->toDateString());
    }

    #[DataProvider('kinds')]
    public function test_the_same_date_saved_again_becomes_the_latest(string $kind): void
    {
        $model = $this->make($kind);
        $this->recordContact($model, '2026-12-19', User::factory()->create(['name' => 'Priya']));

        $this->actingAs($this->user)->postJson($this->storeUrl($model), ['contacted_on' => '2026-12-19'])
            ->assertOk()->assertJsonPath('last.by', 'Jason Desk')->assertJsonPath('message', 'Contact date saved.');
    }

    /** @return array<string, array{0: string, 1: mixed, 2: string}> */
    public static function badDates(): array
    {
        $cases = [
            'missing' => [null, 'Enter the date you contacted this {noun}.'],
            'empty' => ['', 'Enter the date you contacted this {noun}.'],
            'not a date' => ['soon', 'Enter a real date, for example 12/20/2026.'],
            'impossible date' => ['2026-02-30', 'Enter a real date, for example 12/20/2026.'],
            'other format' => ['12/18/2026', 'Enter a real date, for example 12/20/2026.'],
            'array' => [['2026-12-18'], 'Enter a real date, for example 12/20/2026.'],
            'before 2000' => ['1999-12-31', 'Enter a date in 2000 or later.'],
            'tomorrow' => ['2026-12-21', "The contact date can't be in the future. Choose today or an earlier date."],
        ];

        $out = [];
        foreach (['congregation', 'department'] as $kind) {
            foreach ($cases as $name => [$value, $message]) {
                $out["{$kind}: {$name}"] = [$kind, $value, str_replace('{noun}', $kind, $message)];
            }
        }

        return $out;
    }

    #[DataProvider('badDates')]
    public function test_bad_dates_return_422_json_with_the_exact_message(string $kind, mixed $value, string $message): void
    {
        $model = $this->make($kind);
        $payload = $value === null ? [] : ['contacted_on' => $value];

        $this->actingAs($this->user)->postJson($this->storeUrl($model), $payload)
            ->assertStatus(422)
            ->assertJsonPath('errors.contacted_on.0', $message);

        $this->assertSame(0, $model->contacts()->count());
        $this->assertSame(0, Activity::where('description', 'recorded contact')->count());
    }

    #[DataProvider('kinds')]
    public function test_future_is_judged_in_the_settings_timezone_near_midnight(string $kind): void
    {
        $model = $this->make($kind);
        // 05:30 UTC on Dec 21 is still 23:30 on Dec 20 in Chicago.
        Carbon::setTestNow(Carbon::parse('2026-12-21 05:30:00', 'UTC'));

        $this->actingAs($this->user)->postJson($this->storeUrl($model), ['contacted_on' => '2026-12-21'])
            ->assertStatus(422)
            ->assertJsonPath('errors.contacted_on.0', "The contact date can't be in the future. Choose today or an earlier date.");
        $this->actingAs($this->user)->postJson($this->storeUrl($model), ['contacted_on' => '2026-12-20'])->assertOk();

        // The form's max and default follow the same day.
        $this->get(route('dashboard'))->assertOk()->assertSee('value="2026-12-20" max="2026-12-20"', false);
    }

    #[DataProvider('kinds')]
    public function test_without_javascript_a_save_returns_to_the_open_item_with_the_message(string $kind): void
    {
        $model = $this->make($kind);
        $key = $model->contactKey();

        $this->actingAs($this->user)->post($this->storeUrl($model), ['contacted_on' => '2026-12-18'])
            ->assertRedirect(route('dashboard', ['open' => $key]))
            ->assertSessionHas('contact_status', ['key' => $key, 'message' => 'Contact date saved.']);

        // A plain save: the button shows "Saved" (icon + text), with no success line (T-094).
        $prefix = $kind === 'congregation' ? 'boe-0' : 'ov-0';
        $html = $this->get(route('dashboard', ['open' => $key]))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<button type="submit" data-contact-submit\s+data-state="saved"[^>]*><svg class="icon icon-saved[^>]*aria-hidden="true".*?<\/svg>\s*<span[^>]*>Save<\/span><span aria-hidden="true"[^>]*>Saved<\/span><span class="sr-only"> contact date for '.preg_quote(e($model->name), '/').'<\/span><\/button>/s', $html);
        $this->assertStringNotContainsString('Contact date saved', $html);
        $this->assertMatchesRegularExpression('/<p id="'.$prefix.'-contact-status" role="status"\s+class="[^"]*" data-contact-status><\/p>/', $html);

        // An older date: the button shows "Saved" too, with no line (T-096).
        $html = $this->followingRedirects()->post($this->storeUrl($model), ['contacted_on' => '2026-12-17'])->assertOk()->getContent();
        $this->assertStringNotContainsString('The last contact is still', $html);
        $this->assertMatchesRegularExpression('/<p id="'.$prefix.'-contact-status" role="status"\s+class="[^"]*" data-contact-status><\/p>/', $html);
        $this->assertMatchesRegularExpression('/data-contact-submit\s+data-state="saved"/', $html);
        // That item is open, its button focused (T-036), and the summary shows the latest.
        $this->assertMatchesRegularExpression('/aria-expanded="true" aria-controls="(boe|ov)-0" data-disclosure="accordion"\s+autofocus/', $html);
        $this->assertStringContainsString('Last contacted <time datetime="2026-12-18">December 18, 2026</time> by Jason Desk.', $html);
        if ($kind === 'department') {
            $this->assertMatchesRegularExpression('/id="overseer-tab" aria-controls="overseer-pane" aria-selected="true"/', $html);
        }
    }

    #[DataProvider('kinds')]
    public function test_without_javascript_an_error_goes_to_this_items_bag_and_focuses_the_field(string $kind): void
    {
        $model = $this->make($kind);
        $key = $model->contactKey();
        $prefix = $kind === 'congregation' ? 'boe-0' : 'ov-0';

        $this->actingAs($this->user)->post($this->storeUrl($model), ['contacted_on' => '2026-12-25'])
            ->assertRedirect(route('dashboard', ['open' => $key]))
            ->assertSessionHasErrors(['contacted_on'], null, 'contact_'.$key);

        $this->post($this->storeUrl($model), ['contacted_on' => '2026-12-25']);
        $html = $this->get(route('dashboard', ['open' => $key]))->assertOk()->getContent();

        $this->assertMatchesRegularExpression(
            '/id="'.$prefix.'-contacted-on" name="contacted_on" required value="2026-12-25"[^>]*aria-describedby="'.$prefix.'-contacted-on-error '.$prefix.'-contact-last '.$prefix.'-contact-status"\s+aria-invalid="true" autofocus/',
            $html,
        );
        // Icon + text, like the status line (the icon is decorative).
        $this->assertMatchesRegularExpression('/<p id="'.$prefix.'-contacted-on-error"[^>]*data-contact-error\s*><svg class="icon icon-save-failed[^>]*aria-hidden="true".*?<\/svg>\s*<span data-contact-error-text>The contact date can&#039;t be in the future/s', $html);
        // The button doesn't also autofocus.
        $this->assertDoesNotMatchRegularExpression('/data-disclosure="accordion"\s+autofocus/', $html);
        $this->assertSame(0, $model->contacts()->count());
    }

    #[DataProvider('kinds')]
    public function test_saving_ignores_another_users_edit_lock_and_keeps_the_version(string $kind): void
    {
        $model = $this->make($kind);
        $holder = User::factory()->create();
        $this->actingAs($holder)->get(route($kind.'s.edit', $model))->assertOk();
        $this->assertTrue(EditLock::where('lockable_id', $model->id)->exists());
        $version = $model->fresh()->version;

        $this->actingAs($this->user)->postJson($this->storeUrl($model), ['contacted_on' => '2026-12-18'])->assertOk();

        $this->assertSame($version, $model->fresh()->version);
        $this->assertSame($holder->id, EditLock::where('lockable_id', $model->id)->value('user_id'));
    }

    #[DataProvider('kinds')]
    public function test_guests_get_401_json_or_the_login_page(string $kind): void
    {
        $model = $this->make($kind);

        $this->postJson($this->storeUrl($model), ['contacted_on' => '2026-12-18'])->assertUnauthorized();
        $this->post($this->storeUrl($model), ['contacted_on' => '2026-12-18'])->assertRedirect(route('login'));
        $this->assertSame(0, Contact::count());
    }

    #[DataProvider('kinds')]
    public function test_unknown_ids_are_404(string $kind): void
    {
        $this->actingAs($this->user)->postJson(route($kind.'s.contacts.store', 999), ['contacted_on' => '2026-12-18'])->assertNotFound();
        $this->actingAs($this->user)->get(route($kind.'s.show', 999))->assertNotFound();
    }

    #[DataProvider('kinds')]
    public function test_the_endpoint_is_csrf_protected(string $kind): void
    {
        $model = $this->make($kind);
        // CSRF is only skipped in "testing" (see ProductionConfigTest).
        $this->app['env'] = 'local';

        $this->actingAs($this->user)->withSession(['_token' => 'right'])
            ->postJson($this->storeUrl($model), ['contacted_on' => '2026-12-18', '_token' => 'wrong'])
            ->assertStatus(419);
        $this->assertSame(0, Contact::count());
    }

    #[DataProvider('kinds')]
    public function test_the_page_lists_history_newest_first_and_keeps_deleted_users_names(string $kind): void
    {
        $model = $this->make($kind);
        $priya = User::factory()->create(['name' => 'Priya']);
        $this->recordContact($model, '2026-12-01', $priya, Carbon::parse('2026-12-21 15:10:00', 'UTC'));
        $this->recordContact($model, '2026-12-19', $this->user, Carbon::parse('2026-12-19 21:04:00', 'UTC'));
        $this->recordContact($model, '2026-12-10', $this->user, Carbon::parse('2026-12-10 16:00:00', 'UTC'));
        $priya->delete();

        $this->assertSame('Priya', $model->contacts()->whereNull('user_id')->value('contacted_by_name'));

        $html = $this->actingAs($this->user)->get(route($kind.'s.show', $model))->assertOk()->getContent();
        $this->assertStringContainsString('<h2 id="contact-history"', $html);
        $this->assertStringContainsString('Contact history for '.e($model->name).'</caption>', $html);
        foreach (['Date contacted', 'Contacted by', 'Recorded at'] as $column) {
            $this->assertMatchesRegularExpression('/<th scope="col"[^>]*>'.$column.'<\/th>/', $html);
        }
        $this->assertMatchesRegularExpression('/<th scope="row"[^>]*><time datetime="2026-12-19">December 19, 2026<\/time><\/th>/', $html);
        $this->assertSeeOrder($html, ['December 19, 2026', 'December 10, 2026', 'December 1, 2026']);
        $this->assertStringContainsString('Priya<span class="text-gray-600 dark:text-gray-400"> (former user)</span>', $html);
        // Recorded at: Settings timezone (Chicago) and date format.
        $format = Setting::get('time_format', config('ivs.default_settings.time_format'));
        $this->assertStringContainsString(Carbon::parse('2026-12-19 21:04:00', 'UTC')->timezone('America/Chicago')->format($format), $html);
        $this->assertStringContainsString('Last contacted</dt>', $html);
        $this->assertStringContainsString('<time datetime="2026-12-19">December 19, 2026</time> by Jason Desk', $html);
    }

    #[DataProvider('kinds')]
    public function test_the_page_has_an_empty_state_linking_to_the_emails_page(string $kind): void
    {
        $model = $this->make($kind);

        $this->actingAs($this->user)->get(route($kind.'s.show', $model))->assertOk()
            ->assertSee('No contacts recorded yet. Record one from the', false)
            ->assertSee('href="'.e(route('dashboard', ['open' => $model->contactKey()])).'"', false)
            ->assertSee('Not contacted yet')
            ->assertDontSee('<table', false);
    }

    #[DataProvider('kinds')]
    public function test_deleting_the_record_removes_its_history(string $kind): void
    {
        $model = $this->make($kind);
        $this->recordContact($model, '2026-12-01');

        $model->delete();

        $this->assertSame(0, Contact::count());
    }

    #[DataProvider('kinds')]
    public function test_the_emails_page_shows_the_form_summary_and_history_link(string $kind): void
    {
        $model = $this->make($kind);
        $prefix = $kind === 'congregation' ? 'boe-0' : 'ov-0';
        $this->recordContact($model, '2026-12-19');

        $html = $this->actingAs($this->user)->get(route('dashboard'))->assertOk()->getContent();

        $this->assertStringContainsString('<form method="POST" action="'.e($this->storeUrl($model)).'"', $html);
        $this->assertStringContainsString('<label for="'.$prefix.'-contacted-on"', $html);
        $this->assertStringContainsString('>Contacted on</label>', $html);
        // Not "Saved" until a save; the name is "Save contact date for …" in both states.
        $this->assertMatchesRegularExpression('/<button type="submit" data-contact-submit\s+class="[^"]*"><svg class="icon icon-saved [^"]*hidden.*?<\/svg>\s*<span class="group-data-\[state=saved\]:sr-only">Save<\/span><span aria-hidden="true" class="hidden group-data-\[state=saved\]:inline">Saved<\/span><span class="sr-only"> contact date for '.preg_quote(e($model->name), '/').'<\/span><\/button>/s', $html);
        $this->assertStringContainsString('<p id="'.$prefix.'-contact-status" role="status"', $html);
        $this->assertStringContainsString('Last contacted <time datetime="2026-12-19">December 19, 2026</time> by Jason Desk.', $html);
        $this->assertStringContainsString('href="'.e($model->contactShowRoute()).'#contact-history"', $html);
        $this->assertStringContainsString('View contact history<span class="sr-only"> for '.e($model->name).'</span>', $html);
        // The form comes before the To line.
        $this->assertLessThan(strpos($html, 'id="'.$prefix.'-to"'), strpos($html, 'id="'.$prefix.'-contacted-on"'));
    }

    public function test_items_without_contacts_read_not_contacted_yet(): void
    {
        $this->make('congregation');
        $this->make('department');

        $html = $this->actingAs($this->user)->get(route('dashboard'))->assertOk()->getContent();

        // Each make() also creates the other kind (for the volunteer): 2 congregations, 2 departments.
        $this->assertSame(4, substr_count($html, 'Not contacted yet.'));
    }

    public function test_the_unknown_congregation_group_has_no_contact_form(): void
    {
        Volunteer::factory()->create()->departments()->attach(Department::factory()->create());

        $html = $this->actingAs($this->user)->get(route('dashboard'))->assertOk()->getContent();

        $this->assertStringNotContainsString('boe-0-contacted-on', $html);
        $this->assertStringContainsString('ov-0-contacted-on', $html);
    }

    /** @param list<string> $needles */
    private function assertSeeOrder(string $html, array $needles): void
    {
        $last = -1;
        foreach ($needles as $needle) {
            $pos = strpos($html, $needle, $last + 1);
            $this->assertNotFalse($pos, "Missing {$needle}");
            $this->assertGreaterThan($last, $pos, "{$needle} is out of order");
            $last = $pos;
        }
    }
}
