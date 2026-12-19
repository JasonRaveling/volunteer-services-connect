<?php

namespace App\View\Components;

use App\Console\Commands\SyncIcons;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;
use InvalidArgumentException;

/**
 * <x-icon name="delete" />: an inline SVG icon (T-031, T-053). The name is semantic and is
 * mapped to a Font Awesome Free file in config/icons.php; the SVG is read from
 * resources/icons/fontawesome/ (copied by `php artisan icons:sync`). No icon font, no FA
 * CSS/JS and no CDN, so it works under the CSP. Every icon has the same square viewBox,
 * so size-* classes give a consistent, centred box (like FA's fixed width). Colour is currentColor (both themes, forced colours).
 * Decorative by default (aria-hidden); pass label="…" only for a standalone icon that
 * carries meaning on its own.
 */
class Icon extends Component
{
    /** @var array<string, array{viewBox: string, inner: string}> */
    private static array $cache = [];

    public string $viewBox;

    public string $inner;

    public function __construct(public string $name, public ?string $label = null)
    {
        ['viewBox' => $this->viewBox, 'inner' => $this->inner] = self::load($name);
    }

    public function render(): View
    {
        return view('components.icon');
    }

    /** Resolve a semantic name to its SVG viewBox and inner markup, once per request. */
    private static function load(string $name): array
    {
        if (isset(self::$cache[$name])) {
            return self::$cache[$name];
        }

        $file = config("icons.map.{$name}");

        // Mapped files are "<solid|regular>/<slug>", so a name can never point outside the icon folder.
        $path = is_string($file) && preg_match(SyncIcons::FILE_PATTERN, $file)
            ? resource_path("icons/fontawesome/{$file}.svg")
            : null;

        $svg = $path !== null && is_file($path) ? (string) file_get_contents($path) : '';

        if (! preg_match('/<svg([^>]*)>(.*)<\/svg>/s', $svg, $m)) {
            if (! app()->isProduction()) {
                throw new InvalidArgumentException("Unknown icon [{$name}]. Map it in config/icons.php and run icons:sync.");
            }

            return self::$cache[$name] = ['viewBox' => '0 0 640 640', 'inner' => '']; // never break a page over an icon
        }

        $viewBox = preg_match('/viewBox="([0-9. ]+)"/', $m[1], $v) ? $v[1] : '0 0 640 640';
        // The licence comment stays in the vendored file (CC BY 4.0) but isn't sent to every
        // page; THIRD-PARTY-NOTICES.md credits Font Awesome. The path's own fill="currentColor"
        // matches the <svg>'s, so colour still follows the text (themes, forced colours).
        $inner = trim((string) preg_replace('/<!--.*?-->/s', '', $m[2]));

        return self::$cache[$name] = ['viewBox' => $viewBox, 'inner' => $inner];
    }
}
