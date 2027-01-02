<?php

namespace App\Domains\Transfer;

use App\Domains\Settings\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use stdClass;

/**
 * Writes everything the AquaTech Hub needs to show and manage this site: one JSON object per line, with a head, the rows and a
 * tail with the number of rows and a checksum per table. Every value is the text PostgreSQL gives for it, so the Hub can read its own
 * rows back in the same form and compare. The secrets are written decrypted, because the Hub has a key of its own: the output only goes
 * straight into `website:inlezen` of the Hub, never to a file or a screen. Reads only.
 *
 * Not in it: the users of the admin (people sign in to the Hub) and what visitors asked in the contact form.
 */
final class TransferExport
{
    public const int FORMAT = 1;

    /** @var array<string, list<string>> The columns of each table. Times are given in UTC. */
    public const array TABLES = [
        'pages' => ['id', 'name', 'meta_title', 'meta_description', 'meta_keywords', 'meta_author', 'title', 'title2', 'title3', 'text1', 'text2', 'text3', 'text4', 'text5', 'text6',
            'image1', 'image2', 'image3', 'image4', 'image5', 'image6', 'is_draft', 'on_sitemap', 'created_at', 'updated_at', 'deleted_at'],
        'page_layouts' => ['id', 'page_id', 'draft', 'published', 'previous', 'live', 'version', 'published_at', 'created_at', 'updated_at'],
        'services' => ['id', 'meta_description', 'meta_keywords', 'meta_author', 'title', 'slug', 'intro', 'text1', 'text2', 'text3', 'text4', 'text5', 'text6',
            'image', 'image2', 'image3', 'image4', 'created_at', 'updated_at', 'deleted_at'],
        'service_photos' => ['id', 'service_id', 'image', 'created_at', 'updated_at', 'deleted_at'],
        'projects' => ['id', 'meta_description', 'meta_keywords', 'meta_author', 'title', 'slug', 'author', 'intro', 'place', 'text1', 'text2', 'text3', 'text4', 'text5', 'text6',
            'image', 'created_at', 'updated_at', 'deleted_at'],
        'project_photos' => ['id', 'project_id', 'image', 'text', 'created_at', 'updated_at', 'deleted_at'],
        'steps' => ['id', 'number', 'title', 'description', 'created_at', 'updated_at', 'deleted_at'],
        'reviews' => ['id', 'name', 'text', 'created_at', 'updated_at', 'deleted_at'],
        'lighter_photos' => ['id', 'heavy', 'lighter', 'created_at', 'updated_at'],
        'page_views' => ['day', 'path', 'source', 'views'],
        'cookie_answers' => ['day', 'event', 'times'],
        'contact_clicks' => ['day', 'event', 'times'],
        'clarity_days' => ['day', 'path', 'sessions', 'scroll', 'seconds', 'dead_clicks', 'rage_clicks', 'quick_backs', 'errors'],
    ];

    /** @var list<string> Tables that do not go along; TransferExportTest fails on a new table that is in neither list. */
    public const array LEFT = ['users', 'contact_requests', 'deleted_old_contact_requests', 'settings', 'migrations'];

    /** @var list<string> Settings of this installation itself: its link to the Hub, its own updates and its own sign-in. */
    public const array LEFT_SETTINGS = [Settings::HUB_ADDRESS, Settings::HUB_TOKEN, Settings::HUB_SINCE, Settings::UPDATE_WINDOW, Settings::LOGIN_CALLBACKS];

    private const int ROWS_PER_QUERY = 500;

    /** @var array<string, list<string>> The checksum of every row written, by table */
    private array $sums = [];

    public function __construct(private readonly Settings $settings) {}

    /**
     * @param  callable(string): void  $write  gets every line, without its line end
     * @return array<string, int> the number of rows per table
     */
    public function write(callable $write): array
    {
        $this->sums = [];

        return DB::transaction(function () use ($write): array {
            // One moment for all tables, also while somebody works in the admin. Not inside the transaction of a test.
            if (DB::transactionLevel() === 1) {
                DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
            }
            $write(self::json(['format' => self::FORMAT, 'site' => 'aquatechservice']));
            foreach (self::TABLES as $table => $columns) {
                $this->table($table, $columns, $write);
            }
            $this->settings($write);
            $this->files($write);
            $counts = array_map(count(...), $this->sums);
            $write(self::json(['counts' => $counts, 'sums' => array_map(self::sum(...), $this->sums)]));

            return $counts;
        });
    }

    /**
     * The checksum of a table, whatever the order of its rows. The Hub has the same rule (WebsiteImport::sum()).
     *
     * @param  list<string>  $rows
     */
    public static function sum(array $rows): string
    {
        sort($rows, SORT_STRING);

        return hash('sha256', implode("\n", $rows));
    }

    /** @param  array<array-key, mixed>  $value */
    public static function json(array $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * @param  list<string>  $columns
     * @param  callable(string): void  $write
     */
    private function table(string $table, array $columns, callable $write): void
    {
        $this->sums[$table] = [];
        $select = implode(', ', array_map(static fn (string $column): string => str_ends_with($column, '_at')
            ? "to_char({$column}, 'YYYY-MM-DD HH24:MI:SS') AS {$column}"
            : "{$column}::text AS {$column}", $columns));
        $order = implode(', ', array_map(static fn (string $column): string => "{$table}.{$column}", $columns[0] === 'id' ? ['id'] : array_slice($columns, 0, 3)));
        for ($page = 0; ; $page++) {
            $rows = array_filter(DB::select("SELECT {$select} FROM {$table} ORDER BY {$order} LIMIT ? OFFSET ?", [self::ROWS_PER_QUERY, $page * self::ROWS_PER_QUERY]), static fn (mixed $row): bool => $row instanceof stdClass);
            foreach ($rows as $row) {
                $this->row($table, get_object_vars($row), $write);
            }
            if (count($rows) < self::ROWS_PER_QUERY) {
                return;
            }
        }
    }

    /** @param  callable(string): void  $write */
    private function settings(callable $write): void
    {
        $this->sums['settings'] = [];
        foreach (DB::table('settings')->whereNotIn('name', self::LEFT_SETTINGS)->orderBy('name')->get(['name', 'value']) as $setting) {
            $name = is_string($setting->name) ? $setting->name : '';
            $secret = in_array($name, Settings::SECRETS, true);
            $value = $this->settings->get($name);
            // Settings gives '' for a secret it cannot decrypt. Going on would lose a key without anybody noticing.
            if ($secret && $value === '' && $setting->value !== '') {
                throw new RuntimeException("De instelling {$name} is met een andere sleutel versleuteld en kan niet mee.");
            }
            $this->row('settings', ['name' => $name, 'value' => $value, 'secret' => $secret ? 'true' : 'false'], $write);
        }
    }

    /**
     * The images that were uploaded in the admin, one by one: together they do not fit in memory.
     *
     * @param  callable(string): void  $write
     */
    private function files(callable $write): void
    {
        $this->sums['files'] = [];
        $disk = Storage::disk('public');
        foreach ($disk->files('images') as $path) {
            // A file that hides itself, such as .gitignore, is not an image.
            if (str_starts_with(basename($path), '.')) {
                continue;
            }
            $content = $disk->get($path) ?? throw new RuntimeException("Het bestand {$path} is niet te lezen.");
            $this->row('files', ['path' => $path, 'sha256' => hash('sha256', $content), 'size' => (string) strlen($content)], $write, base64_encode($content));
        }
    }

    /**
     * @param  array<array-key, mixed>  $row
     * @param  callable(string): void  $write
     */
    private function row(string $table, array $row, callable $write, ?string $content = null): void
    {
        $this->sums[$table][] = hash('sha256', self::json($row));
        $write(self::json(['table' => $table, 'row' => $row, ...($content === null ? [] : ['content' => $content])]));
    }
}
