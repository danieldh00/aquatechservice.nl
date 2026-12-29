<?php

namespace Tests\Feature\Support;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

final class PruneCacheTest extends TestCase
{
    public function test_only_expired_files_go(): void
    {
        $path = sys_get_temp_dir().'/prune-'.bin2hex(random_bytes(4));
        config(['cache.stores.file.path' => $path, 'cache.stores.file.lock_path' => $path, 'cache.stores.pages.path' => "{$path}-pages"]);
        $cache = Cache::store('file');
        $cache->put('short', 1, 60);
        $cache->put('long', 2, 7200);
        $cache->forever('always', 3);
        File::put("{$path}/notes.txt", 'Not a file of the cache.');
        $this->assertCount(4, File::allFiles($path));

        Artisan::call('cache:opruimen');
        $this->assertCount(4, File::allFiles($path));

        // As if the first one expired a while ago.
        $short = collect(File::allFiles($path))->first(static fn (\SplFileInfo $file): bool => str_ends_with((string) file_get_contents($file->getPathname()), 'i:1;'));
        $this->assertNotNull($short);
        file_put_contents($short->getPathname(), (time() - 5).'i:1;');
        Artisan::call('cache:opruimen');
        $this->assertCount(3, File::allFiles($path));
        $this->assertSame([2, 3], [$cache->get('long'), $cache->get('always')]);

        // The empty folder goes later, when nobody can be busy in it.
        $this->assertDirectoryExists($short->getPath());
        touch($short->getPath(), time() - 7200);
        Artisan::call('cache:opruimen');
        $this->assertDirectoryDoesNotExist($short->getPath());

        File::deleteDirectory($path);
    }
}
