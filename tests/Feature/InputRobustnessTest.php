<?php

namespace Tests\Feature;

use App\Models\Congregation;
use App\Models\Department;
use App\Models\User;
use App\Models\Volunteer;
use App\Support\OldInput;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** F-09: odd input (arrays where a string is expected) never causes a 500. */
class InputRobustnessTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['is_admin' => true]);
    }

    public function test_volunteer_list_ignores_array_and_malformed_filters(): void
    {
        $department = Department::factory()->create();
        Volunteer::factory()->create(['first_name' => 'Zelda']);

        $queries = [
            'q[]=x', 'status[]=approved', 'department[]='.$department->id, 'congregation[]=1',
            'page[]=2', 'department=abc', 'congregation=1%20OR%201', 'status=nope',
            'q[a][b]=c&status[]=x&department[]=1&congregation[]=1',
        ];

        foreach ($queries as $query) {
            $this->actingAs($this->admin)->get('/volunteers?'.$query)
                ->assertOk()
                ->assertSee('Zelda');
        }
    }

    public function test_volunteer_list_still_filters_with_valid_values(): void
    {
        Volunteer::factory()->create(['first_name' => 'Zelda', 'status' => 'approved']);
        Volunteer::factory()->create(['first_name' => 'Yorick', 'status' => 'waiting']);

        $this->actingAs($this->admin)->get('/volunteers?q=zel')->assertSee('Zelda')->assertDontSee('Yorick');
        $this->actingAs($this->admin)->get('/volunteers?status=waiting')->assertSee('Yorick')->assertDontSee('Zelda');
    }

    public function test_other_pages_ignore_stray_array_params(): void
    {
        foreach (['/', '/?open[]=unknown', '/departments?x[]=1', '/congregations?page[]=1', '/activity?page[]=1', '/users?page[]=x', '/templates?x[]=1', '/settings?x[]=1'] as $url) {
            $this->actingAs($this->admin)->get($url)->assertOk();
        }
    }

    public function test_congregation_forms_reject_array_names_with_validation_errors(): void
    {
        $congregation = Congregation::factory()->create();

        $this->actingAs($this->admin)->post(route('congregations.store'), ['name' => ['x']])
            ->assertRedirect()->assertSessionHasErrors('name');
        $this->actingAs($this->admin)->put(route('congregations.update', $congregation), ['name' => ['x'], 'version' => 0])
            ->assertRedirect()->assertSessionHasErrors('name');
        $this->actingAs($this->admin)->postJson(route('congregations.store'), ['name' => ['x'], 'email' => ['y']])
            ->assertStatus(422)->assertJsonValidationErrors(['name', 'email']);
    }

    public function test_department_forms_reject_array_names_and_bad_overseer_shapes(): void
    {
        $department = Department::factory()->create();

        $this->actingAs($this->admin)->post(route('departments.store'), ['name' => ['x'], 'overseers' => 'nope'])
            ->assertRedirect()->assertSessionHasErrors(['name', 'overseers']);
        $this->actingAs($this->admin)->post(route('departments.store'), ['name' => 'Parking', 'overseers' => ['just a string']])
            ->assertRedirect()->assertSessionHasErrors('overseers');
        $this->actingAs($this->admin)->put(route('departments.update', $department), ['name' => ['x'], 'overseers' => [['name' => ['y']]], 'version' => 0])
            ->assertRedirect()->assertSessionHasErrors(['name', 'overseers.0.name']);
    }

    public function test_volunteer_form_rejects_array_fields(): void
    {
        $this->actingAs($this->admin)->post(route('volunteers.store'), [
            'first_name' => ['a'], 'last_name' => ['b'], 'status' => ['approved'],
            'congregation_id' => ['1'], 'departments' => 'x', 'notes_public' => ['n'],
        ])->assertRedirect()->assertSessionHasErrors(['first_name', 'last_name', 'status', 'departments']);
    }

    public function test_settings_and_templates_reject_array_fields(): void
    {
        $this->actingAs($this->admin)->put(route('settings.update'), ['timezone' => ['y'], 'time_format' => ['x']])
            ->assertRedirect()->assertSessionHasErrors(['timezone', 'time_format']);

        $this->actingAs($this->admin)->put(route('templates.update'), ['boe_subject' => ['x'], 'boe_body' => ['y']])
            ->assertRedirect()->assertSessionHasErrors(['boe_subject', 'boe_body']);
    }

    /** @return array<string, array{0: string, 1: bool}> page path => [path, signed in as admin] */
    public static function formPages(): array
    {
        return [
            'emails page (contact dates)' => ['/', true],
            'emails page, assigned to me (T-089)' => ['/?assigned=me', true],
            'volunteer create' => ['/volunteers/create', true],
            'volunteer edit' => ['/volunteers/{volunteer}/edit', true],
            'congregation create' => ['/congregations/create', true],
            'congregation edit' => ['/congregations/{congregation}/edit', true],
            'department create' => ['/departments/create', true],
            'department edit + share' => ['/departments/{department}/edit', true],
            'user create' => ['/users/create', true],
            'user edit' => ['/users/{user}/edit', true],
            'settings' => ['/settings', true],
            'templates' => ['/templates', true],
            'profile' => ['/profile', true],
            'login' => ['/login', false],
            'forgot password' => ['/password/reset', false],
            'reset password' => ['/password/reset/{token}', false],
        ];
    }

    /**
     * T-034 re-check: send each field of each form as an array (one at a time) and
     * follow the redirect back, where old() re-fills the form. Never a 500.
     */
    #[DataProvider('formPages')]
    public function test_array_values_in_any_form_field_never_crash_the_page_it_returns_to(string $path, bool $signedIn): void
    {
        $department = Department::factory()->create(['share_token' => str_repeat('b', 48), 'share_token_created_at' => now()]);
        $department->overseers()->create(['name' => 'Bro A']);
        // In a congregation and a department, so the Emails page has its contact forms (T-086).
        $volunteer = Volunteer::factory()->for(Congregation::factory())->create();
        $volunteer->departments()->attach($department);
        $replacements = [
            '{volunteer}' => $volunteer->id,
            '{congregation}' => Congregation::factory()->create()->id,
            '{department}' => $department->id,
            '{user}' => User::factory()->create()->id,
            '{token}' => Password::broker()->createToken($this->admin),
        ];
        $page = strtr($path, $replacements);

        if ($signedIn) {
            $this->actingAs($this->admin);
        }

        $forms = $this->formsOn($this->get($page)->assertOk()->getContent());
        $this->assertNotEmpty($forms, "No forms found on {$page}");

        foreach ($forms as [$method, $action, $fields]) {
            foreach ($fields as $field) {
                parse_str("{$field}[]=x&{$field}[k][j]=y", $params);
                $params['_token'] = csrf_token();

                $response = $this->from($page)->followingRedirects()->call($method, $action, $params);

                $this->assertLessThan(500, $response->status(), "{$method} {$action} with {$field}[] (from {$page})");
            }
        }
    }

    public function test_old_input_cleaning_keeps_only_the_expected_shapes(): void
    {
        $this->assertSame([
            'first_name' => 'Ann',
            'congregation_id' => null,
            'departments' => ['1', 1 => '2'],
            'overseers' => [['name' => 'Bro A', 'email' => 'a@example.com'], ['name' => 'Bro B']],
        ], OldInput::clean([
            'first_name' => 'Ann',
            'last_name' => ['x'],
            'congregation_id' => null,
            'departments' => ['1', '2', ['nested']],
            'overseers' => [['name' => 'Bro A', 'email' => 'a@example.com'], ['name' => 'Bro B', 'email' => ['x']], 'just text', ['other' => 'x']],
            'notes_public' => ['a' => ['b' => 'c']],
        ]));

        // Array fields must actually be arrays.
        $this->assertSame([], OldInput::clean(['departments' => 'x', 'overseers' => 'nope']));
    }

    /**
     * Every same-site POST/PUT form on the page except logout and deletes:
     * [method, action path, field names].
     *
     * @return list<array{0: string, 1: string, 2: list<string>}>
     */
    private function formsOn(string $html): array
    {
        $dom = new DOMDocument;
        @$dom->loadHTML($html);
        $xpath = new DOMXPath($dom);
        $forms = [];

        /** @var DOMElement $form */
        foreach ($xpath->query('//form[translate(@method, "POST", "post")="post"]') as $form) {
            $action = parse_url($form->getAttribute('action'), PHP_URL_PATH) ?: '/';
            $method = strtoupper($xpath->evaluate('string(.//input[@name="_method"]/@value)', $form) ?: 'POST');

            if ($method === 'DELETE' || str_ends_with($action, '/logout')) {
                continue;
            }

            // Fields inside the form plus any linked with form="id" (e.g. the quick-add modal).
            $id = $form->getAttribute('id');
            $query = './/*[@name]'.($id ? ' | //*[@form="'.$id.'"][@name]' : '');
            $fields = [];
            foreach ($xpath->query($query, $form) as $field) {
                $name = preg_replace('/\[\]$/', '', $field->getAttribute('name'));
                if (! in_array($name, ['_token', '_method'], true) && ! str_contains($name, '__INDEX__')) {
                    $fields[] = $name;
                }
            }

            $forms[] = [$method, $action, array_values(array_unique($fields))];
        }

        return $forms;
    }

    public function test_share_unlock_with_an_array_passphrase_is_just_wrong(): void
    {
        $department = Department::factory()->create([
            'share_token' => str_repeat('a', 48),
            'share_token_created_at' => now(),
            'share_passphrase_hash' => Hash::make('open sesame'),
        ]);

        $this->from(route('share.show', $department->share_token))
            ->post(route('share.unlock', $department->share_token), ['passphrase' => ['open sesame']])
            ->assertRedirect()->assertSessionHasErrors('passphrase');
    }
}
