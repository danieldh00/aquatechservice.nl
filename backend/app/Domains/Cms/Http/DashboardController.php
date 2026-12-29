<?php

namespace App\Domains\Cms\Http;

use App\Domains\Cms\Resources\ContactRequests;
use App\Domains\Contact\ContactRequest;
use App\Domains\Contact\MailQueue;
use App\Domains\Mail\GraphMailer;
use App\Domains\Settings\Settings;
use App\Domains\Statistics\FiguresController;
use App\Domains\Statistics\Kpis;
use Illuminate\Support\Arr;
use Inertia\Inertia;
use Inertia\Response;

/** What matters now: a few figures, the newest requests and what went wrong. Everything else has a screen of its own. */
final class DashboardController
{
    private const int LATEST = 5;

    public function __invoke(Kpis $kpis, ContactRequests $requests, GraphMailer $mailer, Settings $settings): Response
    {
        $latest = $requests->query()->tap($requests->sort(...))->limit(self::LATEST)->get();

        return Inertia::render('DashboardPage', [
            'kpis' => Arr::only($kpis->report(Kpis::DEFAULT), ['days', 'since', 'now', 'before']),
            'figuresPath' => FiguresController::PATH,
            'requestsPath' => $requests->indexPath(),
            'latest' => $latest->map(static fn (ContactRequest $request): array => [
                'id' => $request->id,
                'cells' => Arr::only($requests->row($request), ['date', 'name']),
                'editPath' => $requests->editPath($request->id),
                'destroyPath' => null,
            ]),
            'failedMails' => MailQueue::notSent()->count(),
            'mailWarning' => $this->mailWarning($mailer, $settings),
        ]);
    }

    /**
     * What will stop the mails of new requests, before a request shows it.
     *
     * @return array{text: string, path: string}|null
     */
    private function mailWarning(GraphMailer $mailer, Settings $settings): ?array
    {
        $ends = $mailer->secretEnds();

        return match (true) {
            ! $mailer->isReady() => ['text' => 'Aanvragen worden niet gemaild: Microsoft 365 is niet gekoppeld.', 'path' => GraphSetupController::PATH],
            $settings->recipients() === [] => ['text' => 'Aanvragen worden niet gemaild: er is geen ontvanger ingesteld.', 'path' => SettingsController::PATH],
            $settings->get(Settings::REFUSED) !== '' => ['text' => 'Aanvragen worden niet gemaild: Microsoft 365 weigert de mail van de website.', 'path' => GraphSetupController::PATH],
            $ends?->endOfDay()->isPast() === true => ['text' => "De koppeling met Microsoft 365 is verlopen op {$ends->format('d-m-Y')}. Koppel opnieuw.", 'path' => GraphSetupController::PATH],
            $ends?->isBefore(now()->addMonth()) === true => ['text' => "De koppeling met Microsoft 365 verloopt op {$ends->format('d-m-Y')}. Koppel voor die tijd opnieuw.", 'path' => GraphSetupController::PATH],
            default => null,
        };
    }
}
