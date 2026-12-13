<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Tailwind migration (T-040): the JS keeps its state in aria-*, data-* and the
 * `hidden` attribute, never in a CSS framework's class names, so the markup can use
 * any classes. Bootstrap-specific code is allowed only in the transitional files
 * listed here, which go in phase 5 with Bootstrap itself.
 */
class FrameworkFreeJsTest extends TestCase
{
    /** Files allowed to mention Bootstrap until it's removed. */
    private const TRANSITIONAL = [
        'app.js',              // imports Bootstrap's JS
        'bootstrap-bridge.js', // adapts the remaining Bootstrap modals/buttons
        'bootstrap.js',        // unused leftover from the starter (F-13)
        'theme.js',            // sets data-bs-theme alongside data-theme (T-039)
    ];

    private const BOOTSTRAP_PATTERNS = [
        '/window\.bootstrap/',
        '/\.bs\.[a-z]/',                   // Bootstrap events, e.g. shown.bs.modal
        '/data-bs-/',
        '/[\'"\s.]btn-[a-z]/',
        '/\bd-(none|block|flex|inline)\b/',
        '/visually-hidden/',
        '/\b(show|collapsed|fade)\b[\'"]/', // Bootstrap state classes as strings
    ];

    public function test_ui_modules_and_helpers_use_no_bootstrap_classes_or_apis(): void
    {
        $files = glob(resource_path('js/*.js'));
        $this->assertNotEmpty($files);

        foreach ($files as $file) {
            if (in_array(basename($file), self::TRANSITIONAL, true)) {
                continue;
            }

            $code = $this->withoutComments(file_get_contents($file));

            foreach (self::BOOTSTRAP_PATTERNS as $pattern) {
                $this->assertDoesNotMatchRegularExpression($pattern, $code, basename($file).' uses Bootstrap ('.$pattern.')');
            }
        }
    }

    public function test_the_new_ui_modules_are_loaded(): void
    {
        $app = file_get_contents(resource_path('js/app.js'));

        foreach (['dialog', 'disclosure', 'tabs', 'dismiss'] as $module) {
            $this->assertFileExists(resource_path("js/{$module}.js"));
            $this->assertStringContainsString("import './{$module}';", $app);
        }
    }

    public function test_the_security_key_spinner_is_toggled_with_the_hidden_attribute(): void
    {
        $partial = file_get_contents(resource_path('views/partials/security-key-button.blade.php'));

        $this->assertMatchesRegularExpression('/<span[^>]*data-webauthn-spinner[^>]*\bhidden\b/', $partial);
        $this->assertStringNotContainsString('d-none', $partial);
    }

    private function withoutComments(string $code): string
    {
        $code = preg_replace('#/\*.*?\*/#s', '', $code);

        // Line comments, but not "//" inside strings such as URLs.
        return preg_replace('#(^|[^:\'"])//.*$#m', '$1', $code);
    }
}
