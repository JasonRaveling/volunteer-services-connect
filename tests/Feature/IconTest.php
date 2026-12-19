<?php

namespace Tests\Feature;

use App\Models\Congregation;
use App\Models\Department;
use App\Models\User;
use App\Models\Volunteer;
use App\Support\EmailGenerator;
use App\Support\TwoFactor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Illuminate\View\ViewException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** <x-icon> (Font Awesome Free, inline SVG; T-031, T-053) replaces emoji/symbol icons in the UI. */
class IconTest extends TestCase
{
    use RefreshDatabase;

    public function test_icons_are_decorative_inline_svgs_by_default(): void
    {
        $html = Blade::render('<x-icon name="delete" class="me-1" />');

        $this->assertStringStartsWith('<svg class="icon icon-delete me-1"', $html);
        $this->assertStringContainsString('fill="currentColor"', $html);
        $this->assertStringContainsString('viewBox="0 0 640 640"', $html);
        $this->assertStringContainsString('aria-hidden="true"', $html);
        $this->assertStringContainsString('focusable="false"', $html);
        $this->assertStringContainsString('<path', $html);
        // The licence comment stays in the file, not in every page.
        $this->assertStringNotContainsString('<!--', $html);
    }

    public function test_every_icon_has_the_same_square_box_so_icons_line_up(): void
    {
        // T-053: FA icons vary in width; the fixed-width "svgs-full" files centre each one in
        // a 640×640 box, so size-4/5/6 give the same box for a narrow xmark and a wide sun.
        foreach (array_keys(config('icons.map')) as $name) {
            $html = Blade::render('<x-icon name="'.$name.'" />');
            $this->assertStringContainsString('viewBox="0 0 640 640"', $html, "Icon [{$name}]");
            $this->assertStringContainsString('width="1em" height="1em"', $html, "Icon [{$name}]");
        }
    }

    public function test_edit_uses_the_pen_to_square_icon(): void
    {
        // T-049 chose a pencil-in-a-square for every Edit button and link; T-053: FA's pen-to-square.
        $this->assertSame('solid/pen-to-square', config('icons.map.edit'));

        $svg = File::get(resource_path('icons/fontawesome/solid/pen-to-square.svg'));
        preg_match('/<path[^>]*>/', $svg, $m);
        $html = Blade::render('<x-icon name="edit" />');

        $this->assertStringContainsString($m[0], $html);
        $this->assertStringContainsString('aria-hidden="true"', $html);
    }

    public function test_theme_auto_uses_the_half_filled_circle(): void
    {
        // T-053: the human's choice for "Auto", in the header button and the menu item.
        $this->assertSame('solid/circle-half-stroke', config('icons.map.theme-auto'));
        $this->assertSame(2, substr_count(
            $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertOk()->getContent(),
            'class="icon icon-theme-auto',
        ));
    }

    public function test_heroicons_are_gone(): void
    {
        $this->assertDirectoryDoesNotExist(resource_path('icons/heroicons'));
        $package = json_decode(File::get(base_path('package.json')), true);
        $dev = $package['devDependencies'] ?? [];
        $this->assertArrayNotHasKey('heroicons', $dev + ($package['dependencies'] ?? []));
        $this->assertSame('7.3.1', $dev['@fortawesome/fontawesome-free'] ?? null, 'Pin Font Awesome Free exactly.');
    }

    public function test_the_two_factor_chooser_shows_an_icon_for_each_option(): void
    {
        // T-050: qr-code for the app, key for a security key; decorative, names unchanged.
        $this->assertSame('solid/qrcode', config('icons.map.authenticator-app'));
        $this->assertSame('solid/key', config('icons.map.security-key'));

        $html = $this->actingAs(User::factory()->create())->get(route('profile.two-factor.start'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<svg class="icon icon-authenticator-app [^"]*" [^>]*viewBox="0 0 640 640"\s+aria-hidden="true"\s+focusable="false">.*?<\/svg>\s*<div class="min-w-0">\s*<a href="[^"]*" class="[^"]*">\s*Use an authenticator app\s*<\/a>/s', $html);
        $this->assertMatchesRegularExpression('/<svg class="icon icon-security-key [^"]*" [^>]*viewBox="0 0 640 640"\s+aria-hidden="true"\s+focusable="false">.*?<\/svg>\s*<div class="min-w-0">\s*<a href="[^"]*" class="[^"]*">\s*Use a security key or passkey\s*<\/a>/s', $html);
    }

    public function test_the_profile_two_factor_section_shows_the_method_icons(): void
    {
        // T-054: the chooser's icons, left of the "Authenticator app" and "Security keys"
        // headings, decorative, with two-factor sign-in off and on.
        $off = User::factory()->create();
        $tfa = app(TwoFactor::class);
        $on = User::factory()->create();
        $tfa->pendingSecret($on);
        $tfa->confirm($on, $tfa->currentStep());

        foreach (['off' => $off, 'on' => $on->fresh()] as $state => $user) {
            $html = $this->actingAs($user)->get(route('profile.edit'))->assertOk()->getContent();
            foreach (['authenticator-app' => 'Authenticator app', 'security-key' => 'Security keys'] as $icon => $heading) {
                $this->assertMatchesRegularExpression(
                    '/<h3 class="[^"]*flex items-center gap-2[^"]*"><svg class="icon icon-'.$icon.' size-5 shrink-0 text-indigo-600 dark:text-indigo-400"[^>]*aria-hidden="true"\s+focusable="false">.*?<\/svg>\s*'.$heading.'<\/h3>/s',
                    $html,
                    "{$heading} ({$state})",
                );
            }
            $this->assertMatchesRegularExpression('/<h2 id="tfa-heading"[^>]*>Two-factor sign-in<\/h2>/', $html);
        }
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

    public function test_icons_sync_copies_from_the_pinned_package_and_names_a_missing_icon(): void
    {
        if (! is_dir(base_path('node_modules/@fortawesome/fontawesome-free/svgs-full'))) {
            $this->markTestSkipped('npm install has not been run.');
        }

        // Same files as committed (sync is idempotent), plus one bad entry that must be reported.
        config(['icons.map.bogus' => 'solid/no-such-icon']);
        $this->artisan('icons:sync')
            ->expectsOutputToContain('Missing icon [solid/no-such-icon] in Font Awesome Free.')
            ->assertFailed();

        $this->assertFileEquals(
            base_path('node_modules/@fortawesome/fontawesome-free/svgs-full/solid/sun.svg'),
            resource_path('icons/fontawesome/solid/sun.svg'),
        );
        $this->assertFileDoesNotExist(resource_path('icons/fontawesome/solid/no-such-icon.svg'));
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
        $this->assertFileExists(resource_path('icons/fontawesome/LICENSE.txt'));
        $this->assertStringContainsString('Font Awesome', File::get(base_path('THIRD-PARTY-NOTICES.md')));

        foreach (config('icons.map') as $name => $file) {
            $path = resource_path("icons/fontawesome/{$file}.svg");
            $this->assertFileExists($path, "Icon [{$name}] is not vendored; run php artisan icons:sync.");
            // CC BY 4.0: the attribution comment stays in each copied file.
            $this->assertMatchesRegularExpression('/<!--! Font Awesome Free 7\.3\.1 .*CC BY 4\.0.*-->/', File::get($path), "Icon [{$name}] lost its licence comment.");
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
