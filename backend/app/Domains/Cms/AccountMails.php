<?php

namespace App\Domains\Cms;

use App\Domains\Mail\GraphMailer;
use App\Domains\Mail\Mail;
use App\Domains\Mail\MailFailed;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

use function Illuminate\Support\defer;

/** Tells users what happens to the way they sign in. A mail that fails never stops the sign-in or the change. */
final readonly class AccountMails
{
    private const string NOT_YOU = 'Was jij dit niet? Wijzig dan meteen je wachtwoord onder Mijn profiel, of vraag een collega om je account te controleren.';

    public function __construct(private GraphMailer $mailer) {}

    public function changed(User $user, string $what): void
    {
        $this->send($user, 'Je inlog is gewijzigd', [$what, self::NOT_YOU]);
    }

    /** Whoever gets to the code already knows the password. At most one mail a day. */
    public function wrongCodes(User $user): void
    {
        Log::warning('Too many wrong MFA codes.', ['user' => $user->id]);
        if (Cache::add("mfa-mail:{$user->id}", true, now()->addDay())) {
            $this->send($user, 'Meerdere foute codes bij je account', [
                'Er zijn meerdere foute MFA-codes ingevuld bij jouw account. Wie daar komt, kent meestal ook je wachtwoord.',
                self::NOT_YOU,
            ]);
        }
    }

    /** @param  list<string>  $lines */
    private function send(User $user, string $subject, array $lines): void
    {
        if (! $this->mailer->isReady()) {
            return;
        }
        $host = parse_url(config()->string('app.url'), PHP_URL_HOST);
        $site = is_string($host) ? $host : 'aquatechservice.nl';
        $html = implode('', array_map(static fn (string $line): string => '<p>'.e($line).'</p>', ["Beste {$user->name},", ...$lines, "Dit bericht komt van het beheer van {$site}."]));
        $mail = new Mail([$user->email], "{$subject} ({$site})", $html);
        // After the answer, because Microsoft can be slow.
        defer(function () use ($mail, $user): void {
            try {
                $this->mailer->send($mail);
            } catch (MailFailed $failed) {
                Log::warning('A mail about signing in was not sent.', ['user' => $user->id, 'error' => $failed->getMessage()]);
            }
        })->always();
    }
}
