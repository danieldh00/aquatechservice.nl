<?php

namespace App\Domains\Cms;

use App\Domains\Mail\GraphMailer;
use App\Domains\Mail\Mail;
use App\Domains\Mail\MailFailed;
use App\Domains\Settings\Settings;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

use function Illuminate\Support\defer;

/** Tells users what happens to the way they sign in, and the company where its requests go. A mail that fails stops nothing. */
final readonly class AccountMails
{
    private const string NOT_YOU = 'Was jij dit niet? Wijzig dan meteen je wachtwoord onder Mijn profiel, of vraag een collega om je account te controleren.';

    private const string NOT_AGREED = 'Klopt dit niet? Zet het dan meteen terug in het beheer onder Instellingen, en wijzig het wachtwoord van wie dit deed.';

    public function __construct(private GraphMailer $mailer, private Settings $settings) {}

    public function changed(User $user, string $what): void
    {
        $this->send([$user->email], 'Je inlog is gewijzigd', ["Beste {$user->name},", $what, self::NOT_YOU]);
    }

    /** Whoever gets to the code already knows the password. At most one mail a day. */
    public function wrongCodes(User $user): void
    {
        Log::warning('Too many wrong MFA codes.', ['user' => $user->id]);
        if (Cache::add("mfa-mail:{$user->id}", true, now()->addDay())) {
            $this->send([$user->email], 'Meerdere foute codes bij je account', [
                "Beste {$user->name},",
                'Er zijn meerdere foute MFA-codes ingevuld bij jouw account. Wie daar komt, kent meestal ook je wachtwoord.',
                self::NOT_YOU,
            ]);
        }
    }

    /**
     * To who got the requests until now: somebody who takes them over does not do that unseen.
     *
     * @param  list<string>  $old
     * @param  list<string>  $new
     */
    public function recipientsChanged(User $by, array $old, array $new): void
    {
        $this->send($old, 'De aanvragen gaan naar een ander adres', [
            "{$by->name} heeft gewijzigd wie de aanvragen van de website krijgt.",
            'Dat is nu: '.implode(', ', $new).'.',
            self::NOT_AGREED,
        ]);
    }

    /** To who gets the requests: from now on somebody else reads them too. */
    public function hubConnected(User $by, string $host): void
    {
        $this->send($this->settings->recipients(), 'De aanvragen gaan ook naar de Hub', [
            "{$by->name} heeft de website gekoppeld aan de Hub op {$host}. Nieuwe aanvragen gaan ook daarheen.",
            self::NOT_AGREED,
        ]);
    }

    public function hubDisconnected(User $by): void
    {
        $this->send($this->settings->recipients(), 'De aanvragen gaan niet meer naar de Hub', [
            "{$by->name} heeft de koppeling met de Hub uitgezet. Aanvragen komen nog wel per mail en in het beheer van de website.",
            self::NOT_AGREED,
        ]);
    }

    /** To who gets the requests, through the connection of now. At most one an hour: connecting can take a few tries. */
    public function connecting(User $by): void
    {
        if (Cache::add('connecting-mail', true, now()->addHour())) {
            $this->send($this->settings->recipients(), 'Microsoft 365 wordt opnieuw gekoppeld', [
                "{$by->name} is begonnen met het opnieuw koppelen van Microsoft 365 aan de website. Daarna gaan de mails van de website via die koppeling.",
                self::NOT_AGREED,
            ]);
        }
    }

    /**
     * @param  list<string>  $to
     * @param  list<string>  $lines
     */
    private function send(array $to, string $subject, array $lines): void
    {
        if ($to === [] || ! $this->mailer->isReady()) {
            return;
        }
        $host = parse_url(config()->string('app.url'), PHP_URL_HOST);
        $site = is_string($host) ? $host : 'aquatechservice.nl';
        $html = implode('', array_map(static fn (string $line): string => '<p>'.e($line).'</p>', [...$lines, "Dit bericht komt van het beheer van {$site}."]));
        $mail = new Mail($to, "{$subject} ({$site})", $html);
        // After the answer, because Microsoft can be slow.
        defer(function () use ($mail): void {
            try {
                $this->mailer->send($mail);
            } catch (MailFailed $failed) {
                Log::warning('A mail about a change in the admin was not sent.', ['error' => $failed->getMessage()]);
            }
        })->always();
    }
}
