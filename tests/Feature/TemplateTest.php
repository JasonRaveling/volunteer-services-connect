<?php

namespace Tests\Feature;

use App\Models\EmailTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TemplateTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected(): void
    {
        $this->get(route('templates.edit'))->assertRedirect(route('login'));
    }

    public function test_edit_page_shows_the_users_templates(): void
    {
        $user = User::factory()->create();
        EmailTemplate::create(['user_id' => $user->id, 'type' => 'boe', 'subject' => 'My BOE subject', 'body_html' => '<p>boe</p>']);
        EmailTemplate::create(['user_id' => $user->id, 'type' => 'overseer', 'subject' => 'My overseer subject', 'body_html' => '<p>ov</p>']);

        $this->actingAs($user)->get(route('templates.edit'))
            ->assertOk()
            ->assertSee('My BOE subject')
            ->assertSee('My overseer subject')
            ->assertSee('Insert variable');
    }

    public function test_edit_creates_defaults_when_a_user_has_none(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('templates.edit'))->assertOk();

        $this->assertDatabaseHas('email_templates', ['user_id' => $user->id, 'type' => 'boe']);
        $this->assertDatabaseHas('email_templates', ['user_id' => $user->id, 'type' => 'overseer']);
    }

    public function test_update_saves_both_templates(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->put(route('templates.update'), [
            'boe_subject' => 'New BOE',
            'boe_body' => '<p>New BOE body {{ congregation_name }}</p>',
            'overseer_subject' => 'New Overseer',
            'overseer_body' => '<p>New overseer body</p>',
        ])->assertRedirect(route('templates.edit'));

        $this->assertDatabaseHas('email_templates', ['user_id' => $user->id, 'type' => 'boe', 'subject' => 'New BOE']);
        $this->assertDatabaseHas('email_templates', ['user_id' => $user->id, 'type' => 'overseer', 'subject' => 'New Overseer']);
    }

    public function test_update_only_affects_the_current_users_templates(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        EmailTemplate::create(['user_id' => $other->id, 'type' => 'boe', 'subject' => 'Other BOE', 'body_html' => '<p>x</p>']);

        $this->actingAs($me)->put(route('templates.update'), [
            'boe_subject' => 'Mine', 'boe_body' => '<p>mine</p>',
            'overseer_subject' => 'Mine OV', 'overseer_body' => '<p>mine</p>',
        ])->assertRedirect();

        $this->assertDatabaseHas('email_templates', ['user_id' => $other->id, 'subject' => 'Other BOE']);
        $this->assertSame(2, EmailTemplate::where('user_id', $me->id)->count());
    }

    public function test_subject_is_required(): void
    {
        $this->actingAs(User::factory()->create())
            ->from(route('templates.edit'))
            ->put(route('templates.update'), [
                'boe_subject' => '', 'boe_body' => '<p>x</p>',
                'overseer_subject' => 'x', 'overseer_body' => '<p>x</p>',
            ])
            ->assertRedirect(route('templates.edit'))
            ->assertSessionHasErrors('boe_subject');
    }

    public function test_editor_body_has_a_label_id_and_a_keyboard_hint(): void
    {
        $this->actingAs(User::factory()->create())->get(route('templates.edit'))
            ->assertOk()
            ->assertSee('<label class="form-label" id="boe-body-label" data-editor-body-label>Body</label>', false)
            ->assertSee('id="overseer-body-hint" data-editor-body-hint>Tab moves to the next field. To nest a list item, use the indent buttons in the toolbar.</div>', false);
    }
}
