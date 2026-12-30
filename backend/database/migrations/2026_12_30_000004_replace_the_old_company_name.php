<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * HVT Beregening is called Aquatech Service now (Daniël 2026-12-30), so the texts of the admin say that too. Names of pages, links,
 * file names and mail addresses stay: only the name as a visitor reads it changes. In a review, which is somebody else's text, the
 * new name is between brackets.
 */
return new class extends Migration
{
    private const array TABLES = ['pages', 'services', 'projects', 'project_photos', 'steps'];

    /** The settings that visitors read. */
    private const array SETTINGS = ['contact_subject', 'contact_copy_subject', 'contact_copy_text'];

    /** Not in the name of a file, such as "/pdf/Privacyverklaring HVT Beregening.pdf". */
    private const string NAME = '\mHVT(\s|\u00A0|&nbsp;|&#160;)+Beregening\M(?!\.\w)';

    private const string IN_REVIEW = '\mHVT((\s|\u00A0)+Beregening)?\M(?![.@-]\w)';

    private const int ANY_LENGTH = 2147483647;

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            foreach (Schema::getColumns($table) as $column) {
                $isText = in_array($column['type_name'], ['varchar', 'text'], true);
                if ($isText && ! in_array($column['name'], ['name', 'slug'], true) && ! str_starts_with($column['name'], 'image')) {
                    // A short field that is full stays as it is: an error here would stop the update.
                    $this->replace($table, $column['name'], '', $column['type_name'] === 'varchar' ? 255 : self::ANY_LENGTH);
                }
            }
        }
        foreach (['draft', 'published', 'previous'] as $column) {
            $this->replace('page_layouts', $column, '::jsonb');
        }
        $this->replace('settings', 'value', '', self::ANY_LENGTH, " AND name IN ('".implode("', '", self::SETTINGS)."')");
        DB::update("UPDATE reviews SET text = regexp_replace(text, ?, '[Aquatech Service]', 'gi') WHERE text ~* ?", [self::IN_REVIEW, self::IN_REVIEW]);
    }

    private function replace(string $table, string $column, string $cast, int $longest = self::ANY_LENGTH, string $only = ''): void
    {
        $new = "regexp_replace({$column}::text, ?, 'Aquatech Service', 'gi')";
        DB::update(
            "UPDATE {$table} SET {$column} = ({$new}){$cast} WHERE {$column}::text ~* ? AND length({$new}) <= ?{$only}",
            [self::NAME, self::NAME, self::NAME, $longest],
        );
    }
};
