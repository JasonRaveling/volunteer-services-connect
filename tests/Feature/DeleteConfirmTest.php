<?php

namespace Tests\Feature;

use App\Models\Congregation;
use App\Models\Department;
use App\Models\User;
use App\Models\Volunteer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * A-24: delete prompts must use a data-confirm attribute (read as plain text by
 * resources/js/confirm-submit.js), never an inline onsubmit="confirm('…')" that
 * names like O'Brien break and names like x'+alert(1)+' can inject script into.
 * A-25/A-23: the quick-add congregation modal lives outside the volunteer form.
 */
class DeleteConfirmTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{string}> */
    public static function trickyNames(): array
    {
        return [
            'apostrophe' => ["O'Brien"],
            'quotes' => ['Quote "Test"'],
            'script tag' => ['</script><b>x'],
            'injection' => ["x'+alert(1)+'"],
        ];
    }

    private function admin(): User
    {
        return User::factory()->create(['is_admin' => true]);
    }

    private function assertSafeConfirm(TestResponse $response, string $message): void
    {
        $response->assertOk()
            ->assertSee('data-confirm="'.e($message).'"', false)
            ->assertDontSee('onsubmit', false)
            ->assertDontSee('confirm(', false);

        // The raw (unescaped) name must never reach the HTML.
        $this->assertStringNotContainsString($message, $response->getContent());
    }

    #[DataProvider('trickyNames')]
    public function test_volunteer_delete_confirm_is_escaped(string $name): void
    {
        Volunteer::factory()->create(['first_name' => 'Sean', 'last_name' => $name]);

        $this->assertSafeConfirm(
            $this->actingAs($this->admin())->get(route('volunteers.index')),
            "Delete Sean {$name}?"
        );
    }

    #[DataProvider('trickyNames')]
    public function test_congregation_delete_confirm_is_escaped(string $name): void
    {
        Congregation::factory()->create(['name' => $name]);

        $this->assertSafeConfirm(
            $this->actingAs($this->admin())->get(route('congregations.index')),
            "Delete {$name}? Affected volunteers keep their data but lose this congregation."
        );
    }

    #[DataProvider('trickyNames')]
    public function test_department_delete_confirm_is_escaped(string $name): void
    {
        Department::factory()->create(['name' => $name]);

        $this->assertSafeConfirm(
            $this->actingAs($this->admin())->get(route('departments.index')),
            "Delete {$name}?"
        );
    }

    #[DataProvider('trickyNames')]
    public function test_user_delete_confirm_is_escaped(string $name): void
    {
        User::factory()->create(['name' => $name]);

        $this->assertSafeConfirm(
            $this->actingAs($this->admin())->get(route('users.index')),
            "Delete {$name}?"
        );
    }

    public function test_share_link_forms_use_data_confirm(): void
    {
        $department = Department::factory()->create(['share_token' => str_repeat('a', 48), 'share_token_created_at' => now()]);

        $this->actingAs($this->admin())
            ->get(route('departments.edit', $department))
            ->assertOk()
            ->assertSee('data-confirm="Generate a new link? The current link will stop working."', false)
            ->assertSee('data-confirm="Revoke the share link? It will stop working immediately."', false)
            ->assertDontSee('onsubmit', false);
    }

    public function test_quick_add_modal_is_outside_the_volunteer_form_and_labelled(): void
    {
        $html = $this->actingAs($this->admin())
            ->get(route('volunteers.create'))
            ->assertOk()
            ->assertSee('aria-label="Add a congregation"', false)
            ->assertSee('aria-labelledby="congregation-quick-add-title"', false)
            ->assertSee('id="congregation-quick-add-title"', false)
            ->assertSee('role="alert"', false)
            ->getContent();

        $volunteerForm = strpos($html, 'action="'.route('volunteers.store').'"');
        $volunteerFormEnd = strpos($html, '</form>', $volunteerForm);
        $modal = strpos($html, 'id="congregation-quick-add"');

        $this->assertNotFalse($volunteerForm);
        $this->assertNotFalse($modal);
        $this->assertGreaterThan($volunteerFormEnd, $modal, 'Quick-add modal must not be inside the volunteer form.');
        $this->assertStringContainsString('data-quick-add-form', substr($html, $modal));
    }

    public function test_quick_add_validation_errors_come_back_as_json(): void
    {
        Congregation::factory()->create(['name' => 'Ely']);

        $this->actingAs($this->admin())
            ->postJson(route('congregations.store'), ['name' => 'ely'])
            ->assertStatus(422)
            ->assertJsonPath('message', 'A congregation with this name already exists.')
            ->assertJsonValidationErrors('name');

        $this->actingAs($this->admin())
            ->postJson(route('congregations.store'), ['name' => 'Fenwick'])
            ->assertCreated()
            ->assertJsonPath('name', 'Fenwick');
    }
}
