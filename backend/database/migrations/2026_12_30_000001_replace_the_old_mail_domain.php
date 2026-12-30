<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Mail addresses at the old domain become the same address at aquatechservice.nl, and the phone link loses a 0 too many.
 * Only those pieces change: the texts are edited in the admin and differ per site. Addresses of pages and files stay, and so
 * do requests, users and the mailbox and receivers of the contact form (those decide whether mail arrives).
 */
return new class extends Migration
{
    private const array TABLES = ['pages', 'services', 'projects', 'project_photos', 'steps', 'reviews'];

    /** The settings that visitors read. */
    private const array SETTINGS = ['contact_subject', 'contact_copy_subject', 'contact_copy_text'];

    /** In a link the @ can also be written as a code. */
    private const string MAIL = '(@|%40|&#64;)hvtberegening\.nl\M';

    private const string PHONE = 'tel:\+310647212019\M';

    private const int ANY_LENGTH = 2147483647;

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            foreach (Schema::getColumns($table) as $column) {
                if (in_array($column['type_name'], ['varchar', 'text'], true)) {
                    // A short field that is full stays as it is: an error here would stop the update.
                    $this->replace($table, $column['name'], '', $column['type_name'] === 'varchar' ? 255 : self::ANY_LENGTH);
                }
            }
        }
        foreach (['draft', 'published', 'previous'] as $column) {
            $this->replace('page_layouts', $column, '::jsonb');
        }
        $this->replace('settings', 'value', '', self::ANY_LENGTH, " AND name IN ('".implode("', '", self::SETTINGS)."')");
    }

    private function replace(string $table, string $column, string $cast, int $longest = self::ANY_LENGTH, string $only = ''): void
    {
        $new = "regexp_replace(regexp_replace({$column}::text, ?, '\\1aquatechservice.nl', 'gi'), ?, 'tel:+31647212019', 'gi')";
        DB::update(
            "UPDATE {$table} SET {$column} = ({$new}){$cast} WHERE {$column}::text ~* ? AND length({$new}) <= ?{$only}",
            [self::MAIL, self::PHONE, self::MAIL.'|'.self::PHONE, self::MAIL, self::PHONE, $longest],
        );
    }
};
