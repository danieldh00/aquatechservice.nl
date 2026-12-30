<?php

namespace App\Domains\Updates;

use Illuminate\Container\Attributes\Config;

/**
 * The version of the site and asking for another one. vps/scripts/0008-nieuwe-site-bijwerken.sh on the server writes what is
 * running and how the last update went; the app can only leave an empty file that asks it to look or to update.
 */
final readonly class Updates
{
    public const array ACTIONS = ['check', 'update'];

    public function __construct(#[Config('site.update_path')] private string $path) {}

    public function available(): bool
    {
        return $this->path !== '' && is_dir("{$this->path}/request") && is_file("{$this->path}/status/status.json");
    }

    /** @return array{available: bool, requested: string|null, version: array<mixed>|null, run: array<mixed>|null} */
    public function state(): array
    {
        // The request first: the server writes the run before it takes the request away, so one of the two always shows.
        $requested = $this->requested();

        return [
            'available' => $this->available(),
            'requested' => $requested,
            'version' => $this->read('status.json'),
            'run' => $this->read('run.json'),
        ];
    }

    /** The number of the version that runs, such as 1.0.52; null when the server does not tell. */
    public function number(): ?string
    {
        $number = data_get($this->read('status.json'), 'current.number');

        return is_string($number) && $number !== '' ? $number : null;
    }

    /** False when the server did not make the folder or it cannot be written. */
    public function request(string $action): bool
    {
        return in_array($action, self::ACTIONS, true) && $this->available() && @touch("{$this->path}/request/{$action}");
    }

    private function requested(): ?string
    {
        if ($this->path === '') {
            return null;
        }
        clearstatcache();
        foreach (array_reverse(self::ACTIONS) as $action) {
            if (file_exists("{$this->path}/request/{$action}")) {
                return $action;
            }
        }

        return null;
    }

    /** @return array<mixed>|null */
    private function read(string $file): ?array
    {
        $json = $this->path === '' ? false : @file_get_contents("{$this->path}/status/{$file}");
        $data = $json === false ? null : json_decode($json, true);

        return is_array($data) ? $data : null;
    }
}
