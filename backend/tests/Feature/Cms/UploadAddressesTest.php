<?php

namespace Tests\Feature\Cms;

use App\Domains\Cms\Resources\ContactRequests;
use App\Domains\Cms\Resources\Field;
use App\Domains\Cms\Resources\Resource;
use Tests\TestCase;

/** The web server only lets large requests through at the addresses that it knows (ops/docker/web/nginx.conf). */
final class UploadAddressesTest extends TestCase
{
    public function test_the_web_server_knows_every_screen_with_images_or_long_texts(): void
    {
        $config = (string) file_get_contents(base_path('../ops/docker/web/nginx.conf'));
        preg_match('/location ~ (\S+) \{\s+client_max_body_size 70m;/', $config, $found);
        $known = '#'.($found[1] ?? 'missing').'#';
        $paths = [ContactRequests::IMPORT, '/works/1/photos', '/workImage/update/1', '/page/bouwer/foto', '/page/bouwer/1/concept'];
        foreach (Resource::all() as $resource) {
            if (array_filter($resource->fields(), static fn (Field $field): bool => in_array($field->type, ['image', 'html'], true)) !== []) {
                $paths = [...$paths, ...array_filter([$resource->storePath(), $resource->updatePath(1)])];
            }
        }
        $this->assertContains('/page/content/store', $paths);
        $this->assertContains('/projecten/update/1', $paths);
        foreach ($paths as $path) {
            $this->assertMatchesRegularExpression($known, $path);
        }
        foreach (['/', '/contact/vraag/indienen', '/project/tuin', '/projecten', '/login'] as $path) {
            $this->assertDoesNotMatchRegularExpression($known, $path);
        }
    }
}
