<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Inertia\Ssr\HttpGateway;
use Throwable;

/** What has to work for the site, and does not show from the outside: the pages come from a cache. */
final readonly class Health
{
    /** Minutes. The rounds of the app container (ops/docker/app/entrypoint.sh) start every fifteen minutes. */
    private const int BACKGROUND = 60;

    /** Hours. The server makes a back-up every night, and may keep a copy somewhere else. */
    private const int BACK_UP = 36;

    private const int COPY = 72;

    public function __construct(private HttpGateway $renderer) {}

    /** @return list<string> In Dutch, for the person who gets the message of the monitor; empty when all is well. */
    public function problems(): array
    {
        $checks = [
            'database' => static fn (): bool => DB::table('migrations')->exists(),
            'pagina-opbouw' => fn (): bool => ! config()->boolean('inertia.ssr.enabled') || $this->renderer->isHealthy(),
            'achtergrondtaken' => $this->background(...),
            'back-up' => $this->backUp(...),
        ];

        return array_keys(array_filter($checks, static function (Closure $works): bool {
            try {
                return ! $works();
            } catch (Throwable $failed) {
                report($failed);

                return true;
            }
        }));
    }

    /** Without the file, as in development, there are no rounds. */
    private function background(): bool
    {
        $file = storage_path('framework/background-round');

        return ! File::exists($file) || Date::createFromTimestamp(File::lastModified($file))->isAfter(now()->subMinutes(self::BACKGROUND));
    }

    /** From the update script (vps/scripts/0008); an older one does not write it. */
    private function backUp(): bool
    {
        $folder = config()->string('site.update_path');
        $file = "{$folder}/status/backup.json";
        if ($folder === '' || ! File::exists($file)) {
            return true;
        }
        $status = File::json($file);
        $isRecent = static fn (string $name, int $hours): bool => is_string($at = $status[$name] ?? null) && $at !== ''
            && Date::parse($at)->isAfter(now()->subHours($hours));

        return $isRecent('nightlyAt', self::BACK_UP) && (($status['offsiteAt'] ?? '') === '' || $isRecent('offsiteAt', self::COPY));
    }
}
