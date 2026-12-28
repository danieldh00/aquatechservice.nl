<?php

namespace Tests\Feature\Site;

use App\Domains\Site\RichHtml;
use Tests\TestCase;

class RichHtmlTest extends TestCase
{
    public function test_text_without_blocks_stays_in_the_paragraph(): void
    {
        $rich = RichHtml::inParagraph('Bel <strong>ons</strong>');

        $this->assertSame(['html' => '<p>Bel <strong>ons</strong></p>', 'nodes' => 1], $rich->jsonSerialize());
    }

    public function test_a_block_closes_the_paragraph_as_in_a_browser(): void
    {
        $rich = RichHtml::inParagraph("<h2>Kop</h2>\n<p>Tekst</p>");

        $this->assertSame("<p></p><h2>Kop</h2>\n<p>Tekst</p><p></p>", $rich->html);
        $this->assertSame(5, $rich->nodes);
    }

    public function test_empty_text_without_a_paragraph_has_no_nodes(): void
    {
        $this->assertSame(['html' => '', 'nodes' => 0], RichHtml::block('')->jsonSerialize());
    }

    public function test_accents_survive(): void
    {
        $this->assertSame('<p>één geïnstalleerde</p>', RichHtml::block('<p>&eacute;&eacute;n geïnstalleerde</p>')->html);
    }
}
