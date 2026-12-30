<?php

namespace App\Domains\Mail;

use App\Domains\Settings\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Sends mail through Microsoft Graph, as an app (client credentials) and from one mailbox. The app needs the permission
 * Mail.Send; GraphSetup makes it.
 */
final readonly class GraphMailer
{
    /** Graph takes about 4 MB per request, and a file grows by a third in it. */
    public const int MAX_ATTACHMENT = 2_800_000;

    /** Code of a MailFailed for which the connection has to be made again. */
    private const int NOT_ALLOWED = 403;

    public function __construct(private Settings $settings) {}

    public function isReady(): bool
    {
        foreach ([Settings::TENANT_ID, Settings::CLIENT_ID, Settings::CLIENT_SECRET, Settings::SENDER] as $name) {
            if ($this->settings->get($name) === '') {
                return false;
            }
        }

        return true;
    }

    /** The last day of the client secret; null when that is not known. */
    public function secretEnds(): ?CarbonImmutable
    {
        $saved = $this->settings->get(Settings::CLIENT_SECRET_UNTIL);

        // A date that cannot be read must not take the dashboard away.
        return $saved === '' ? null : rescue(static fn (): CarbonImmutable => CarbonImmutable::parse($saved), report: false);
    }

    /**
     * @param  GraphApp|null  $app  Another connection than the one of the site
     *
     * @throws MailFailed
     */
    public function send(Mail $mail, ?GraphApp $app = null): void
    {
        if ($app === null && ! $this->isReady()) {
            throw new MailFailed('De koppeling met Microsoft 365 is nog niet ingevuld.');
        }
        if ($app !== null) {
            $this->deliver($mail, $app);

            return;
        }
        $app = new GraphApp(...array_map($this->settings->get(...), [Settings::TENANT_ID, Settings::CLIENT_ID, Settings::CLIENT_SECRET, Settings::SENDER]));
        try {
            $this->deliver($mail, $app);
            $this->remember('');
        } catch (MailFailed $failed) {
            // Only what does not go away by itself; the admin shows it until a mail goes out again.
            $this->settings->reload();
            // Not when somebody connected again in the meantime.
            if ($failed->getCode() === self::NOT_ALLOWED && $this->settings->get(Settings::CLIENT_SECRET) === $app->secret) {
                $this->remember($failed->getMessage());
            }
            throw $failed;
        }
    }

    private function remember(string $refused): void
    {
        if ($this->settings->get(Settings::REFUSED) !== $refused) {
            $this->settings->save([Settings::REFUSED => $refused]);
        }
    }

    /** @throws MailFailed */
    private function deliver(Mail $mail, GraphApp $app): void
    {
        try {
            $response = Http::withToken($this->token($app))->acceptJson()->connectTimeout(5)->timeout(30)->post(
                'https://graph.microsoft.com/v1.0/users/'.rawurlencode($app->sender).'/sendMail',
                ['message' => $this->message($mail), 'saveToSentItems' => true],
            );
        } catch (ConnectionException) {
            throw new MailFailed('Microsoft 365 is niet bereikbaar.');
        }
        if ($response->status() !== 202) {
            throw new MailFailed(match ($response->status()) {
                401, 403 => 'De app mag niet mailen uit deze mailbox. Controleer de machtiging Mail.Send.',
                404 => 'De mailbox van de afzender bestaat niet.',
                429 => 'Microsoft 365 neemt nu even geen mail aan. Probeer het later opnieuw.',
                default => "Microsoft 365 heeft de mail geweigerd ({$response->status()}).",
            }.$this->code($response->json('error.code')), in_array($response->status(), [401, 403], true) ? self::NOT_ALLOWED : 0);
        }
    }

    /** @throws MailFailed|ConnectionException */
    private function token(GraphApp $app): string
    {
        // A mail now and then: not worth keeping a token for.
        $response = Http::asForm()->acceptJson()->connectTimeout(5)->timeout(15)->post(
            'https://login.microsoftonline.com/'.rawurlencode($app->tenant).'/oauth2/v2.0/token',
            [
                'grant_type' => 'client_credentials',
                'client_id' => $app->client,
                'client_secret' => $app->secret,
                'scope' => 'https://graph.microsoft.com/.default',
            ],
        );
        $token = $response->json('access_token');
        if (! $response->successful() || ! is_string($token)) {
            $codes = $response->json('error_codes');
            $code = is_array($codes) && is_int($codes[0] ?? null) ? "AADSTS{$codes[0]}" : null;
            throw new MailFailed('Aanmelden bij Microsoft 365 lukt niet. Controleer de tenant, de client-ID en het geheim.'.$this->code($code), in_array($response->status(), [400, 401], true) ? self::NOT_ALLOWED : 0);
        }

        return $token;
    }

    /** @return array<string, mixed> */
    private function message(Mail $mail): array
    {
        $address = static fn (string $address): array => ['emailAddress' => ['address' => $address]];

        return [
            'subject' => $mail->subject,
            'body' => ['contentType' => 'HTML', 'content' => $mail->html],
            'toRecipients' => array_map($address, $mail->to),
            ...($mail->replyTo === null ? [] : ['replyTo' => [$address($mail->replyTo)]]),
            ...($mail->attachment === null ? [] : ['attachments' => [[
                '@odata.type' => '#microsoft.graph.fileAttachment',
                'name' => $mail->attachmentName,
                'contentBytes' => base64_encode($mail->attachment),
            ]]]),
        ];
    }

    /** The code of Microsoft, to look up; never the rest of the answer, which can hold the request. */
    private function code(mixed $code): string
    {
        return is_string($code) && preg_match('/^\w{1,60}$/', $code) === 1 ? " Code: {$code}." : '';
    }
}
