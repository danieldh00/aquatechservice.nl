<?php

namespace App\Domains\Seo;

/**
 * Everything the tips look at, the most important first. Each check follows from a page of Google Search Central
 * (read on 2026-12-29). Not here on purpose, because Google says it does not matter: a number of words, how often a
 * keyword appears, the keywords tag, and the number or the order of headings.
 *
 * Never add a tip to change an address or the name of a page: all addresses stay those of the old site.
 */
enum Check: string
{
    case OtherPage = 'other-page';
    case BrokenLink = 'broken-link';
    case MissingImage = 'missing-image';
    case MissingTitle = 'missing-title';
    case EmptyPage = 'empty-page';
    case SameText = 'same-text';
    case DuplicateTitle = 'duplicate-title';
    case MissingDescription = 'missing-description';
    case DuplicateDescription = 'duplicate-description';
    case MissingHeading = 'missing-heading';
    case NoLinks = 'no-links';
    case MissingAlt = 'missing-alt';
    case VagueLink = 'vague-link';
    case InlineImage = 'inline-image';
    case FixedTitle = 'fixed-title';
    case RedirectedLink = 'redirected-link';
    case LargeImage = 'large-image';
    case LongTitle = 'long-title';
    case LongDescription = 'long-description';
    case ShortDescription = 'short-description';

    private const string DOCS = 'https://developers.google.com/search/docs/';

    public function level(): Level
    {
        return match ($this) {
            self::OtherPage, self::BrokenLink, self::MissingImage, self::MissingTitle, self::EmptyPage => Level::Error,
            self::LargeImage, self::LongTitle, self::LongDescription, self::ShortDescription => Level::RuleOfThumb,
            default => Level::Advice,
        };
    }

    public function title(): string
    {
        return match ($this) {
            self::OtherPage => 'Het adres toont een andere pagina',
            self::BrokenLink => 'Link werkt niet',
            self::MissingImage => 'Foto bestaat niet',
            self::MissingTitle => 'Geen meta titel',
            self::EmptyPage => 'Geen tekst op de pagina',
            self::SameText => 'Tekst staat ook op andere pagina\'s',
            self::DuplicateTitle => 'Dezelfde titel als een andere pagina',
            self::MissingDescription => 'Geen meta omschrijving',
            self::DuplicateDescription => 'Omschrijving is niet uniek',
            self::MissingHeading => 'Geen titel boven de pagina',
            self::NoLinks => 'Geen link naar deze pagina',
            self::MissingAlt => 'Foto zonder alt-tekst',
            self::VagueLink => 'Linktekst zegt niets',
            self::InlineImage => 'Foto zit in de tekst zelf',
            self::FixedTitle => 'Titel is op een paar woorden na vast',
            self::RedirectedLink => 'Link gaat via een omweg',
            self::LargeImage => 'Zware foto',
            self::LongTitle => 'Lange titel',
            self::LongDescription => 'Lange omschrijving',
            self::ShortDescription => 'Korte omschrijving',
        };
    }

    /** Why it matters and what to do. */
    public function advice(): string
    {
        return match ($this) {
            self::OtherPage => 'De site zoekt bij /hvtberegening/ op een deel van de paginanaam en toont de eerste die past, net als de oude site. Bezoekers en Google zien de tekst van deze pagina daardoor niet; aanpassen heeft hier geen effect. Dit is alleen in de software op te lossen, niet met een andere naam.',
            self::BrokenLink => 'Bezoekers en Google komen niet op de bedoelde pagina uit. Kies in de tekst een adres dat bestaat.',
            self::MissingImage => 'Bezoekers zien hier geen foto. Kies de foto opnieuw.',
            self::MissingTitle => 'Google gebruikt deze titel voor de kop van het zoekresultaat. Zonder eigen titel krijgt de pagina de algemene titel van de site. Vul een korte titel in die zegt waar deze pagina over gaat.',
            self::EmptyPage => 'Zonder tekst weet Google niet waar de pagina over gaat. Een minimum aantal woorden bestaat niet, maar iets moet er staan.',
            self::SameText => 'Google noemt pagina\'s per stad die bezoekers naar één plek leiden, en pagina\'s die sterk op elkaar lijken, als voorbeelden van "doorway abuse". Zulke pagina\'s kunnen lager of niet in Google staan; of dat hier zo is, beslist Google. Schrijf per pagina iets wat alleen daar klopt, zoals een project in die plaats, de bodem, de diepte van het grondwater of een ervaring van een klant. Begin met de plaatsen waar het meeste werk vandaan komt.',
            self::DuplicateTitle => 'In Google zijn deze pagina\'s niet uit elkaar te houden. Geef elke pagina een titel die alleen daar past.',
            self::MissingDescription => 'Google kiest dan zelf een stuk tekst van de pagina. Dat mag, maar met een eigen omschrijving van één of twee zinnen heb je er meer invloed op.',
            self::DuplicateDescription => 'Google raadt een eigen omschrijving per pagina aan: dezelfde of bijna dezelfde helpt niemand kiezen. Begin met de belangrijkste pagina\'s.',
            self::MissingHeading => 'Google gebruikt de grote titel op de pagina ook om de titel in de zoekresultaten te maken.',
            self::NoLinks => 'Google vindt pagina\'s via links en raadt voor elke pagina die ertoe doet minstens één link aan. Kies bij SEO-tips "Op de sitemap", dan komt de link er vanzelf; het adres blijft gelijk. Hoeft niemand de pagina te vinden, of is hij dubbel, kies dan "Negeren".',
            self::MissingAlt => 'Google gebruikt de alt-tekst om te begrijpen wat er op een foto staat, en een schermlezer leest hem voor. Klik in de tekst op de foto, kies Afbeelding en beschrijf kort wat je ziet. Is de foto alleen versiering, dan mag het leeg blijven.',
            self::VagueLink => 'Aan de linktekst zien bezoekers en Google waar de link over gaat. Gebruik woorden die de andere pagina beschrijven, zoals "bronpomp laten aanleggen" in plaats van "klik hier".',
            self::InlineImage => 'De foto is in de tekst geplakt en gaat daardoor bij elk bezoek mee in de pagina zelf, vóór de rest te zien is. Haal hem uit de tekst, of maak hem eerst veel kleiner.',
            self::FixedTitle => 'Google raadt lange titels af waarin alleen één gegeven verschilt, zoals de plaats. Zet vooraan wat deze pagina anders maakt en laat vaste woorden weg.',
            self::RedirectedLink => 'De link werkt, maar stuurt de bezoeker eerst door. Verwijs liever meteen naar het goede adres.',
            self::LargeImage => 'Foto\'s zijn vaak het zwaarste deel van een pagina en maken hem traag op een telefoon. Google noemt geen grens; vanaf '.Rules::LARGE_IMAGE_KB.' kB loont verkleinen meestal. Sla de foto kleiner op, liefst als WebP, en kies hem opnieuw.',
            self::LongTitle => 'Google kent geen maximum, maar breekt af wat niet op het scherm past. Boven ongeveer '.Rules::LONG_TITLE.' tekens is die kans groot. Zet het belangrijkste vooraan.',
            self::LongDescription => 'Google kent geen maximum, maar breekt af wat niet past. Boven ongeveer '.Rules::LONG_DESCRIPTION.' tekens is die kans groot. Zet het belangrijkste vooraan.',
            self::ShortDescription => 'Google noemt een te korte omschrijving een slecht voorbeeld, zonder een getal te geven. Onder '.Rules::SHORT_DESCRIPTION.' tekens is er meestal nog ruimte voor wat je doet, waar en voor wie.',
        };
    }

    /** The page of Google the tip comes from; null when it is a matter of working or not. */
    public function source(): ?string
    {
        $page = match ($this) {
            self::OtherPage, self::MissingImage => null,
            self::BrokenLink, self::RedirectedLink => 'crawling-indexing/links-crawlable',
            self::MissingTitle, self::DuplicateTitle, self::FixedTitle, self::LongTitle, self::MissingHeading => 'appearance/title-link',
            self::EmptyPage => 'fundamentals/seo-starter-guide',
            self::SameText => 'essentials/spam-policies#doorways',
            self::MissingDescription, self::DuplicateDescription, self::LongDescription, self::ShortDescription => 'appearance/snippet',
            self::NoLinks => 'crawling-indexing/links-crawlable#internal-links',
            self::VagueLink => 'crawling-indexing/links-crawlable#write-good-anchor-text',
            self::MissingAlt => 'appearance/google-images#descriptive-alt-text',
            self::InlineImage, self::LargeImage => 'appearance/google-images',
        };

        return $page === null ? null : self::DOCS.$page;
    }
}
