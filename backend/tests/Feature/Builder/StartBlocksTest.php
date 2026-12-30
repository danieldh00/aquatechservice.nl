<?php

namespace Tests\Feature\Builder;

use App\Domains\Builder\BuiltPage;
use App\Domains\Builder\StartBlocks;
use App\Domains\Site\DatabasePages;
use App\Domains\Site\LocationAddress;
use App\Domains\Site\Models\Page;
use App\Domains\Site\OldLinks;
use App\Domains\Site\RichHtml;
use App\Domains\Site\SitePage;
use Dom\HTMLDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A page that goes to the page builder and is published without a change must look the same to visitors. */
final class StartBlocksTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_page_keeps_its_texts_images_and_links(): void
    {
        $site = $this->app->make(DatabasePages::class);
        $fixed = array_flip(DatabasePages::FIXED);
        $checked = 0;
        foreach (Page::query()->orderBy('id')->get() as $page) {
            $address = $fixed[$page->name] ?? (str_starts_with($page->name, Page::LOCATION) ? ltrim(LocationAddress::of($page->name), '/') : null);
            if ($address === null || $site->item($address)?->id !== $page->id) {
                continue;
            }
            $classic = $site->find($address);
            $this->assertInstanceOf(SitePage::class, $classic);
            $built = (new OldLinks($site))->replace(BuiltPage::make($classic, StartBlocks::of($page)));
            $this->assertSame('BuiltPage', $built->component);
            $this->assertSame($classic->component, $built->kind);
            $this->assertSame($classic->seo, $built->seo);
            $before = $this->contents($classic->props);
            $after = $this->contents($built->props);
            foreach ($before as $key => $count) {
                // More is fine: the description of an image is a text of its own now.
                $this->assertGreaterThanOrEqual($count, $after[$key] ?? 0, "{$page->name}: ".mb_substr($key, 0, 500));
            }
            $checked++;
        }
        $this->assertGreaterThan(70, $checked);
    }

    /**
     * Every text and image of a page with how often it is there.
     *
     * @param  array<array-key, mixed>  $props
     * @return array<string, int>
     */
    private function contents(array $props): array
    {
        $found = [];
        array_walk_recursive($props, function (mixed $value, int|string $key) use (&$found): void {
            $text = $value instanceof RichHtml ? $this->withoutMarks($value->html) : (is_string($value) ? $value : '');
            // The heading of the old text block is HTML in the props too.
            $text = str_contains($text, '<') ? $this->withoutMarks($text) : html_entity_decode($text, ENT_QUOTES | ENT_HTML5);
            if (trim($text) !== '') {
                $found[$text] = ($found[$text] ?? 0) + 1;
            }
        });

        return $found;
    }

    /** Without the attributes that a browser shows nothing of, and with styles written in one way. */
    private function withoutMarks(string $html): string
    {
        $body = HTMLDocument::createFromString("<!DOCTYPE html><body>{$html}</body>", LIBXML_NOERROR, 'UTF-8')->body;
        $this->assertNotNull($body);
        foreach ($body->querySelectorAll('*') as $element) {
            foreach (['class', 'dir', 'role', 'aria-level', 'lang', 'rel', 'data-mce-style', 'data-mce-href'] as $name) {
                $element->removeAttribute($name);
            }
            $style = $element->getAttribute('style');
            if ($style !== null) {
                $rules = array_map(static fn (string $rule): string => implode(': ', array_map(trim(...), explode(':', $rule, 2))), array_filter(explode(';', $style), static fn (string $rule): bool => trim($rule) !== ''));
                $element->setAttribute('style', implode('; ', $rules));
            }
            $attributes = $element->localName === 'img' ? ['alt' => ''] : [];
            foreach (iterator_to_array($element->attributes) as $attribute) {
                $attributes[$attribute->name] = $attribute->value;
                $element->removeAttribute($attribute->name);
            }
            ksort($attributes);
            foreach ($attributes as $name => $value) {
                $element->setAttribute($name, $value);
            }
        }

        return $body->innerHTML;
    }
}
