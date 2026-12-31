<?php

namespace App\Domains\SearchConsole;

use App\Domains\Settings\Settings;
use App\Domains\Site\LocationAddress;

/**
 * Where the company works: a distance around a place, more or less some places. Searches about a place outside it do not count in the
 * figures of Google (Daniël 2026-12-31). A place that is not in resources/places.php counts, so that nothing goes away by mistake.
 */
final class WorkArea
{
    public const int FURTHEST = 400;

    /** More words than the name of any place has. */
    private const int LONGEST = 5;

    private const float EARTH_KM = 6371.0;

    /** Places that are far more often an ordinary word in a search. They only count when somebody fills them in. */
    private const array WORDS = [
        'america', 'anderen', 'baard', 'balk', 'best', 'blije', 'boer', 'broek', 'dehoeve', 'deklomp', 'depol', 'depunt', 'dewijk', 'dewilgen', 'dewoude', 'dieren',
        'dijken', 'dorst', 'echt', 'een', 'enter', 'est', 'gees', 'grave', 'groet', 'handel', 'heel', 'heide', 'hem', 'herten', 'hoek', 'hoeven', 'klimmen', 'leek',
        'lies', 'linde', 'linden', 'made', 'middelaar', 'molenhoek', 'monster', 'nederland', 'neer', 'noorden', 'oranje', 'overslag', 'reek', 'rijen', 'rijs', 'schijf',
        'sloten', 'sluis', 'spier', 'spui', 'tuk', 'veen', 'velden', 'waarde', 'warns', 'wateren', 'watergang', 'well', 'wetering', 'wier', 'wijngaarden', 'winde',
        'winkel', 'zegge',
    ];

    /** @var array<string, list<array{float, float}>>|null */
    private static ?array $places = null;

    /** @var array<string, bool> By place, whether it is outside */
    private array $outside = [];

    public function __construct(private readonly Settings $settings) {}

    /** For the screen: "tot 60 km van Nunspeet", or null when every place counts. */
    public function label(): ?string
    {
        $km = $this->distance();

        return $km === null ? null : "tot {$km} km van {$this->settings->get(Settings::WORK_FROM)}";
    }

    /** Whether a text is about a place outside the area, and about none inside it. */
    public function isOutside(string $text): bool
    {
        if ($this->distance() === null) {
            return false;
        }
        [$also, $not] = [$this->names(Settings::WORK_ALSO), $this->names(Settings::WORK_NOT)];
        $words = array_values(array_filter(explode('-', LocationAddress::slug(mb_substr($text, 0, 200))), static fn (string $word): bool => $word !== ''));
        $isOutside = false;
        for ($start = 0; $start < count($words); $start += max(1, $length)) {
            // The longest name first: Den Hoorn is not Hoorn.
            for ($length = min(self::LONGEST, count($words) - $start); $length > 0; $length--) {
                $name = implode('', array_slice($words, $start, $length));
                if (in_array($name, $not, true)) {
                    $isOutside = true;
                    break;
                }
                if (in_array($name, $also, true)) {
                    return false;
                }
                if (isset(self::places()[$name]) && ! in_array($name, self::WORDS, true)) {
                    if (! $this->isFar($name)) {
                        return false;
                    }
                    $isOutside = true;
                    break;
                }
            }
        }

        return $isOutside;
    }

    public static function knows(string $place): bool
    {
        return isset(self::places()[self::name($place)]);
    }

    /** @return list<string> One per line, or with a comma or semicolon in between. */
    public static function split(string $text): array
    {
        return array_values(array_filter(array_map(trim(...), preg_split('/[\r\n,;]+/', $text) ?: []), static fn (string $place): bool => $place !== ''));
    }

    private function distance(): ?int
    {
        $km = (int) $this->settings->get(Settings::WORK_KM);

        return $km > 0 ? $km : null;
    }

    /** Of places with the same name the nearest one counts. */
    private function isFar(string $name): bool
    {
        return $this->outside[$name] ??= $this->nearest($name) > (float) $this->distance();
    }

    private function nearest(string $name): float
    {
        $nearest = INF;
        foreach (self::places()[self::name($this->settings->get(Settings::WORK_FROM))] ?? [] as [$lat, $lon]) {
            foreach (self::places()[$name] ?? [] as [$toLat, $toLon]) {
                $part = sin(deg2rad($toLat - $lat) / 2) ** 2 + cos(deg2rad($lat)) * cos(deg2rad($toLat)) * sin(deg2rad($toLon - $lon) / 2) ** 2;
                $nearest = min($nearest, 2 * self::EARTH_KM * asin(sqrt($part)));
            }
        }

        // A middle that is not known makes nothing far.
        return $nearest === INF ? 0.0 : $nearest;
    }

    /** @return list<string> */
    private function names(string $setting): array
    {
        return array_map(self::name(...), self::split($this->settings->get($setting)));
    }

    private static function name(string $place): string
    {
        return str_replace('-', '', LocationAddress::slug($place));
    }

    /** @return array<string, list<array{float, float}>> */
    private static function places(): array
    {
        /** @var array<string, list<array{float, float}>> $places */
        $places = self::$places ?? require resource_path('places.php');

        return self::$places = $places;
    }
}
