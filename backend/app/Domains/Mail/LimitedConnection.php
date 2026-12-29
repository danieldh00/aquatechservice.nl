<?php

namespace App\Domains\Mail;

use App\Domains\Settings\Settings;
use Illuminate\Support\Facades\Cache;

/**
 * A connection that may only mail from one mailbox, until it works. Exchange Online takes up to two hours to follow such a
 * permission, so the site keeps mailing through the connection it has and only changes over after a test mail through the new
 * one. That app has no permission in Entra ID, so the test mail proves the permission in Exchange Online and nothing else.
 *
 * @phpstan-type Waiting array{settings: array<string, string>, user: int, started: int, next: int, tries: int, error: string, refused: string}
 */
final readonly class LimitedConnection
{
    /** Held by whoever changes the connection. */
    public const string LOCK = 'graph-connection';

    /** Minutes until the next test mail. Not more often: Exchange Online remembers a refusal longer when an app keeps asking. */
    private const array WAIT = [1, 10, 30, 30, 30, 30, 60];

    private const int HOURS = 24;

    public function __construct(private Settings $settings, private GraphMailer $mailer) {}

    /**
     * @param  array<string, string>  $settings  Of the new connection
     * @param  int  $user  Who made it
     * @param  string  $error  Why the permission could not be made, for the screen
     */
    public function wait(array $settings, int $user, string $error): void
    {
        $now = now()->getTimestamp();
        $this->keep(['settings' => $settings, 'user' => $user, 'started' => $now, 'next' => $now + self::WAIT[0] * 60, 'tries' => 0, 'error' => $error, 'refused' => '']);
    }

    /** @return Waiting|null */
    public function waiting(): ?array
    {
        $kept = json_decode($this->settings->get(Settings::WAITING_CONNECTION), true);
        $settings = array_filter((array) data_get($kept, 'settings'), is_string(...));
        $numbers = array_map(static fn (string $name): mixed => data_get($kept, $name), ['user', 'started', 'next', 'tries']);
        $error = data_get($kept, 'error');
        $refused = data_get($kept, 'refused');
        [$user, $started, $next, $tries] = $numbers;
        if ($settings === [] || ! is_int($user) || ! is_int($started) || ! is_int($next) || ! is_int($tries) || ! is_string($error) || ! is_string($refused)) {
            return null;
        }
        $texts = [];
        foreach ($settings as $name => $value) {
            $texts[(string) $name] = $value;
        }

        return ['settings' => $texts, 'user' => $user, 'started' => $started, 'next' => $next, 'tries' => $tries, 'error' => $error, 'refused' => $refused];
    }

    /** @param  Waiting  $waiting */
    public function gaveUp(array $waiting): bool
    {
        return $waiting['started'] < now()->subHours(self::HOURS)->getTimestamp();
    }

    /**
     * Sends the test mail when it is time for one, and changes over when Microsoft takes it.
     *
     * @return int|null The user who made the connection, when the site has just changed over.
     */
    public function attempt(): ?int
    {
        $lock = Cache::lock(self::LOCK, 120);
        if (! $lock->get()) {
            return null;
        }
        try {
            $this->settings->reload();
            $waiting = $this->waiting();
            if ($waiting === null || $waiting['next'] > now()->getTimestamp() || $this->gaveUp($waiting)) {
                return null;
            }
            // First the next time, so that a process that stops halfway does not mail every half a minute.
            $waiting['tries']++;
            $waiting['next'] = now()->addMinutes(self::WAIT[min($waiting['tries'], count(self::WAIT) - 1)])->getTimestamp();
            $this->keep($waiting);

            $new = $waiting['settings'];
            $app = new GraphApp($new[Settings::TENANT_ID] ?? '', $new[Settings::CLIENT_ID] ?? '', $new[Settings::CLIENT_SECRET] ?? '', $new[Settings::SENDER] ?? '');
            try {
                $this->mailer->send(new Mail([$app->sender], 'Proefmail van aquatechservice.nl', '<p>De website mag nu alleen nog mailen uit deze mailbox. Dit bericht is een controle, je hoeft niets te doen.</p>'), $app);
            } catch (MailFailed $failed) {
                $waiting['refused'] = $failed->getMessage();
                $this->keep($waiting);

                return null;
            }
            // What the site mailed through until now keeps its permission until the administrator is here again.
            $this->settings->save([...$new, Settings::REFUSED => '', Settings::WAITING_CONNECTION => '', Settings::OLD_PERMISSION => $this->mailer->isReady() ? '1' : '']);

            return $waiting['user'];
        } finally {
            $lock->release();
        }
    }

    /** @param  Waiting  $waiting */
    private function keep(array $waiting): void
    {
        $this->settings->save([Settings::WAITING_CONNECTION => json_encode($waiting, JSON_THROW_ON_ERROR)]);
    }
}
