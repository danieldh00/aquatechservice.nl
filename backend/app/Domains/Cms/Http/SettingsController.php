<?php

namespace App\Domains\Cms\Http;

use App\Domains\Cms\Resources\Field;
use App\Domains\Mail\GraphMailer;
use App\Domains\Mail\GraphSetup;
use App\Domains\Mail\Mail;
use App\Domains\Mail\MailFailed;
use App\Domains\Settings\Settings;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Inertia;
use Inertia\Response;

/** The screen Instellingen: the contact form, the connection with Microsoft 365 and the measuring. */
final readonly class SettingsController
{
    public const string PATH = '/instellingen';

    public function __construct(private Settings $settings) {}

    public function edit(GraphMailer $mailer, GraphSetup $setup): Response
    {
        return Inertia::render('SettingsPage', [
            'savePath' => self::PATH,
            'testPath' => self::PATH.'/testmail',
            'canTest' => $mailer->isReady(),
            'connection' => [
                'path' => GraphSetupController::PATH,
                'sender' => $this->settings->get(Settings::SENDER),
                'commands' => $setup->commands(),
                ...$this->secretUntil(),
            ],
            'fields' => array_map(fn (Field $field): array => [
                ...$field->toArray(),
                'value' => in_array($field->name, Settings::SECRETS, true) ? '' : $this->settings->get($field->name),
                'hint' => in_array($field->name, Settings::SECRETS, true) && $this->settings->get($field->name) !== ''
                    ? 'Is ingevuld. Laat leeg om het te houden.' : $field->hint,
                'locked' => false,
            ], $this->fields()),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $rules = [];
        $labels = [];
        foreach ($this->fields() as $field) {
            $rules[$field->name] = ['nullable', ...$field->rules];
            $labels[$field->name] = $field->label;
        }
        $rules[Settings::RECIPIENTS][] = static function (string $name, string $value, Closure $fail): void {
            foreach (Settings::addresses($value) as $address) {
                if (filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
                    $fail("{$address} is geen geldig e-mailadres.");
                }
            }
        };
        array_push($rules[Settings::SENDER], 'email');
        // It becomes a part of an address, so nothing else than an ID or a domain.
        array_push($rules[Settings::TENANT_ID], 'regex:/^[a-z0-9.-]+$/i');
        array_push($rules[Settings::CLIENT_ID], 'uuid');
        array_push($rules[Settings::ANALYTICS_ID], 'regex:/^G-[A-Z0-9]+$/');
        $request->validate($rules, attributes: $labels);

        $values = [];
        foreach ($this->fields() as $field) {
            $value = trim($request->string($field->name)->toString());
            if ($value !== '' || ! in_array($field->name, Settings::SECRETS, true)) {
                $values[$field->name] = $value;
            }
        }
        if (isset($values[Settings::CLIENT_SECRET])) {
            // Typed in by hand: until when it works is only known in Entra ID.
            $values[Settings::CLIENT_SECRET_UNTIL] = '';
            $values[Settings::LIMITED_APP] = '';
        }
        $this->settings->save($values);

        return back()->with('status', 'De instellingen zijn opgeslagen.');
    }

    /** With the saved settings, to one address, with the answer of Microsoft on the screen. */
    public function test(Request $request, GraphMailer $mailer): RedirectResponse
    {
        $request->validate(['to' => ['required', 'string', 'email', 'max:255']], attributes: ['to' => 'Testmail naar']);
        if (! RateLimiter::attempt('testmail', 10, static fn (): bool => true, 600)) {
            return back()->withErrors(['to' => 'Er zijn net al tien testmails verstuurd. Probeer het over tien minuten opnieuw.']);
        }
        $to = $request->string('to')->toString();
        try {
            $mailer->send(new Mail([$to], 'Testmail van aquatechservice.nl', '<p>Deze testmail is verstuurd vanuit het beheer van aquatechservice.nl. De koppeling met Microsoft 365 werkt.</p>'));
        } catch (MailFailed $failed) {
            return back()->withErrors(['to' => $failed->getMessage()]);
        }

        return back()->with('status', "De testmail aan {$to} is door Microsoft 365 aangenomen.");
    }

    /** @return array{until: string|null, endsSoon: bool} */
    private function secretUntil(): array
    {
        $saved = $this->settings->get(Settings::CLIENT_SECRET_UNTIL);
        if ($saved === '') {
            return ['until' => null, 'endsSoon' => false];
        }
        $until = Date::parse($saved);

        return ['until' => $until->format('d-m-Y'), 'endsSoon' => $until->isBefore(now()->addMonth())];
    }

    /** @return list<Field> */
    private function fields(): array
    {
        $contact = 'Contactformulier';
        $graph = 'Microsoft 365 met een eigen app-registratie';
        $measuring = 'Metingen';

        return [
            Field::textarea(Settings::RECIPIENTS, 'Aanvragen mailen naar', section: $contact, hint: 'Een of meer e-mailadressen, elk op een eigen regel.'),
            Field::text(Settings::SUBJECT, 'Onderwerp', section: $contact, hint: 'De naam van de bezoeker komt erachter.'),
            Field::checkbox(Settings::SEND_COPY, 'De bezoeker krijgt een kopie', section: $contact),
            Field::text(Settings::COPY_SUBJECT, 'Onderwerp van de kopie', section: $contact),
            Field::textarea(Settings::COPY_TEXT, 'Tekst boven de kopie', section: $contact),
            Field::text(Settings::SENDER, 'Mailbox van de afzender', section: $graph, hint: 'Een bestaande (gedeelde) mailbox in Microsoft 365.'),
            Field::text(Settings::TENANT_ID, 'Tenant-ID', section: $graph),
            Field::text(Settings::CLIENT_ID, 'Client-ID', section: $graph, hint: 'De app-registratie in Entra ID, met de machtiging Mail.Send.'),
            Field::password(Settings::CLIENT_SECRET, 'Clientgeheim', section: $graph),
            Field::text(Settings::ANALYTICS_ID, 'Google Analytics', section: $measuring, hint: 'Begint met G-. Leeg is uit. Meet alleen op aquatechservice.nl, niet op een testadres.'),
        ];
    }
}
