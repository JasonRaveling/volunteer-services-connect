<?php

namespace Tests\Feature;

use App\Models\Department;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** T-067: favicons from logo C's mark, linked from both layouts. */
class FaviconTest extends TestCase
{
    use RefreshDatabase;

    private const LINKS = [
        '<link rel="icon" href="/favicon.ico" sizes="32x32">',
        '<link rel="icon" href="/favicon.svg" type="image/svg+xml">',
        '<link rel="apple-touch-icon" href="/apple-touch-icon.png">',
    ];

    public function test_both_layouts_link_the_favicons(): void
    {
        $app = $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertOk()->getContent();
        auth()->logout();
        $department = Department::factory()->create(['share_token' => 'tok']);
        $public = $this->get(route('share.show', $department->share_token))->assertOk()->getContent();

        foreach (self::LINKS as $link) {
            $this->assertStringContainsString($link, $app);
            $this->assertStringContainsString($link, $public);
        }
    }

    public function test_the_favicon_files_are_ours_and_well_formed(): void
    {
        $svg = file_get_contents(public_path('favicon.svg'));
        $this->assertSame(file_get_contents(resource_path('icons/brand/favicon.svg')), $svg, 'Rebuild with node scripts/build-favicons.mjs');
        $this->assertStringStartsWith('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32">', $svg);
        $this->assertStringContainsString('prefers-color-scheme:dark', $svg);

        // ICO: reserved 0, type 1, three images of 16, 32 and 48px. (Laravel's default had one.)
        $ico = file_get_contents(public_path('favicon.ico'));
        $header = unpack('vreserved/vtype/vcount', $ico);
        $this->assertSame(['reserved' => 0, 'type' => 1, 'count' => 3], $header);
        $sizes = [];
        for ($i = 0; $i < 3; $i++) {
            $sizes[] = ord($ico[6 + 16 * $i]);
        }
        $this->assertSame([16, 32, 48], $sizes);

        // Each frame has a white rounded square behind the mark (T-067 review), so it shows
        // on dark tabs: opaque white near the top edge, transparent in the corner.
        if (function_exists('imagecreatefromstring')) {
            for ($i = 0; $i < 3; $i++) {
                $entry = unpack('Vlength/Voffset', substr($ico, 6 + 16 * $i + 8, 8));
                $frame = imagecreatefromstring(substr($ico, $entry['offset'], $entry['length']));
                $size = $sizes[$i];
                $edge = imagecolorsforindex($frame, imagecolorat($frame, intdiv($size, 2), 1));
                $corner = imagecolorsforindex($frame, imagecolorat($frame, 0, 0));
                $this->assertSame(['red' => 255, 'green' => 255, 'blue' => 255, 'alpha' => 0], $edge, "{$size}px edge");
                $this->assertGreaterThan(100, $corner['alpha'], "{$size}px corner is (nearly) transparent");
            }
        }

        // Apple touch icon: 180×180 PNG with no alpha channel (solid background).
        [$width, $height, $type] = getimagesize(public_path('apple-touch-icon.png'));
        $this->assertSame([180, 180, IMAGETYPE_PNG], [$width, $height, $type]);
        $png = file_get_contents(public_path('apple-touch-icon.png'));
        $this->assertSame(2, ord($png[25]), 'PNG colour type 2 (RGB, no alpha)');
    }
}
