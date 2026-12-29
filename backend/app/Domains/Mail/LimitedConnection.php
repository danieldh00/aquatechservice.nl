<?php

namespace App\Domains\Mail;

use App\Domains\Settings\Settings;
use Illuminate\Support\Facades\Cache;

/**
 * A connection that may only mail from one mailbox, until it works. Exchange Online takes up to two hours to follow such a
 * permission, and until then some of its servers take a mail and others refuse it. So the site keeps mailing through the
 * connection it has, and only changes over after a few test mails in a row through the new one. That app has no permission in
 * Entra ID, so they prove the permission in Exchange Online and nothing else.
 *
 * @phpstan-type Waiting array{settings: array<string, string>, started: int, next: int, tries: int, good: int, error: string, refused: string}
 */
final readonly class LimitedConnection
{
    /** Held by whoever changes the connection. */
    public const string LOCK = 'graph-connection';

    /** Minutes until the next test mail. Not more often: Exchange Online remembers a refusal longer when an app keeps asking. */
    private const array WAIT = [1, 10, 30, 30, 30, 30, 60];

    /** Test mails in a row that Microsoft has to take, this many minutes apart. */
    private const int NEEDED = 4;

    private const int APART = 15;

    private const int HOURS = 24;

    public function __construct(private Settings $settings, private GraphMailer $mailer) {}

    /**
     * @param  array<string, string>  $settings  Of the new connection
     * @param  string  $error  Why the permission could not be made, for the screen
     */
    public function wait(array $settings, string $error): void
    {
        $now = now()->getTimestamp();
        $this->keep(['settings' => $settings, 'started' => $now, 'next' => $now + self::WAIT[0] * 60, 'tries' => 0, 'good' => 0, 'error' => $error, 'refused' => '']);
    }

    /** @return Waiting|null */
    public function waiting(): ?array
    {
        $kept = json_decode($this->settings->get(Settings::WAITING_CONNECTION), true);
        $settings = array_filter((array) data_get($kept, 'settings'), is_string(...));
        $numbers = array_map(static fn (string $name): mixed => data_get($kept, $name), ['started', 'next', 'tries']);
        $good = data_get($kept, 'good');
        $error = data_get($kept, 'error');
        $refused = data_get($kept, 'refused');
        [$started, $next, $tries] = $numbers;
        if ($settings === [] || ! is_int($started) || ! is_int($next) || ! is_int($tries) || ! is_string($error) || ! is_string($refused)) {
            return null;
        }
        $texts = [];
        foreach ($settings as $name => $value) {
            $texts[(string) $name] = $value;
        }

        return ['settings' => $texts, 'started' => $started, 'next' => $next, 'tries' => $tries, 'good' => is_int($good) ? $good : 0, 'error' => $error, 'refused' => $refused];
    }

    /** @param  Waiting  $waiting */
    public function gaveUp(array $waiting): bool
    {
        return $waiting['started'] < now()->subHours(self::HOURS)->getTimestamp();
    }

    /** How many test mails in a row it takes. Without a connection that mails there is nothing to lose: then one is enough. */
    public function needed(): int
    {
        return $this->mailer->isReady() && $this->settings->get(Settings::REFUSED) === '' ? self::NEEDED : 1;
    }

    /**
     * Sends the test mail when it is time for one, and changes over when Microsoft took enough of them.
     *
     * @return bool Whether the site has just changed over.
     */
    public function attempt(): bool
    {
        $lock = Cache::lock(self::LOCK, 120);
        if (! $lock->get()) {
            return false;
        }
        try {
            $this->settings->reload();
            $waiting = $this->waiting();
            if ($waiting === null || $waiting['next'] > now()->getTimestamp() || $this->gaveUp($waiting)) {
                return false;
            }
            // First the next time, so that a process that stops halfway does not mail every half a minute.
            $waiting['tries']++;
            $waiting['next'] = now()->addMinutes(self::WAIT[min($waiting['tries'], count(self::WAIT) - 1)])->getTimestamp();
            $this->keep($waiting);

            $new = $waiting['settings'];
            $app = new GraphApp($new[Settings::TENANT_ID] ?? '', $new[Settings::CLIENT_ID] ?? '', $new[Settings::CLIENT_SECRET] ?? '', $new[Settings::SENDER] ?? '');
            try {
                $this->mailer->send(new Mail([$app->sender], 'Proefmail van aquatechservice.nl', '<p>De website controleert of mailen vanuit alleen deze mailbox werkt. Je hoeft niets te doen.</p>'), $app);
            } catch (MailFailed $failed) {
                $this->keep([...$waiting, 'good' => 0, 'refused' => $failed->getMessage()]);

                return false;
            }
            $waiting['good']++;
            if ($waiting['good'] < $this->needed()) {
                $this->keep([...$waiting, 'next' => now()->addMinutes(self::APART)->getTimestamp(), 'refused' => '']);

                return false;
            }
            // What the site mailed through until now keeps its permission until the administrator is here again.
            $this->settings->save([...$new, Settings::REFUSED => '', Settings::WAITING_CONNECTION => '', Settings::OLD_PERMISSION => $this->mailer->isReady() ? '1' : '']);

            return true;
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
