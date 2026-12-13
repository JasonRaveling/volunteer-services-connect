<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Copy the icons named in config/icons.php from the pinned heroicons npm package into
 * resources/icons/heroicons/, so production serves them without node_modules. Dev-only.
 */
class SyncIcons extends Command
{
    protected $signature = 'icons:sync';

    protected $description = 'Copy the Heroicons used by <x-icon> (config/icons.php) into resources/icons/heroicons';

    public function handle(): int
    {
        $source = base_path('node_modules/heroicons');
        $target = resource_path('icons/heroicons');

        if (! is_dir($source)) {
            $this->error('node_modules/heroicons not found. Run npm install first.');

            return self::FAILURE;
        }

        File::deleteDirectory($target);
        File::ensureDirectoryExists($target);
        File::copy("{$source}/LICENSE", "{$target}/LICENSE");

        $failed = false;
        foreach (array_unique(config('icons.map')) as $file) {
            if (! preg_match('#^(16|20|24)/solid/[a-z0-9-]+$#', $file) || ! is_file("{$source}/{$file}.svg")) {
                $this->error("Missing icon [{$file}] in heroicons.");
                $failed = true;

                continue;
            }
            File::ensureDirectoryExists(dirname("{$target}/{$file}.svg"));
            File::copy("{$source}/{$file}.svg", "{$target}/{$file}.svg");
        }

        $this->info('Icons copied to resources/icons/heroicons.');

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
