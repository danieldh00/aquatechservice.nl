<?php

namespace App\Domains\Cms\Http;

use App\Domains\Cms\Resources\Field;
use App\Domains\Contact\Turnstile;
use App\Domains\Mail\GraphMailer;
use App\Domains\Mail\GraphSetup;
use App\Domains\Mail\Mail;
use App\Domains\Mail\MailFailed;
use App\Domains\Seo\AiFailed;
use App\Domains\Seo\AiModels;
use App\Domains\Seo\ClaudeApi;
use App\Domains\Settings\Settings;
use App\Domains\Statistics\OwnAddresses;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Inertia;
use Inertia\Response;

/** The screens under Instellingen: the contact form, the measuring and the connection with Microsoft 365. */
final readonly class SettingsController
{
    public const string PATH = '/instellingen';

    public const string MEASURING = self::PATH.'/metingen';

    public const string AI = self::PATH.'/ai';

    public function __construct(private Settings $settings) {}

    public function contact(GraphMailer $mailer): Response
    {
        return $this->screen('Contactformulier', 'Wie een aanvraag krijgt en wat de bezoeker terugkrijgt.', self::PATH, $this->contactFields(), $mailer->isReady() ? null : GraphSetupController::PATH);
    }

    public function saveContact(Request $request, Turnstile $turnstile): RedirectResponse
    {
        $hasSecret = $request->filled(Settings::TURNSTILE_SECRET) || $this->settings->get(Settings::TURNSTILE_SECRET) !== '';

        return $this->save($request, $this->contactFields(), [Settings::RECIPIENTS => [
            static function (string $name, string $value, Closure $fail): void {
                foreach (Settings::addresses($value) as $address) {
                    if (filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
                        $fail("{$address} is geen geldig e-mailadres.");
                    }
                }
            },
        ], Settings::TURNSTILE_KEY => [
            'bail',
            'regex:/^[\w-]{10,100}$/',
            // This key is on every page, so the secret one must never end up here.
            fn (string $name, string $value, Closure $fail) => match (true) {
                ! $hasSecret => $fail('Vul ook de geheime sleutel in.'),
                $value !== $this->settings->get(Settings::TURNSTILE_KEY) && $turnstile->isSecret($value) === true => $fail('Dit is de geheime sleutel. Vul hier de sitesleutel in.'),
                default => null,
            },
        ], Settings::TURNSTILE_SECRET => [
            'max:200',
            static fn (string $name, string $value, Closure $fail) => $turnstile->isSecret($value) === false ? $fail('Cloudflare kent deze geheime sleutel niet.') : null,
        ]]);
    }

    public function measuring(Request $request): Response
    {
        return $this->screen('Statistieken', 'Meet het bezoek. Werkt alleen op aquatechservice.nl, niet op een testadres en nooit in het beheer.', self::MEASURING, $this->measuringFields($request));
    }

    public function saveMeasuring(Request $request): RedirectResponse
    {
        return $this->save($request, $this->measuringFields($request), [
            Settings::ANALYTICS_ID => ['regex:/^G-[A-Z0-9]+$/'],
            Settings::CLARITY_ID => ['regex:/^[a-z0-9]{6,20}$/'],
            Settings::OWN_ADDRESSES => [
                static function (string $name, string $value, Closure $fail): void {
                    foreach (Settings::addresses($value) as $line) {
                        $problem = OwnAddresses::problem($line);
                        if ($problem !== null) {
                            $fail($problem);
                        }
                    }
                },
            ],
        ]);
    }

    public function ai(): Response
    {
        return Inertia::render('AiPage', [
            'path' => self::AI,
            'hasKey' => $this->settings->get(Settings::AI_KEY) !== '',
            'fields' => $this->values($this->aiFields()),
        ]);
    }

    public function saveAi(Request $request): RedirectResponse
    {
        return $this->save($request, $this->aiFields(), [Settings::AI_KEY => ['regex:/^\s*sk-ant-[\w-]+\s*$/']]);
    }

    public function removeAiKey(): RedirectResponse
    {
        $this->settings->save([Settings::AI_KEY => '']);

        return back()->with('status', 'De sleutel is verwijderd. Er zijn geen AI-voorstellen meer.');
    }

    public function testAi(ClaudeApi $claude): RedirectResponse
    {
        try {
            $claude->test();
        } catch (AiFailed $failed) {
            return back()->withErrors(['test' => $failed->getMessage()]);
        }

        return back()->with('status', 'De sleutel werkt met het gekozen model.');
    }

    public function microsoft(GraphMailer $mailer, GraphSetup $setup): Response
    {
        return Inertia::render('MicrosoftPage', [
            'testPath' => self::PATH.'/testmail',
            'canTest' => $mailer->isReady(),
            'connection' => [
                'path' => GraphSetupController::PATH,
                'sender' => $this->settings->get(Settings::SENDER),
                'commands' => $setup->commands(),
                ...$this->secretUntil(),
            ],
        ]);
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

    /** @param  list<Field>  $fields */
    private function screen(string $title, string $subtitle, string $path, array $fields, ?string $connectPath = null): Response
    {
        return Inertia::render('SettingsPage', [
            'title' => $title,
            'subtitle' => $subtitle,
            'savePath' => $path,
            'connectPath' => $connectPath,
            'fields' => $this->values($fields),
        ]);
    }

    /**
     * @param  list<Field>  $fields
     * @return list<array<string, mixed>>
     */
    private function values(array $fields): array
    {
        return array_map(fn (Field $field): array => [
            ...$field->toArray(),
            // A secret never goes back to the browser.
            'value' => $field->type === 'password' ? '' : $this->settings->get($field->name),
            'locked' => false,
        ], $fields);
    }

    /**
     * Saves only the fields of one screen; the others stay as they are.
     *
     * @param  list<Field>  $fields
     * @param  array<string, list<mixed>>  $extraRules
     */
    private function save(Request $request, array $fields, array $extraRules): RedirectResponse
    {
        $rules = [];
        $labels = [];
        foreach ($fields as $field) {
            $rules[$field->name] = ['nullable', ...$field->rules, ...($extraRules[$field->name] ?? [])];
            $labels[$field->name] = $field->label;
        }
        $request->validate($rules, attributes: $labels);

        $values = [];
        foreach ($fields as $field) {
            $value = trim($request->string($field->name)->toString());
            // An empty secret means that the saved one stays.
            if ($field->type !== 'password' || $value !== '') {
                $values[$field->name] = $value;
            }
        }
        $this->settings->save($values);

        return back()->with('status', 'De instellingen zijn opgeslagen.');
    }

    /** @return list<Field> */
    private function contactFields(): array
    {
        $request = 'Aanvraag';
        $confirmation = 'Bevestiging voor de bezoeker';
        $spam = 'Tegen spam: Cloudflare Turnstile';

        return [
            Field::textarea(Settings::RECIPIENTS, 'Aanvragen mailen naar', section: $request, hint: 'Een of meer e-mailadressen, elk op een eigen regel.'),
            Field::text(Settings::SUBJECT, 'Onderwerp', section: $request, hint: 'De naam van de bezoeker komt erachter.'),
            Field::checkbox(Settings::SEND_COPY, 'De bezoeker krijgt een bevestiging', section: $confirmation),
            Field::text(Settings::COPY_SUBJECT, 'Onderwerp van de bevestiging', section: $confirmation),
            Field::textarea(Settings::COPY_TEXT, 'Tekst van de bevestiging', section: $confirmation, hint: 'Alleen deze tekst gaat mee, niet wat de bezoeker heeft ingevuld. Leeg is geen bevestiging.'),
            Field::text(Settings::TURNSTILE_KEY, 'Sitesleutel', section: $spam, hint: 'Maak in Cloudflare onder Turnstile een widget voor het adres van deze site. Leeg is uit.'),
            Field::password(Settings::TURNSTILE_SECRET, 'Geheime sleutel', section: $spam, hint: 'Laat leeg om de opgeslagen sleutel te houden.'),
        ];
    }

    /** @return list<Field> */
    private function aiFields(): array
    {
        return [
            Field::password(Settings::AI_KEY, 'API-sleutel', hint: 'Maak hem op platform.claude.com onder API keys. Begint met sk-ant-. Laat leeg om de opgeslagen sleutel te houden.'),
            Field::choice(Settings::AI_MODEL, 'Model', AiModels::SELECTABLE, hint: 'Zonder keuze: '.AiModels::SELECTABLE[AiModels::DEFAULT].'.'),
        ];
    }

    /** @return list<Field> */
    private function measuringFields(Request $request): array
    {
        return [
            Field::textarea(Settings::OWN_ADDRESSES, 'Niet meetellen vanaf', section: 'Eigen internetadressen', hint: "Elk IP-adres of bereik (zoals 203.0.113.0/29) op een eigen regel. Van een IPv6-adres telt het hele netwerk (/64). Je zit nu op {$request->ip()}. Dit geldt voor Bezoekcijfers, niet voor Google Analytics en Clarity."),
            Field::text(Settings::ANALYTICS_ID, 'Meet-ID', section: 'Google Analytics', hint: 'Begint met G-. Leeg is uit.'),
            Field::text(Settings::CLARITY_ID, 'Project-ID', section: 'Microsoft Clarity', hint: 'De code in het adres van je project, na clarity.microsoft.com/projects/view/. Leeg is uit. Clarity neemt het bezoek op, pas na akkoord op de cookiemelding. Het contactformulier is daarin onleesbaar.'),
        ];
    }
}
