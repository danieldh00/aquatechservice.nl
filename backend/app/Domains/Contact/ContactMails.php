<?php

namespace App\Domains\Contact;

use App\Domains\Mail\GraphMailer;
use App\Domains\Mail\Mail;
use App\Domains\Mail\MailFailed;
use App\Domains\Settings\Settings;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * The mails about a request: all of it to the company, and a confirmation to the visitor. That one goes to an address that
 * anyone can fill in, so it only has the text of the settings and nothing from the form.
 */
final readonly class ContactMails
{
    /** Confirmations in an hour. */
    private const int MAX_CONFIRMATIONS = 60;

    public function __construct(private GraphMailer $mailer, private Settings $settings) {}

    /** Sends the mails and keeps the result with the request, so that a mail that failed shows in the CMS. */
    public function send(ContactRequest $request): bool
    {
        $error = null;
        try {
            $this->sendToCompany($request);
        } catch (MailFailed $failed) {
            $error = $failed->getMessage();
        } catch (Throwable $unexpected) {
            report($unexpected);
            $error = 'De mail is door een onverwachte fout niet verstuurd.';
        }
        if ($error !== null) {
            Log::warning('The mail about a contact request was not sent.', ['request' => $request->id, 'error' => $error]);
        }
        // The confirmation goes out once: not again when the mail to the company is sent again, and not for a request of the old site.
        $confirm = $request->mailed_at === null && $request->old_id === null && $error === null;
        // First: when the confirmation is cut off, the company does not get the request again.
        $request->update($error === null
            ? ['mail_error' => null, 'mailed_at' => now(), 'mail_due_at' => null]
            : ['mail_error' => $error]);
        if ($confirm) {
            $this->confirm($request);
        }

        return $error === null;
    }

    private function sendToCompany(ContactRequest $request): void
    {
        $to = $this->settings->recipients();
        if ($to === []) {
            throw new MailFailed('Er is nog geen ontvanger ingesteld.');
        }
        $photo = $request->photo === null ? null : Storage::disk('local')->get($request->photo);
        $fits = $photo !== null && strlen($photo) <= GraphMailer::MAX_ATTACHMENT;

        $this->mailer->send(new Mail(
            to: $to,
            subject: $this->settings->get(Settings::SUBJECT).': '.$request->fullName(),
            html: $this->html(null, [
                'Naam' => $request->fullName(),
                'E-mailadres' => $request->email,
                'Telefoon' => $request->phone,
                'Adres' => $request->address,
                'Foto' => match (true) {
                    $photo === null => null,
                    $fits => 'Zie de bijlage',
                    default => 'Ontvangen, maar te groot om mee te sturen',
                },
                'Bericht' => $request->message,
            ]),
            replyTo: $request->email,
            attachment: $fits ? $photo : null,
            attachmentName: 'foto.'.pathinfo((string) $request->photo, PATHINFO_EXTENSION),
        ));
    }

    private function confirm(ContactRequest $request): void
    {
        $text = $this->settings->get(Settings::COPY_TEXT);
        if ($this->settings->get(Settings::SEND_COPY) !== '1' || $text === ''
            || ! RateLimiter::attempt('contact-confirmation', self::MAX_CONFIRMATIONS, static fn (): bool => true, 3600)) {
            return;
        }
        try {
            $this->mailer->send(new Mail(
                to: [$request->email],
                subject: $this->settings->get(Settings::COPY_SUBJECT),
                html: $this->html($text, []),
                replyTo: $this->settings->recipients()[0] ?? null,
            ));
        } catch (Throwable $failed) {
            // The company has the request, so this is not a reason to send that mail again.
            Log::warning('The confirmation to the visitor was not sent.', ['request' => $request->id, 'error' => $failed->getMessage()]);
        }
    }

    /**
     * No link to the admin and no mention of it: a reply from the company quotes this mail to the visitor.
     *
     * @param  array<string, ?string>  $rows
     */
    private function html(?string $intro, array $rows): string
    {
        return view('mail.contact', ['intro' => $intro, 'rows' => array_filter($rows)])->render();
    }
}
