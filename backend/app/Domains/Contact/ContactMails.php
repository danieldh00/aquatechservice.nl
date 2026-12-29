<?php

namespace App\Domains\Contact;

use App\Domains\Mail\GraphMailer;
use App\Domains\Mail\Mail;
use App\Domains\Mail\MailFailed;
use App\Domains\Settings\Settings;
use App\Domains\Site\SitemapController;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/** The mails about a request: to the company, and a copy to the visitor as the old site did. */
final readonly class ContactMails
{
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
        // The copy goes out once: not again when the mail to the company is sent again, and not for a request of the old site.
        if ($request->mailed_at === null && $request->old_id === null && $error === null) {
            $this->sendCopy($request);
        }
        $request->update(['mail_error' => $error, 'mailed_at' => $error === null ? now() : $request->mailed_at]);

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
            html: $this->html($request, null, self::origin()."/contact/edit/{$request->id}", match (true) {
                $photo === null => null,
                $fits => 'Zie de bijlage',
                default => 'Te groot voor de mail, zie het beheer',
            }),
            replyTo: $request->email,
            attachment: $fits ? $photo : null,
            attachmentName: 'foto.'.pathinfo((string) $request->photo, PATHINFO_EXTENSION),
        ));
    }

    /** The site the request came in on when that is the real one, otherwise APP_URL: both show the same admin. */
    private static function origin(): string
    {
        return in_array(request()->getHost(), (array) config('site.hosts'), true)
            ? SitemapController::ORIGIN
            : rtrim(config()->string('app.url'), '/');
    }

    private function sendCopy(ContactRequest $request): void
    {
        if ($this->settings->get(Settings::SEND_COPY) !== '1') {
            return;
        }
        try {
            $this->mailer->send(new Mail(
                to: [$request->email],
                subject: $this->settings->get(Settings::COPY_SUBJECT),
                html: $this->html($request, $this->settings->get(Settings::COPY_TEXT), null, $request->photo === null ? null : 'Ontvangen'),
                replyTo: $this->settings->recipients()[0] ?? null,
            ));
        } catch (MailFailed $failed) {
            // The company has the request, so this is not a reason to send that mail again.
            Log::warning('The copy to the visitor was not sent.', ['request' => $request->id, 'error' => $failed->getMessage()]);
        }
    }

    private function html(ContactRequest $request, ?string $intro, ?string $link, ?string $photo): string
    {
        return view('mail.contact', [
            'intro' => $intro,
            'link' => $link,
            'rows' => array_filter([
                'Naam' => $request->fullName(),
                'E-mailadres' => $request->email,
                'Telefoon' => $request->phone,
                'Adres' => $request->address,
                'Foto' => $photo,
                'Bericht' => $request->message,
            ]),
        ])->render();
    }
}
