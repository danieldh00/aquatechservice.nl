<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** The mail to the visitor no longer repeats the form, so a saved text must not announce that. */
return new class extends Migration
{
    private const string SENTENCE = 'Hieronder ziet u wat u heeft ingevuld.';

    public function up(): void
    {
        $text = DB::table('settings')->where('name', 'contact_copy_text')->value('value');
        if (is_string($text) && str_contains($text, self::SENTENCE)) {
            DB::table('settings')->where('name', 'contact_copy_text')->update(['value' => trim(str_replace(self::SENTENCE, '', $text))]);
        }
    }
};
