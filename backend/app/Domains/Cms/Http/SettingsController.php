<?php

namespace App\Domains\Cms\Http;

use App\Domains\Cms\AccountMails;
use App\Domains\Cms\CompanyForm;
use App\Domains\Cms\OwnerCheck;
use App\Domains\Cms\Resources\Field;
use App\Domains\Cms\User;
use App\Domains\Contact\MailQueue;
use App\Domains\Mail\GraphMailer;
use App\Domains\Mail\GraphSetup;
use App\Domains\Mail\LimitedConnection;
use App\Domains\Mail\Mail;
use App\Domains\Mail\MailFailed;
use App\Domains\SearchConsole\WorkArea;
use App\Domains\Seo\AiFailed;
use App\Domains\Seo\AiModels;
use App\Domains\Seo\ClaudeApi;
use App\Domains\Settings\Settings;
use App\Domains\Statistics\OwnAddresses;
use Closure;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Inertia;
use Inertia\Response;

/** The screens under Instellingen: the contact form, the measuring and the connection with Microsoft 365. */
final readonly class SettingsController
{
    public const string PATH = '/instellingen';

    public const string MEASURING = self::PATH.'/metingen';

    public const string COMPANY = self::PATH.'/footer';

    public const string WORK_AREA = self::PATH.'/werkgebied';

    public const string AI = self::PATH.'/ai';

    public function __construct(private Settings $settings) {}

    public function contact(GraphMailer $mailer): Response
    {
        return $this->screen('Contactformulier', 'Wie een aanvraag krijgt en wat de bezoeker terugkrijgt.', self::PATH, $this->contactFields(), $mailer->isReady() ? null : GraphSetupController::PATH, Settings::RECIPIENTS);
    }

    /** Who gets the requests only changes with the password and a code, and who got them until now hears about it. */
    public function saveContact(Request $request, #[CurrentUser] User $user, MailQueue $queue, OwnerCheck $owner, AccountMails $mails): RedirectResponse
    {
        $old = $this->settings->recipients();
        $new = Settings::addresses($request->string(Settings::RECIPIENTS)->toString());
        $isChanged = array_diff($old, $new) !== [] || array_diff($new, $old) !== [];
        $answer = $this->save($request, $this->contactFields(), [Settings::RECIPIENTS => [
            'required',
            static function (string $name, string $value, Closure $fail): void {
                $addresses = Settings::addresses($value);
                if ($addresses === []) {
                    $fail('Vul minstens een e-mailadres in.');
                }
                foreach ($addresses as $address) {
                    if (filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
                        $fail("{$address} is geen geldig e-mailadres.");
                    }
                }
            },
        ]], $isChanged ? static fn () => $owner->check($request, $user) : null);
        if ($isChanged) {
            $mails->recipientsChanged($user, $old, $new);
        }
        $queue->retryNow();

        return $answer;
    }

    public function company(): Response
    {
        return $this->screen('Footer en bedrijfsgegevens', "Staat op elke pagina. De diensten en locaties in de footer volgen vanzelf uit Diensten en Pagina's. De teksten van de contactpagina wijzig je bij Pagina's.", self::COMPANY, CompanyForm::fields());
    }

    public function saveCompany(Request $request, CompanyForm $form): RedirectResponse
    {
        return $this->save($request, CompanyForm::fields(), $form->rules());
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

    public function workArea(): Response
    {
        return $this->screen('Werkgebied', 'Zoekopdrachten over plaatsen buiten je werkgebied tellen niet mee in Google-cijfers. De website zelf verandert hier niet door.', self::WORK_AREA, $this->workAreaFields());
    }

    public function saveWorkArea(Request $request): RedirectResponse
    {
        $known = static function (string $name, string $value, Closure $fail): void {
            foreach (WorkArea::split($value) as $place) {
                if (! WorkArea::knows($place)) {
                    $fail("{$place} staat niet in de lijst met Nederlandse woonplaatsen. Controleer de spelling.");
                }
            }
        };

        return $this->save($request, $this->workAreaFields(), [
            Settings::WORK_FROM => ['required', $known],
            Settings::WORK_KM => ['integer', 'between:1,'.WorkArea::FURTHEST],
            Settings::WORK_ALSO => ['max:2000', $known],
            Settings::WORK_NOT => ['max:2000'],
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

    public function microsoft(GraphMailer $mailer, GraphSetup $setup, LimitedConnection $limited): Response
    {
        $ends = $mailer->secretEnds();
        $waiting = $limited->waiting();

        return Inertia::render('MicrosoftPage', [
            'testPath' => self::PATH.'/testmail',
            'canTest' => $mailer->isReady(),
            'connection' => [
                'path' => GraphSetupController::PATH,
                'sender' => $this->settings->get(Settings::SENDER),
                'limited' => $this->settings->get(Settings::LIMITED_APP) !== '',
                'waiting' => $waiting === null ? null : [
                    'sender' => $waiting['settings'][Settings::SENDER] ?? '',
                    'error' => $waiting['error'],
                    'refused' => $waiting['refused'],
                    'good' => $waiting['good'],
                    'needed' => $limited->needed(),
                    'gaveUp' => $limited->gaveUp($waiting),
                    'commands' => $setup->commands(),
                ],
                'refused' => $this->settings->get(Settings::REFUSED),
                'oldPermission' => $this->settings->get(Settings::OLD_PERMISSION) === '1',
                'until' => $ends?->format('d-m-Y'),
                'endsSoon' => $ends?->isBefore(now()->addMonth()) ?? false,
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

    /** @param  list<Field>  $fields */
    private function screen(string $title, string $subtitle, string $path, array $fields, ?string $connectPath = null, ?string $checked = null): Response
    {
        return Inertia::render('SettingsPage', [
            'title' => $title,
            'subtitle' => $subtitle,
            'savePath' => $path,
            'connectPath' => $connectPath,
            // A change of this field takes the password and a code.
            'checked' => $checked,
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
     * @param  (Closure(): void)|null  $check  Once the fields are right, just before they are saved
     */
    private function save(Request $request, array $fields, array $extraRules, ?Closure $check = null): RedirectResponse
    {
        $rules = [];
        $labels = [];
        foreach ($fields as $field) {
            $rules[$field->name] = ['nullable', ...$field->rules, ...($extraRules[$field->name] ?? [])];
            $labels[$field->name] = $field->label;
        }
        $request->validate($rules, attributes: $labels);
        if ($check !== null) {
            $check();
        }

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

        return [
            Field::textarea(Settings::RECIPIENTS, 'Aanvragen mailen naar', required: true, section: $request, hint: 'Een of meer e-mailadressen, elk op een eigen regel.'),
            Field::text(Settings::SUBJECT, 'Onderwerp', section: $request, hint: 'De naam van de bezoeker komt erachter.'),
            Field::checkbox(Settings::SEND_COPY, 'De bezoeker krijgt een bevestiging', section: $confirmation),
            Field::text(Settings::COPY_SUBJECT, 'Onderwerp van de bevestiging', section: $confirmation),
            Field::textarea(Settings::COPY_TEXT, 'Tekst van de bevestiging', section: $confirmation, hint: 'Alleen deze tekst gaat mee, niet wat de bezoeker heeft ingevuld. Leeg is geen bevestiging.'),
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
    private function workAreaFields(): array
    {
        return [
            Field::text(Settings::WORK_FROM, 'Vanaf', required: true, section: 'Afstand', hint: 'De plaats in het midden van je werkgebied.'),
            Field::text(Settings::WORK_KM, 'Aantal kilometers', section: 'Afstand', hint: 'Hemelsbreed, zonder "km" erachter. Leeg: alle plaatsen tellen mee.'),
            Field::textarea(Settings::WORK_ALSO, 'Telt ook mee', section: 'Uitzonderingen', hint: 'Plaatsen die verder weg liggen, maar waar je wel werkt. Elk op een eigen regel.'),
            Field::textarea(Settings::WORK_NOT, 'Telt niet mee', section: 'Uitzonderingen', hint: 'Plaatsen dichterbij waar je niet werkt, of een woord zoals een provincie. Elk op een eigen regel.'),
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
