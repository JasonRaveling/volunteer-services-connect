<?php

namespace Tests\Feature;

use App\Models\Congregation;
use App\Models\Department;
use App\Models\User;
use App\Models\Volunteer;
use App\Support\EmailGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Illuminate\View\ViewException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** <x-icon> (Heroicons, inline SVG) replaces emoji/symbol icons in the UI (T-031). */
class IconTest extends TestCase
{
    use RefreshDatabase;

    public function test_icons_are_decorative_inline_svgs_by_default(): void
    {
        $html = Blade::render('<x-icon name="delete" class="me-1" />');

        $this->assertStringStartsWith('<svg class="icon icon-delete me-1"', $html);
        $this->assertStringContainsString('fill="currentColor"', $html);
        $this->assertStringContainsString('viewBox="0 0 20 20"', $html);
        $this->assertStringContainsString('aria-hidden="true"', $html);
        $this->assertStringContainsString('focusable="false"', $html);
        $this->assertStringContainsString('<path', $html);
    }

    public function test_the_viewbox_follows_the_mapped_heroicons_set(): void
    {
        $this->assertStringContainsString('viewBox="0 0 16 16"', Blade::render('<x-icon name="back" />'));
        $this->assertStringContainsString('viewBox="0 0 24 24"', Blade::render('<x-icon name="menu" />'));
    }

    public function test_edit_uses_the_pencil_square_icon(): void
    {
        // T-049: the human chose pencil-square for every Edit button and link.
        $this->assertSame('20/solid/pencil-square', config('icons.map.edit'));

        $svg = File::get(resource_path('icons/heroicons/20/solid/pencil-square.svg'));
        preg_match('/<svg[^>]*>(.*)<\/svg>/s', $svg, $m);
        $html = Blade::render('<x-icon name="edit" />');

        $this->assertStringContainsString(trim($m[1]), $html);
        $this->assertStringContainsString('viewBox="0 0 20 20"', $html);
        $this->assertStringContainsString('aria-hidden="true"', $html);
        $this->assertFileDoesNotExist(resource_path('icons/heroicons/20/solid/pencil.svg')); // no longer mapped
    }

    public function test_the_two_factor_chooser_shows_an_icon_for_each_option(): void
    {
        // T-050: qr-code for the app, key for a security key; decorative, names unchanged.
        $this->assertSame('24/solid/qr-code', config('icons.map.authenticator-app'));
        $this->assertSame('24/solid/key', config('icons.map.security-key'));

        $html = $this->actingAs(User::factory()->create())->get(route('profile.two-factor.start'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<svg class="icon icon-authenticator-app [^"]*" [^>]*viewBox="0 0 24 24"\s+aria-hidden="true"\s+focusable="false">.*?<\/svg>\s*<div class="min-w-0">\s*<a href="[^"]*" class="[^"]*">\s*Use an authenticator app\s*<\/a>/s', $html);
        $this->assertMatchesRegularExpression('/<svg class="icon icon-security-key [^"]*" [^>]*viewBox="0 0 24 24"\s+aria-hidden="true"\s+focusable="false">.*?<\/svg>\s*<div class="min-w-0">\s*<a href="[^"]*" class="[^"]*">\s*Use a security key or passkey\s*<\/a>/s', $html);
    }

    public function test_a_label_makes_a_meaningful_image_instead(): void
    {
        $html = Blade::render('<x-icon name="on" label="Two-factor on" />');

        $this->assertStringContainsString('role="img" aria-label="Two-factor on"', $html);
        $this->assertStringNotContainsString('aria-hidden', $html);
    }

    public function test_unknown_names_fail_loudly_outside_production(): void
    {
        $this->expectException(ViewException::class);
        $this->expectExceptionMessage('Unknown icon [no-such-icon]');

        Blade::render('<x-icon name="no-such-icon" />');
    }

    public function test_mapped_files_cannot_escape_the_icon_folder(): void
    {
        config(['icons.map.evil' => '../../../.env']);

        $this->expectException(ViewException::class);
        $this->expectExceptionMessage('Unknown icon [evil]');

        Blade::render('<x-icon name="evil" />');
    }

    public function test_every_mapped_icon_is_vendored_with_its_licence(): void
    {
        $this->assertFileExists(resource_path('icons/heroicons/LICENSE'));

        foreach (config('icons.map') as $name => $file) {
            $this->assertFileExists(resource_path("icons/heroicons/{$file}.svg"), "Icon [{$name}] is not vendored; run php artisan icons:sync.");
        }
    }

    /** @return array<string, array{0: string}> */
    public static function retiredIcons(): array
    {
        return [
            'pencil emoji' => ['✏'], 'wastebasket' => ['🗑'], 'full-width plus' => ['＋'],
            'left arrow' => ['←'], 'check mark' => ['✓'], 'waiting symbol' => ['◴'], 'empty set' => ['∅'],
            'ballot check' => ['🗸'], 'sun entity' => ['&#9728;'], 'moon entity' => ['&#127769;'],
            'desktop entity' => ['&#128421;'], 'rarr entity' => ['&rarr;'], 'ascii plus label' => ['+ Add'],
        ];
    }

    #[DataProvider('retiredIcons')]
    public function test_retired_emoji_and_symbol_icons_are_gone_from_views_and_js(string $needle): void
    {
        $files = array_merge(File::allFiles(resource_path('views')), File::allFiles(resource_path('js')));

        foreach ($files as $file) {
            $this->assertStringNotContainsString($needle, $file->getContents(), "Found [{$needle}] in {$file->getRelativePathname()}");
        }
    }

    public function test_row_actions_have_unique_names_and_status_text_stays(): void
    {
        $department = Department::factory()->create(['name' => 'Attendants']);
        $sean = Volunteer::factory()->create(['first_name' => 'Sean', 'last_name' => "O'Brien", 'status' => 'approved']);
        $ana = Volunteer::factory()->create(['first_name' => 'Ana', 'last_name' => 'Abbott', 'status' => 'waiting']);
        $sean->departments()->attach($department);

        $this->actingAs(User::factory()->create())->get(route('volunteers.index'))
            ->assertOk()
            ->assertSee('aria-label="Edit Sean O&#039;Brien"', false)
            ->assertSee('aria-label="Delete Sean O&#039;Brien"', false)
            ->assertSee('aria-label="Edit Ana Abbott"', false)
            ->assertSee('class="icon icon-status-approved size-3"', false)
            ->assertSee('Approved')
            ->assertSee('Awaiting Approval');
    }

    public function test_emails_keep_plain_text_status_symbols_with_the_new_check_mark(): void
    {
        $this->assertSame('✓', config('ivs.statuses.approved.icon'));

        $html = (new EmailGenerator)->volunteerListHtml(collect([
            Volunteer::factory()->for(Congregation::factory())->create(['status' => 'approved']),
            Volunteer::factory()->for(Congregation::factory())->create(['status' => 'waiting']),
        ])->each->load('departments'));

        $this->assertStringContainsString('✓ Approved', $html);
        $this->assertStringContainsString('◴ Awaiting Approval', $html);
        $this->assertStringNotContainsString('<svg', $html);
    }
}
