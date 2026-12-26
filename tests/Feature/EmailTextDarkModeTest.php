<?php

namespace Tests\Feature;

use App\Models\Congregation;
use App\Models\Department;
use App\Models\User;
use App\Models\Volunteer;
use App\Support\EmailGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** T-120: email previews follow dark mode by mapping the generated inline colours in app.css. */
class EmailTextDarkModeTest extends TestCase
{
    use RefreshDatabase;

    /** @return list<string> every inline colour EmailGenerator can write */
    private function emailColours(): array
    {
        $colours = array_map(fn (array $status) => $status['color_email'], config('ivs.statuses'));
        $colours[] = config('ivs.unknown_congregation_section.color_email');
        $colours[] = '#666'; // the "(updated …)" note

        return array_values(array_unique($colours));
    }

    public function test_every_generated_email_colour_has_a_dark_mode_rule(): void
    {
        $css = file_get_contents(resource_path('css/app.css'));
        $start = strpos($css, ':root[data-theme="dark"] .email-text');
        $this->assertNotFalse($start, 'app.css has the dark .email-text block');
        $block = substr($css, $start, 1500);

        foreach ($this->emailColours() as $hex) {
            $this->assertMatchesRegularExpression(
                '/\[style\*="color:'.preg_quote($hex, '/').'"\]\s*\{\s*color:\s*var\(--color-[a-z]+-\d+\)\s*!important;/',
                $block,
                "No dark-mode rule for {$hex}: add one to the .email-text dark block in app.css.",
            );
        }
    }

    public function test_the_generator_writes_the_colours_exactly_as_the_css_matches_them(): void
    {
        $department = Department::factory()->create();
        foreach (['waiting', 'denied', 'approved'] as $status) {
            Volunteer::factory()->for(Congregation::factory())->create(['status' => $status])->departments()->attach($department);
        }
        Volunteer::factory()->create()->departments()->attach($department); // unknown congregation

        $html = app(EmailGenerator::class)->volunteerListHtml($department->volunteers()->get());
        foreach ($this->emailColours() as $hex) {
            $this->assertStringContainsString('color:'.$hex.';', $html);
        }
    }

    public function test_the_previews_are_no_longer_light_islands(): void
    {
        $email = file_get_contents(resource_path('views/partials/email-body.blade.php'));
        $share = file_get_contents(resource_path('views/share/show.blade.php'));

        foreach ([$email, $share] as $view) {
            $this->assertDoesNotMatchRegularExpression('/class="email-text[^"]*"[^>]*data-theme="light"/', $view);
            $this->assertMatchesRegularExpression('/class="email-text[^"]*dark:bg-gray-900 dark:text-gray-100/', $view);
        }
        $this->assertStringContainsString('dark:ring-gray-800 forced-colors:border forced-colors:border-solid forced-colors:border-[CanvasText]', $share);
    }

    public function test_the_rendered_emails_page_keeps_the_original_inline_colours(): void
    {
        $user = User::factory()->create();
        $department = Department::factory()->create();
        Volunteer::factory()->for(Congregation::factory())->create(['status' => 'denied'])->departments()->attach($department);

        $html = $this->actingAs($user)->get(route('dashboard'))->assertOk()->getContent();
        $this->assertStringContainsString('color:#890000;', $html);
        $this->assertStringNotContainsString('class="email-text bg-white p-4 text-gray-900" data-theme="light"', $html);
    }
}
