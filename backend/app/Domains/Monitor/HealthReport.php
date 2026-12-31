<?php

namespace App\Domains\Monitor;

use App\Domains\Updates\Updates;
use App\Support\Health;

/** What works and what does not for the status monitor of the owner, in the same form as the Aquatech Hub gives it. */
final readonly class HealthReport
{
    public const int CONTRACT = 1;

    /** What a problem means. All but these are `degraded`: the site itself still works. */
    private const array DOWN = ['database'];

    private const array DETAILS = [
        'database' => 'De database geeft geen antwoord. Bezoekers zien alleen nog bewaarde pagina\'s.',
        'pagina-opbouw' => 'De server bouwt geen pagina\'s op. De browser doet dat nu.',
        'mail' => 'Een aanvraag wacht langer dan een uur op de mail. Zie het dashboard van het beheer.',
        'hub' => 'Een aanvraag wacht langer dan een uur op de Hub. Zie Instellingen, AquaTech Hub in het beheer.',
        'achtergrondtaken' => 'De achtergrondtaken lopen niet meer.',
        'back-up' => 'De back-up van de afgelopen nacht is mislukt of niet gemaakt.',
        'back-up-kopie' => 'De kopie van de back-ups buiten de server is de afgelopen nacht niet aangekomen.',
        'schijf' => 'De schijf van de server is bijna vol.',
    ];

    public function __construct(private Updates $updates) {}

    /**
     * @param  list<string>  $problems
     * @return array{contract: int, status: string, version: string, checks: list<array{name: string, status: string, detail?: string}>}
     */
    public function of(array $problems): array
    {
        $checks = [];
        // Without a database nobody knows whether mails or requests are waiting.
        foreach (in_array('database', $problems, true) ? array_diff(Health::NAMES, ['mail', 'hub']) : Health::NAMES as $name) {
            $checks[] = in_array($name, $problems, true)
                ? ['name' => $name, 'status' => in_array($name, self::DOWN, true) ? 'down' : 'degraded', 'detail' => self::DETAILS[$name]]
                : ['name' => $name, 'status' => 'ok'];
        }
        $states = array_column($checks, 'status');

        return [
            'contract' => self::CONTRACT,
            'status' => in_array('down', $states, true) ? 'down' : (in_array('degraded', $states, true) ? 'degraded' : 'ok'),
            'version' => $this->updates->number() ?? config()->string('app.release'),
            'checks' => $checks,
        ];
    }
}
