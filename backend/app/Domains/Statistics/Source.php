<?php

namespace App\Domains\Statistics;

/** Where a visit came from. A fixed list, because the browser of anyone can send any name. */
enum Source: string
{
    case Direct = 'direct';
    case Ai = 'ai';
    case Google = 'google';
    case Search = 'search';
    case Social = 'social';
    case Other = 'other';

    /** @param  string  $host  Of the site with the link, or '' when the browser does not tell or there is none. */
    public static function fromHost(string $host): self
    {
        $host = strtolower($host);

        return match (true) {
            $host === '' => self::Direct,
            // Before Google, because of Gemini.
            preg_match('/(^|\.)(chatgpt\.com|openai\.com|perplexity\.ai|claude\.ai|gemini\.google\.com|copilot\.microsoft\.com)$/', $host) === 1 => self::Ai,
            // Its app on Android calls itself com.google.android.googlequicksearchbox.
            preg_match('/(^|\.)google\./', $host) === 1 => self::Google,
            preg_match('/(^|\.)(bing\.com|duckduckgo\.com|ecosia\.org|startpage\.com|qwant\.com|search\.brave\.com|search\.yahoo\.com)$/', $host) === 1 => self::Search,
            preg_match('/(^|\.)(facebook\.com|instagram\.com|linkedin\.com|lnkd\.in|pinterest\.[a-z]+|youtube\.com|tiktok\.com|whatsapp\.com|x\.com|t\.co)$/', $host) === 1 => self::Social,
            default => self::Other,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Direct => 'Rechtstreeks of onbekend',
            self::Ai => 'AI-assistent',
            self::Google => 'Google',
            self::Search => 'Andere zoekmachine',
            self::Social => 'Sociale media',
            self::Other => 'Andere website',
        };
    }
}
