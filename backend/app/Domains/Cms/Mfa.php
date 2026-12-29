<?php

namespace App\Domains\Cms;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use PragmaRX\Google2FA\Google2FA;
use Random\Randomizer;

/**
 * The second step of signing in: a code of an authenticator app (TOTP), or a recovery code when the phone is gone.
 * Without both, `cms:gebruiker` on the server gives a new password and takes MFA off.
 */
final readonly class Mfa
{
    /** Wrong codes per account. Low, because whoever gets here already knows the password. */
    private const int ATTEMPTS = 5;

    private const int PER_SECONDS = 300;

    private const int RECOVERY_CODES = 8;

    /** Without characters that look alike. */
    private const string ALPHABET = 'abcdefghjkmnpqrstuvwxyz23456789';

    public function __construct(private Google2FA $totp) {}

    public function newSecret(): string
    {
        return $this->totp->generateSecretKey(32);
    }

    /** The QR code for the app, as the address of an image. The name has the host, to tell live and the test site apart. */
    public function qr(User $user, string $secret): string
    {
        $host = parse_url(config()->string('app.url'), PHP_URL_HOST);
        $url = $this->totp->getQRCodeUrl(is_string($host) ? $host : 'Aquatech Service', $user->email, $secret);
        $svg = (new Writer(new ImageRenderer(new RendererStyle(200, 2), new SvgImageBackEnd)))->writeString($url);

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    /** Turns MFA on, or replaces the app, once the user shows that the app gives the right codes. */
    public function turnOn(User $user, string $secret, string $code): void
    {
        $this->limited($user, function () use ($user, $secret, $code): bool {
            $step = $this->step($secret, $code, null);
            if ($step === null) {
                return false;
            }
            $user->mfa_secret = $secret;
            $user->mfa_last_step = $step;
            $user->mfa_recovery_codes = $this->newRecoveryCodes();
            $user->save();

            return true;
        });
    }

    public function renewRecoveryCodes(User $user): void
    {
        $user->mfa_recovery_codes = $this->newRecoveryCodes();
        $user->save();
    }

    /** Accepts a code of the app or a recovery code, each of them once; anything else is an error at the field `code`. */
    public function check(User $user, string $code): void
    {
        $this->limited($user, fn (): bool => DB::transaction(function () use ($user, $code): bool {
            // Locked, so that two requests at the same time cannot use the same code.
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);
            try {
                $valid = $this->uses($locked, $code);
            } catch (DecryptException $exception) {
                // Another key of the app than the one it was saved with.
                report($exception);

                return false;
            }
            if ($valid) {
                $locked->save();
                $user->refresh();
            }

            return $valid;
        }));
    }

    private function uses(User $user, string $code): bool
    {
        if ($user->mfa_secret === null) {
            return false;
        }
        $step = $this->step($user->mfa_secret, $code, $user->mfa_last_step);
        if ($step !== null) {
            $user->mfa_last_step = $step;

            return true;
        }
        $codes = $user->mfa_recovery_codes ?? [];
        $left = array_values(array_filter($codes, fn (string $known): bool => ! hash_equals($this->plain($known), $this->plain($code))));
        $user->mfa_recovery_codes = $left;

        return count($left) < count($codes);
    }

    /** @return int|null The half minute this code belongs to; null when it is wrong or not newer than the last one. */
    private function step(string $secret, string $code, ?int $last): ?int
    {
        $code = $this->plain($code);
        if (preg_match('/^\d{6}$/D', $code) !== 1) {
            return null;
        }
        $step = $this->totp->verifyKeyNewer($secret, $code, $last ?? 0, 1, intdiv(now()->getTimestamp(), 30));

        return is_int($step) ? $step : null;
    }

    /** @param  callable(): bool  $try */
    private function limited(User $user, callable $try): void
    {
        $limit = "mfa:{$user->id}";
        // The number that hit() gives counts too, for requests at the same moment.
        if (RateLimiter::tooManyAttempts($limit, self::ATTEMPTS) || RateLimiter::hit($limit, self::PER_SECONDS) > self::ATTEMPTS) {
            $minutes = (int) ceil(RateLimiter::availableIn($limit) / 60);
            throw ValidationException::withMessages([
                'code' => 'Te veel pogingen. Probeer het over '.($minutes === 1 ? '1 minuut' : "{$minutes} minuten").' opnieuw.',
            ]);
        }
        if (! $try()) {
            throw ValidationException::withMessages(['code' => 'Deze code klopt niet of is al gebruikt.']);
        }
        RateLimiter::clear($limit);
    }

    /** @return list<string> */
    private function newRecoveryCodes(): array
    {
        $random = new Randomizer;

        return array_map(
            static fn (): string => $random->getBytesFromString(self::ALPHABET, 5).'-'.$random->getBytesFromString(self::ALPHABET, 5),
            range(1, self::RECOVERY_CODES),
        );
    }

    /** As typed by people: with spaces, dashes and capitals. */
    private function plain(string $code): string
    {
        return strtolower((string) preg_replace('/[\s-]+/', '', $code));
    }
}
