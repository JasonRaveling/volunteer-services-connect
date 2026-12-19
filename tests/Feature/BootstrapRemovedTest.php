<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Tailwind migration phase 5 (T-046): Bootstrap and Sass are gone, the temporary `tw:`
 * class prefix is gone, and the 2px outline in resources/css/app.css is the only focus
 * indicator (no focus rings or shadows doubling it up). Scans every view, view class,
 * script and stylesheet so a stray Bootstrap class can't creep back in.
 */
class BootstrapRemovedTest extends TestCase
{
    /** Bootstrap-only class names (Tailwind has none of these). */
    private const BOOTSTRAP_CLASSES = '/class="[^"]*(?<![\w:\[-])(btn|btn-[a-z-]+|form-control|form-select|form-check[a-z-]*|form-label|form-text|input-group[a-z-]*|alert|alert-[a-z]+|card|card-[a-z]+|badge|row|col|col-\d+|col-(sm|md|lg|xl|xxl)(-\d+)?|d-(none|flex|block|inline|inline-block|grid)|text-body-secondary|text-bg-[a-z]+|visually-hidden[a-z-]*|modal[a-z-]*|navbar[a-z-]*|nav-(link|item|tabs|pills)|dropdown-(menu|item|toggle|divider)|h[1-6]|table-(striped|responsive|hover|bordered|sm)|list-group[a-z-]*|g-\d|gap-\d-[a-z]+|ms-\d|me-\d|ps-\d|pe-\d|fw-[a-z]+|fs-\d|text-muted|link-[a-z]+)(?![\w-])/';

    /** @return list<string> */
    private function files(string $dir, string $pattern): array
    {
        $files = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if (preg_match($pattern, $file->getFilename())) {
                $files[] = $file->getPathname();
            }
        }
        sort($files);

        return $files;
    }

    /** @return list<string> */
    private function sources(): array
    {
        return array_merge(
            $this->files(resource_path('views'), '/\.blade\.php$/'),
            $this->files(app_path('View'), '/\.php$/'),
            $this->files(resource_path('js'), '/\.js$/'),
            $this->files(resource_path('css'), '/\.css$/'),
        );
    }

    public function test_no_bootstrap_markup_data_attributes_or_tw_prefix_anywhere(): void
    {
        $sources = $this->sources();
        $this->assertGreaterThan(50, count($sources));

        foreach ($sources as $file) {
            $source = file_get_contents($file);
            $name = str_replace(base_path().'/', '', $file);

            $this->assertDoesNotMatchRegularExpression(self::BOOTSTRAP_CLASSES, $source, $name);
            $this->assertStringNotContainsString('data-bs-', $source, $name);
            // The temporary prefix (tw:flex, tw:dark:…) and Tailwind's prefix() import option.
            $this->assertDoesNotMatchRegularExpression('/(?<![\w-])tw:[a-z\[!-]|prefix\(tw\)/', $source, $name);
        }
    }

    public function test_one_focus_indicator_no_rings_or_shadows(): void
    {
        foreach ($this->sources() as $file) {
            $source = file_get_contents($file);
            $name = str_replace(base_path().'/', '', $file);

            $this->assertDoesNotMatchRegularExpression('/(?<![\w-])(focus|focus-visible|focus-within):(ring|shadow|outline-(?!none\b))[\w\/-]*/', $source, $name);
        }

        $css = file_get_contents(resource_path('css/app.css'));
        $this->assertDoesNotMatchRegularExpression('/outline:\s*3px|--app-focus-color/', $css, 'The old Bootstrap-era 3px focus rule is gone.');
        $this->assertMatchesRegularExpression('/:focus-visible,\s*\[data-focus-visible\]:focus\s*\{\s*@apply outline-2 outline-offset-2 outline-indigo-600 dark:outline-indigo-400;/', $css);
    }

    public function test_bootstrap_and_sass_are_not_installed_or_built(): void
    {
        $package = json_decode(file_get_contents(base_path('package.json')), true);
        $deps = array_keys(($package['dependencies'] ?? []) + ($package['devDependencies'] ?? []));
        foreach (['bootstrap', '@popperjs/core', 'sass', 'sass-embedded'] as $removed) {
            $this->assertNotContains($removed, $deps);
        }

        $this->assertDirectoryDoesNotExist(resource_path('sass'));
        $this->assertFileDoesNotExist(resource_path('js/bootstrap-bridge.js'));
        $this->assertFileDoesNotExist(resource_path('views/partials/copy-field.blade.php'));
        $this->assertStringNotContainsString('sass', file_get_contents(base_path('vite.config.js')));
        $this->assertStringNotContainsString('useBootstrap', file_get_contents(app_path('Providers/AppServiceProvider.php')));
    }

    public function test_status_badge_variants_are_badge_variants(): void
    {
        foreach (config('ivs.statuses') as $key => $status) {
            $this->assertArrayNotHasKey('color_ui_variant', $status, $key);
            $this->assertContains($status['badge_variant'], ['success', 'danger', 'warning', 'neutral', 'accent'], $key);
        }
    }
}
