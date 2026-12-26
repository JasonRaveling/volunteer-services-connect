<?php

namespace Tests\Feature;

use App\Models\Congregation;
use App\Models\Department;
use App\Models\User;
use App\Models\Volunteer;
use App\Support\EmailGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Congregation (BOE) emails leave out "(updated …)"; department emails and the share page keep it (T-106). */
class CongregationEmailDatesTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_congregation_emails_drop_the_updated_date(): void
    {
        $this->travelTo('2026-12-01 18:00:00');
        $ely = Congregation::factory()->create(['name' => 'Ely']);
        $parking = Department::factory()->create(['name' => 'Parking', 'share_token' => str_repeat('e', 48), 'share_token_created_at' => now()]);
        foreach (['waiting' => 'Wes', 'denied' => 'Dee', 'approved' => 'Amy'] as $status => $first) {
            $volunteer = Volunteer::factory()->for($ely)->create(['first_name' => $first, 'last_name' => 'Person', 'status' => $status]);
            $volunteer->departments()->attach($parking);
        }

        $html = $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertOk()->getContent();

        // The BOE email body (the congregation's accordion panel) has the names but no dates.
        $boe = substr($html, strpos($html, 'id="boe-pane"'), strpos($html, 'id="overseer-pane"') - strpos($html, 'id="boe-pane"'));
        $this->assertStringContainsString('Amy Person (Parking)</li>', $boe);
        $this->assertStringNotContainsString('(updated', $boe);

        // The department email keeps one date per volunteer.
        $overseer = substr($html, strpos($html, 'id="overseer-pane"'));
        $this->assertSame(3, substr_count($overseer, '<small style="color:#666;">(updated 12/01/2026)</small>'));

        // The share page list view keeps them too.
        $share = $this->get(route('share.show', $parking->share_token))->assertOk()->getContent();
        $this->assertSame(3, substr_count($share, '(updated 12/01/2026)'));
    }

    public function test_the_option_removes_only_the_date_span(): void
    {
        $volunteer = Volunteer::factory()->for(Congregation::factory())->create(['first_name' => 'Kay', 'last_name' => 'Known', 'status' => 'approved', 'notes_public' => 'Note']);
        $volunteer->load('departments');
        $generator = new EmailGenerator;

        $with = $generator->volunteerListHtml(collect([$volunteer]));
        $without = $generator->volunteerListHtml(collect([$volunteer]), withDates: false);

        $this->assertMatchesRegularExpression('/ <small style="color:#666;">\(updated [^)]+\)<\/small>/', $with);
        $this->assertSame(preg_replace('/ <small style="color:#666;">\(updated [^)]+\)<\/small>/', '', $with), $without);
        $this->assertStringContainsString('Kay Known — Note</li>', $without);
    }
}
