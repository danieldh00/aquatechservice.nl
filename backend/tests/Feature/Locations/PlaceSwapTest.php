<?php

namespace Tests\Feature\Locations;

use App\Domains\Locations\PlaceSwap;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class PlaceSwapTest extends TestCase
{
    /** @return list<array{string, string, string, string}> */
    public static function texts(): array
    {
        return [
            // Everywhere, but not as a part of another word or in another meaning.
            ['Nunspeet', 'Putten', '<p>Beregening Nunspeet, NUNSPEET!</p>', '<p>Beregening Putten, PUTTEN!</p>'],
            ['Epe', 'Putten', '<p>Epe, diepe bron, Epema</p>', '<p>Putten, diepe bron, Epema</p>'],
            ['Huizen', 'Putten', '<p>In Huizen staan huizen</p>', '<p>In Putten staan huizen</p>'],
            // The company itself.
            ['Nunspeet', 'Putten', 'Aqua Tech Service uit Nunspeet, in Nunspeet', 'Aqua Tech Service uit Nunspeet, in Putten'],
            ['Nunspeet', 'Putten', '<p>Vanuit <b>Nunspeet</b> naar <b>Nunspeet</b></p>', '<p>Vanuit <b>Nunspeet</b> naar <b>Putten</b></p>'],
            ['Nunspeet', 'Putten', '<p>Oenenburgweg 218,<br>8072 GP Nunspeet</p>', '<p>Oenenburgweg 218,<br>8072 GP Nunspeet</p>'],
            ['Nunspeet', 'Putten', '<p>8072&nbsp;GP&nbsp;</p><p>Nunspeet</p>', '<p>8072&nbsp;GP&nbsp;</p><p>Nunspeet</p>'],
            ['Elburg', 'Putten', 'Wij zijn uit Elburg, vanuit Nunspeet', 'Wij zijn uit Putten, vanuit Nunspeet'],
            // Links and files stay, descriptions do not.
            [
                'Nunspeet', "'t Harde",
                '<a href="/hvtberegening/Nunspeet" title="Bron Nunspeet"><img src="/storage/images/Nunspeet.jpg" alt="Tuin in Nunspeet"></a><!-- Nunspeet -->',
                '<a href="/hvtberegening/Nunspeet" title="Bron \'t Harde"><img src="/storage/images/Nunspeet.jpg" alt="Tuin in \'t Harde"></a><!-- Nunspeet -->',
            ],
            // Other ways to write the same name.
            ["'t Harde", 'Putten', '<p>\'t Harde, ’t Harde, &rsquo;t&nbsp;Harde, &#39;t Harde</p>', '<p>Putten, Putten, Putten, Putten</p>'],
            ['Één', 'Putten', '<p>Één of &Eacute;&eacute;n</p>', '<p>Putten of Putten</p>'],
            // The new name has the old one in it.
            ['Nunspeet', 'Nunspeet-Oost', '<p>Nunspeet Nunspeet</p>', '<p>Nunspeet-Oost Nunspeet-Oost</p>'],
            // HTML that is not right, and signs that mean something in an expression.
            ['Nunspeet', 'Putten', '<p>1 < 2 Nunspeet $1 \\1 <a title="x>Nunspeet', '<p>1 < 2 Putten $1 \\1 <a title="x>Nunspeet'],
        ];
    }

    #[DataProvider('texts')]
    public function test_the_name_in_a_text(string $old, string $new, string $text, string $expected): void
    {
        $this->assertSame($expected, (new PlaceSwap($old, $new))->html($text));
        // The preview says exactly what will be made.
        $marked = (new PlaceSwap($old, $new, marks: true))->html($text);
        $this->assertSame($expected, preg_replace('/[\x{E000}-\x{E003}]/u', '', $marked));
    }

    public function test_keywords_have_the_name_without_a_capital_too(): void
    {
        $swap = new PlaceSwap('Nunspeet', 'Putten');
        $this->assertSame('beregening putten, Putten', $swap->text('beregening nunspeet, Nunspeet', true));
        $this->assertSame('beregening nunspeet, Putten', $swap->text('beregening nunspeet, Nunspeet'));
    }

    public function test_the_address(): void
    {
        foreach ([
            ['hvtberegening_nunspeet', 'Nunspeet', "'t Harde", "hvtberegening_'t-harde"],
            ['hvtberegening_waterbron-laten-maken-nunspeet', 'Nunspeet', 'Bergen op Zoom', 'hvtberegening_waterbron-laten-maken-bergen-op-zoom'],
            ["hvtberegening_waterbron-laten-maken-'tharde", "'t Harde", 'Súdwest-Fryslân', 'hvtberegening_waterbron-laten-maken-sudwest-fryslan'],
            ["hvtberegening_'t harde", "'t Harde", 'Hengelo (Gld.)', 'hvtberegening_hengelo-gld'],
            ['hvtberegening_debilt', 'De Bilt', 'Putten', 'hvtberegening_putten'],
            ['hvtberegening_waterbron-laten-maken-Heerde', 'Heerde', 'Putten', 'hvtberegening_waterbron-laten-maken-putten'],
            ['hvtberegening_diepe-bron', 'Epe', 'Putten', null],
            ['about', 'about', 'Putten', null],
        ] as [$name, $old, $new, $expected]) {
            $this->assertSame($expected, (new PlaceSwap($old, $new))->name($name), $name);
        }
    }

    public function test_the_preview_marks_what_changed_and_what_stays(): void
    {
        $marked = (new PlaceSwap('Nunspeet', 'Putten', marks: true))->html('<p>Uit Nunspeet &amp; in Nunspeet.</p><p>Nunspeetse<img src="a.jpg" alt="Bij Nunspeet"></p>');
        $this->assertSame([
            ['text' => 'Uit ', 'kind' => ''], ['text' => 'Nunspeet', 'kind' => 'kept'], ['text' => ' & in ', 'kind' => ''],
            ['text' => 'Putten', 'kind' => 'new'], ['text' => ".\n", 'kind' => ''], ['text' => 'Nunspeetse', 'kind' => 'kept'],
            ['text' => ' [Bij ', 'kind' => ''], ['text' => 'Putten', 'kind' => 'new'], ['text' => ']', 'kind' => ''],
        ], PlaceSwap::segments($marked));
    }

    /** All texts of the site stay the same, to the byte, when the name is not in them. */
    public function test_nothing_else_changes(): void
    {
        $swap = new PlaceSwap('Verweggistan', 'Putten');
        /** @var array{pages: list<array<string, string|int|null>>} $content */
        $content = File::json(database_path('content/site.json'));
        foreach ($content['pages'] as $page) {
            foreach ($page as $text) {
                $this->assertSame((string) $text, $swap->html((string) $text));
            }
        }
    }

    public function test_a_large_or_strange_text_takes_no_time(): void
    {
        $swap = new PlaceSwap("'t Harde", 'Putten');
        $start = microtime(true);
        foreach (['<img src="data:'.str_repeat('A', 1_900_000).'">', str_repeat("<a '", 400_000), str_repeat('< " ', 400_000), str_repeat("&nbsp;'t ", 200_000), str_repeat('<!--', 400_000), str_repeat('<br', 400_000), str_repeat('<b>', 400_000)] as $text) {
            $this->assertSame($text, $swap->html($text));
            PlaceSwap::segments($text);
        }
        $this->assertLessThan(10, microtime(true) - $start);
    }
}
