<?php

namespace App\Domains\Site;

use Dom\HTMLDocument;
use JsonSerializable;
use RuntimeException;

/**
 * Editor HTML in the form a browser makes of it.
 *
 * The old templates print most of it inside a <p>, while the text has its own <p> and <h2> elements. A <p> cannot hold
 * those, so a browser closes the outer <p> early: <p><p>a</p></p> becomes <p></p><p>a</p><p></p>. The old layout is
 * built on that result. Vue must get exactly that form, otherwise the server HTML and the hydrated page differ.
 */
final readonly class RichHtml implements JsonSerializable
{
    private function __construct(
        public string $html,
        /** Number of top-level nodes in $html; Vue needs it to take over the server HTML. */
        public int $nodes,
    ) {}

    /**
     * @param  string  $raw  Editor HTML, as stored.
     */
    public static function inParagraph(string $raw): self
    {
        return self::block("<p>{$raw}</p>");
    }

    /** Editor HTML that the template prints without an element of its own around it. */
    public static function block(string $raw): self
    {
        $body = HTMLDocument::createFromString(
            "<!DOCTYPE html><body>{$raw}</body>",
            LIBXML_NOERROR,
            'UTF-8',
        )->body ?? throw new RuntimeException('HTML without a body.');

        return new self($body->innerHTML, $body->childNodes->length);
    }

    /** The same elements with other values in their attributes. */
    public function with(string $html): self
    {
        return new self($html, $this->nodes);
    }

    /**
     * @return array{html: string, nodes: int}
     */
    public function jsonSerialize(): array
    {
        return ['html' => $this->html, 'nodes' => $this->nodes];
    }
}
