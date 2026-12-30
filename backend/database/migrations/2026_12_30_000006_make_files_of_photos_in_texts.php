<?php

use App\Domains\Cms\TextPhotos;
use App\Domains\Site\PageCache;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The old editor kept a photo inside the text itself. No list of images could show those, and every visit loaded them with the
 * page. Each becomes a file like any other upload; in the text only its address changes. The version from before this shows
 * such a file too.
 */
return new class extends Migration
{
    /** With the column that names the files. */
    private const array COLUMNS = [
        'pages' => ['name', ['text1', 'text2', 'text3', 'text4', 'text5', 'text6']],
        'services' => ['slug', ['text1', 'text2', 'text3', 'text4', 'text5']],
        'projects' => ['slug', ['text1']],
        'project_photos' => [null, ['text']],
        'page_layouts' => [null, ['draft', 'published', 'previous']],
    ];

    public function up(): void
    {
        $photos = new TextPhotos;
        foreach (self::COLUMNS as $table => [$name, $columns]) {
            $cast = $table === 'page_layouts' ? '::jsonb' : '';
            foreach ($columns as $column) {
                // One text at a time: together they can be large.
                foreach (DB::table($table)->whereRaw("{$column}::text LIKE '%data:image/%'")->orderBy('id')->pluck('id') as $id) {
                    $row = (array) DB::selectOne("SELECT {$column}::text AS text, ".($name ?? "''").' AS name FROM '.$table.' WHERE id = ? FOR UPDATE', [$id]);
                    $old = is_string($row['text'] ?? null) ? $row['text'] : '';
                    // "hvtberegening_bronpomp" is about a bronpomp.
                    $new = $photos->toFiles($old, (string) preg_replace('/^.*_/', '', is_string($row['name'] ?? null) ? $row['name'] : ''));
                    if ($new !== $old) {
                        DB::update("UPDATE {$table} SET {$column} = ?{$cast} WHERE id = ?", [$new, $id]);
                    }
                }
            }
        }
        PageCache::clear();
    }
};
