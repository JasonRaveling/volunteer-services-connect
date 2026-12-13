<?php

namespace App\View\Components;

use Illuminate\Contracts\View\View;
use Illuminate\View\Component;
use InvalidArgumentException;

/**
 * <x-icon name="delete" />: an inline SVG icon (T-031). The name is semantic and is mapped
 * to a Heroicons file in config/icons.php; the SVG is read from resources/icons/heroicons/
 * (copied by `php artisan icons:sync`). No icon font and no CDN, so it works under the
 * CSP and with any CSS framework. Colour is currentColor (both themes, forced colours).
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

        // Mapped files are "<16|20|24>/solid/<slug>", so a name can never point outside the icon folder.
        $path = is_string($file) && preg_match('#^(16|20|24)/solid/[a-z0-9-]+$#', $file)
            ? resource_path("icons/heroicons/{$file}.svg")
            : null;

        $svg = $path !== null && is_file($path) ? (string) file_get_contents($path) : '';

        if (! preg_match('/<svg([^>]*)>(.*)<\/svg>/s', $svg, $m)) {
            if (! app()->isProduction()) {
                throw new InvalidArgumentException("Unknown icon [{$name}]. Map it in config/icons.php and run icons:sync.");
            }

            return self::$cache[$name] = ['viewBox' => '0 0 20 20', 'inner' => '']; // never break a page over an icon
        }

        $viewBox = preg_match('/viewBox="([0-9. ]+)"/', $m[1], $v) ? $v[1] : '0 0 24 24';

        return self::$cache[$name] = ['viewBox' => $viewBox, 'inner' => trim($m[2])];
    }
}
