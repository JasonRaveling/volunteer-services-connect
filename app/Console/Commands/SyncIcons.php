<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Copy the icons named in config/icons.php from the pinned @fortawesome/fontawesome-free npm
 * package into resources/icons/fontawesome/, so production serves them without node_modules.
 * Dev-only. The "svgs-full" files are used: every icon sits centred in the same square
 * 640×640 box (Font Awesome's fixed-width layout), so icons of different widths line up.
 * Each file keeps Font Awesome's licence comment (CC BY 4.0); <x-icon> strips it when rendering.
 */
class SyncIcons extends Command
{
    protected $signature = 'icons:sync';

    protected $description = 'Copy the Font Awesome Free icons used by <x-icon> (config/icons.php) into resources/icons/fontawesome';

    /** Map values look like "solid/pen-to-square" or "regular/clock". */
    public const FILE_PATTERN = '#^(solid|regular)/[a-z0-9-]+$#';

    public function handle(): int
    {
        $source = base_path('node_modules/@fortawesome/fontawesome-free');
        $target = resource_path('icons/fontawesome');

        if (! is_dir("{$source}/svgs-full")) {
            $this->error('node_modules/@fortawesome/fontawesome-free not found. Run npm install first.');

            return self::FAILURE;
        }

        File::deleteDirectory($target);
        File::ensureDirectoryExists($target);
        File::copy("{$source}/LICENSE.txt", "{$target}/LICENSE.txt");

        $failed = false;
        foreach (array_unique(config('icons.map')) as $file) {
            $from = "{$source}/svgs-full/{$file}.svg";
            if (! preg_match(self::FILE_PATTERN, $file) || ! is_file($from)) {
                $this->error("Missing icon [{$file}] in Font Awesome Free.");
                $failed = true;

                continue;
            }
            File::ensureDirectoryExists(dirname("{$target}/{$file}.svg"));
            File::copy($from, "{$target}/{$file}.svg");
        }

        $this->info('Icons copied to resources/icons/fontawesome.');

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
