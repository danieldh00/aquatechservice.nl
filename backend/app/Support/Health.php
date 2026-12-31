<?php

namespace App\Support;

use App\Domains\Contact\HubQueue;
use App\Domains\Contact\MailQueue;
use Closure;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Inertia\Ssr\HttpGateway;
use Throwable;

/** What has to work for the site, and does not show from the outside: the pages come from a cache. */
final readonly class Health
{
    /** All that is looked at. */
    public const array NAMES = ['database', 'pagina-opbouw', 'mail', 'hub', 'achtergrondtaken', 'back-up', 'back-up-kopie', 'schijf'];

    /** Bytes that have to be free: below this the database stops soon. */
    private const int FREE = 1_000_000_000;

    /** Minutes. The rounds of the app container (ops/docker/app/entrypoint.sh) start every fifteen minutes. */
    private const int BACKGROUND = 60;

    /** Hours. Both the back-up and the copy of it elsewhere come every night: a day, and room for a slow night or the change of the clock. */
    private const int NIGHTLY = 28;

    public function __construct(private HttpGateway $renderer, private MailQueue $mails, private HubQueue $hub) {}

    /** @return list<string> In Dutch, for the person who gets the message of the monitor; empty when all is well. */
    public function problems(): array
    {
        $checks = [
            'database' => static fn (): bool => DB::table('migrations')->exists(),
            'pagina-opbouw' => fn (): bool => ! config()->boolean('inertia.ssr.enabled') || $this->renderer->isHealthy(),
            'mail' => fn (): bool => ! $this->mails->isStuck(),
            'hub' => fn (): bool => $this->hub->late() === 0,
            'achtergrondtaken' => $this->background(...),
            'back-up' => $this->backUp(...),
            'back-up-kopie' => $this->backUpCopy(...),
            'schijf' => static fn (): bool => disk_free_space(storage_path()) > self::FREE,
        ];

        $problems = array_keys(array_filter($checks, static function (Closure $works): bool {
            try {
                return ! $works();
            } catch (Throwable $failed) {
                report($failed);

                return true;
            }
        }));

        // Without a database nobody knows whether mails or requests are waiting.
        return in_array('database', $problems, true) ? array_values(array_diff($problems, ['mail', 'hub'])) : $problems;
    }

    /** Without the file, as in development, there are no rounds. */
    private function background(): bool
    {
        $file = storage_path('framework/background-round');

        return ! File::exists($file) || Date::createFromTimestamp(File::lastModified($file))->isAfter(now()->subMinutes(self::BACKGROUND));
    }

    /** Not when the last night failed, and not when there was no night at all: then nobody could write down that it failed. */
    private function backUp(): bool
    {
        $status = $this->backUpStatus();

        return $status === null || (($status['failedAt'] ?? '') === '' && $this->isFromLastNight($status['nightlyAt'] ?? null));
    }

    /** The other machine only tells when a copy is good, so one that failed there shows as one that did not come. Never set up is no problem. */
    private function backUpCopy(): bool
    {
        $copied = $this->backUpStatus()['offsiteAt'] ?? '';

        return $copied === '' || $this->isFromLastNight($copied);
    }

    /**
     * From the update script (vps/scripts/0008); an older one does not write it.
     *
     * @return array<array-key, mixed>|null
     */
    private function backUpStatus(): ?array
    {
        $folder = config()->string('site.update_path');
        $file = "{$folder}/status/backup.json";

        if ($folder === '' || ! File::exists($file)) {
            return null;
        }
        $status = json_decode(File::get($file), true);

        return is_array($status) ? $status : [];
    }

    private function isFromLastNight(mixed $at): bool
    {
        return is_string($at) && $at !== '' && Date::parse($at)->isAfter(now()->subHours(self::NIGHTLY));
    }
}
