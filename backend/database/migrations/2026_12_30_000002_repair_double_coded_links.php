<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Links to a service with "&" in its address were written as "&amp;amp;" on the old site, and that address does not exist.
 * Only that code inside such a link changes: the texts are edited in the admin and differ per site. A link that was
 * repaired by hand stays as it is.
 */
return new class extends Migration
{
    private const array COLUMNS = [
        'pages' => ['text1', 'text2', 'text3', 'text4', 'text5', 'text6'],
        'services' => ['text1', 'text2', 'text3', 'text4', 'text5'],
        'projects' => ['text1'],
        'project_photos' => ['text'],
        'page_layouts' => ['draft', 'published', 'previous'],
    ];

    /** In the blocks of the page builder (JSON) the quote has a backslash in front. */
    private const string LINK = '(href=\\\\?"[^"]*diensten/[^"]*&amp;)(amp;)+';

    public function up(): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            $cast = $table === 'page_layouts' ? '::jsonb' : '';
            foreach ($columns as $column) {
                DB::update(
                    "UPDATE {$table} SET {$column} = regexp_replace({$column}::text, ?, '\\1', 'gi'){$cast} WHERE {$column}::text ~* ?",
                    [self::LINK, self::LINK],
                );
            }
        }
    }
};
