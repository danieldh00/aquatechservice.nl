<?php

namespace App\Support;

/** The stylesheets of the public site in the order of app.blade.php, for the page builder: it shows the page in a frame. */
final class SiteStyles
{
    private const array FIXED = [
        'https://fonts.googleapis.com/css2?family=Montserrat:wght@100;200;300;400;500;600;700;800;900&display=swap',
        'https://fonts.googleapis.com/css2?family=Kanit:ital,wght@0,100;0,200;0,300;0,400;0,500;0,600;0,700;0,800;0,900;1,100;1,200;1,300;1,400;1,500;1,600;1,700;1,800;1,900&display=swap',
        '/css/style.css?v=6',
    ];

    private const array ENTRIES = ['src/app.ts', 'src/pages/BuiltPage.vue'];

    /** @return list<string> */
    public static function urls(): array
    {
        $file = public_path('build/manifest.json');
        /** @var array<string, array{file: string, css?: list<string>, imports?: list<string>}> $manifest */
        $manifest = is_file($file) ? json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR) : [];
        $styles = $seen = [];
        $collect = static function (string $name) use (&$collect, &$styles, &$seen, $manifest): void {
            if (isset($seen[$name]) || ! isset($manifest[$name])) {
                return;
            }
            $seen[$name] = true;
            foreach ($manifest[$name]['imports'] ?? [] as $import) {
                $collect($import);
            }
            array_push($styles, ...($manifest[$name]['css'] ?? []));
        };
        array_map($collect, self::ENTRIES);

        return [...self::FIXED, ...array_map(static fn (string $path): string => "/build/{$path}", array_values(array_unique($styles)))];
    }
}
