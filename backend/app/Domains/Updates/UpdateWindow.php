<?php

namespace App\Domains\Updates;

use App\Domains\Settings\Settings;

/**
 * When the site may update by itself, in Dutch time: ALWAYS or two hours such as 02-05. The server reads the saved setting from
 * the database; vps/scripts/0008-nieuwe-site-bijwerken.sh has the same default and format.
 */
final readonly class UpdateWindow
{
    public const string ALWAYS = 'altijd';

    /** Two different hours; the first may be the later one, for a window over midnight. */
    public const string FORMAT = '/^(altijd|(?!(\d\d)-\2$)([01]\d|2[0-3])-([01]\d|2[0-3]))$/D';

    private const string NIGHT = '02-05';

    public function __construct(private Settings $settings) {}

    public function get(): string
    {
        $saved = $this->settings->get(Settings::UPDATE_WINDOW);
        if (preg_match(self::FORMAT, $saved) === 1) {
            return $saved;
        }

        // Only the real site waits for the night.
        return in_array(parse_url(config()->string('app.url'), PHP_URL_HOST), config()->array('site.hosts'), true) ? self::NIGHT : self::ALWAYS;
    }

    public function save(string $window): void
    {
        $this->settings->save([Settings::UPDATE_WINDOW => $window]);
    }
}
