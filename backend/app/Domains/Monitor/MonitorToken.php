<?php

namespace App\Domains\Monitor;

use App\Support\VisitorNetwork;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The secret with which the status monitor of the owner asks. Only its hash is kept, and in a file instead of the database: the
 * monitor must also get an answer when that is down.
 */
final class MonitorToken
{
    /** In a minute, for one visitor. */
    private const int MOST = 60;

    /** A new token, that takes the place of the old one at once. It is shown once. */
    public function make(): string
    {
        $token = bin2hex(random_bytes(32));
        File::ensureDirectoryExists(dirname($this->file()));
        File::replace($this->file(), hash('sha256', $token), 0600);

        return $token;
    }

    public function remove(): void
    {
        File::delete($this->file());
    }

    public function exists(): bool
    {
        return $this->hash() !== null;
    }

    /** The answer for who may not ask, the same whatever is wrong; null for the monitor. */
    public function refuse(Request $request): ?Response
    {
        $hash = $this->hash();
        $isRight = $hash !== null && hash_equals($hash, hash('sha256', (string) $request->bearerToken()));
        // Counted apart, so that nobody can use up the questions of the monitor.
        $key = $isRight ? 'monitor' : 'monitor-refused:'.VisitorNetwork::of($request);
        if (! RateLimiter::attempt($key, self::MOST, static fn (): bool => true)) {
            return response('', 429, ['Cache-Control' => 'no-store', 'Retry-After' => '60']);
        }

        return $isRight ? null : response('', 401, ['Cache-Control' => 'no-store', 'WWW-Authenticate' => 'Bearer']);
    }

    private function hash(): ?string
    {
        $hash = @file_get_contents($this->file());

        return is_string($hash) && preg_match('/^[0-9a-f]{64}$/D', $hash) === 1 ? $hash : null;
    }

    private function file(): string
    {
        return storage_path('app/private/monitor/token.sha256');
    }
}
