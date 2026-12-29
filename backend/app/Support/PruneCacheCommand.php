<?php

namespace App\Support;

use FilesystemIterator;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Runs every fifteen minutes in the app container (ops/docker/app/entrypoint.sh). Laravel only removes an expired file when
 * somebody asks for that same key again, and the limits have a key per visitor: without this the disk fills up.
 */
#[Signature('cache:opruimen')]
#[Description('Removes the expired files of the file cache')]
final class PruneCacheCommand extends Command
{
    /** An empty folder goes when nothing changed in it for this long, so not one in which a file is just being made. */
    private const int FOLDER_AGE = 3600;

    public function handle(): int
    {
        $removed = 0;
        foreach (['file', 'pages'] as $store) {
            $path = config("cache.stores.{$store}.path");
            if (is_string($path) && is_dir($path)) {
                $removed += $this->prune($path);
            }
        }
        $this->info("{$removed} verlopen bestanden verwijderd.");

        return self::SUCCESS;
    }

    private function prune(string $path): int
    {
        $removed = 0;
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
            // Another request can remove a folder in the meantime.
            RecursiveIteratorIterator::CATCH_GET_CHILD,
        );
        foreach ($files as $file) {
            if (! $file instanceof SplFileInfo) {
                continue;
            }
            $name = $file->getPathname();
            if ($file->isDir()) {
                // Fails for a folder that is not empty, and that is fine.
                if ((int) @filemtime($name) < time() - self::FOLDER_AGE) {
                    @rmdir($name);
                }
            } elseif ($this->isExpired($name) && @unlink($name)) {
                $removed++;
            }
        }

        return $removed;
    }

    /** A file of the cache starts with the time until which it counts, in ten digits. */
    private function isExpired(string $name): bool
    {
        $until = @file_get_contents($name, length: 10);

        return is_string($until) && preg_match('/^\d{10}$/D', $until) === 1 && (int) $until <= time();
    }
}
