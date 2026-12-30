<?php

namespace Tests\Feature\Cms;

use App\Domains\Cms\PhotoMetadata;
use App\Domains\Cms\User;
use App\Domains\Site\Models\Project;
use App\Domains\Site\Models\ProjectPhoto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** A photo comes on the site without the place where it was made. */
final class PhotoMetadataTest extends TestCase
{
    use RefreshDatabase;

    /** 16 by 8 pixels, all with a place and with "Telefoon 9" as the phone. The JPEG lies on its side and has a second picture after it. */
    private const string JPEG = '/9j/4AAQSkZJRgABAQAAAQABAAD/4QCsRXhpZgAATU0AKgAAAAgAAwEQAAIAAAALAAAAMgESAAMAAAABAAYAAIglAAQAAAABAAAAPgAAAABUZWxlZm9vbiA5AAAABAABAAIAAAACTgAAAAACAAUAAAADAAAAdAADAAIAAAACRQAAAAAEAAUAAAADAAAAjAAAAAAAAAA0AAAAAQAAAAwAAAABAAAAHgAAAAEAAAAFAAAAAQAAADoAAAABAAAAAQAAAAH//gAMVGVsZWZvb24gOf/bAEMAKBweIx4ZKCMhIy0rKDA8ZEE8Nzc8e1hdSWSRgJmWj4CMiqC05sOgqtqtiozI/8va7vX///+bwf////r/5v3/+P/AAAsIAAgAEAEBEQD/xAAfAAABBQEBAQEBAQAAAAAAAAAAAQIDBAUGBwgJCgv/xAC1EAACAQMDAgQDBQUEBAAAAX0BAgMABBEFEiExQQYTUWEHInEUMoGRoQgjQrHBFVLR8CQzYnKCCQoWFxgZGiUmJygpKjQ1Njc4OTpDREVGR0hJSlNUVVZXWFlaY2RlZmdoaWpzdHV2d3h5eoOEhYaHiImKkpOUlZaXmJmaoqOkpaanqKmqsrO0tba3uLm6wsPExcbHyMnK0tPU1dbX2Nna4eLj5OXm5+jp6vHy8/T19vf4+fr/2gAIAQEAAD8AFtoLcfvnVTjOO/5daDc5XbbREEj7zjp+Ff/Z/9j/4VRlbGVmb29uIDkgc2Vjb25kIHBpY3R1cmX/2Q==';

    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAABAAAAAICAAAAADVHSBLAAAAEHRFWHRNb2RlbABUZWxlZm9vbiA5JU/O/AAAAKRlWElmTU0AKgAAAAgAAwEQAAIAAAALAAAAMgESAAMAAAABAAYAAIglAAQAAAABAAAAPgAAAABUZWxlZm9vbiA5AAAABAABAAIAAAACTgAAAAACAAUAAAADAAAAdAADAAIAAAACRQAAAAAEAAUAAAADAAAAjAAAAAAAAAA0AAAAAQAAAAwAAAABAAAAHgAAAAEAAAAFAAAAAQAAADoAAAABAAAAAQAAAAHcTK7vAAAAI0lEQVR4nGNk4EUFjPJoAiyEBORRBeRRVcijaIHRjDfRDAUA89wIC6kFmrgAAAAASUVORK5CYII=';

    private const string WEBP = 'UklGRgABAABXRUJQVlA4WAoAAAAMAAAADwAABwAAVlA4TBsAAAAvD8ABAM1lRP8DRNo2MzAN86/06DwiJgDX7gAARVhJRqQAAABNTQAqAAAACAADARAAAgAAAAsAAAAyARIAAwAAAAEABgAAiCUABAAAAAEAAAA+AAAAAFRlbGVmb29uIDkAAAAEAAEAAgAAAAJOAAAAAAIABQAAAAMAAAB0AAMAAgAAAAJFAAAAAAQABQAAAAMAAACMAAAAAAAAADQAAAABAAAADAAAAAEAAAAeAAAAAQAAAAUAAAABAAAAOgAAAAEAAAABAAAAAVhNUCARAAAAPHg+VGVsZWZvb24gOTwveD4A';

    /** @return array<string, array{string, string}> */
    public static function photos(): array
    {
        return ['jpg' => ['jpg', self::JPEG], 'png' => ['png', self::PNG], 'webp' => ['webp', self::WEBP]];
    }

    #[DataProvider('photos')]
    public function test_every_way_to_upload_takes_out_where_and_with_what_it_was_made(string $kind, string $photo): void
    {
        Storage::fake('public');
        $this->signIn();
        $this->assertStringContainsString('Telefoon 9', $this->bytes($photo));

        $this->post('/works/'.Project::query()->firstOrFail()->id.'/photos', ['image' => $this->file($kind, $photo)])->assertSessionHasNoErrors();
        $this->post('/page/bouwer/foto', ['photo' => $this->file($kind, $photo)], ['Accept' => 'application/json'])->assertOk();
        $this->post('/projecten/store', ['title' => 'Dienst', 'slug' => 'dienst', 'intro' => 'Kort', 'text1' => 'Tekst', 'image' => $this->file($kind, $photo)])->assertSessionHasNoErrors();

        $files = Storage::disk('public')->allFiles();
        $this->assertCount(3, $files);
        foreach ($files as $path) {
            $file = (string) Storage::disk('public')->get($path);
            $this->assertStringNotContainsString('Telefoon', $file);
            $size = getimagesizefromstring($file);
            $this->assertIsArray($size);
            $this->assertSame([16, 8], [$size[0], $size[1]]);
        }
    }

    public function test_the_picture_itself_stays_as_it_is(): void
    {
        $jpeg = $this->bytes(self::JPEG);
        $clean = (string) PhotoMetadata::remove($jpeg);
        // Only how the phone was held is left of what it wrote.
        $this->assertStringContainsString("Exif\0\0MM\0*\0\0\0\x08\0\x01\x01\x12\0\x03\0\0\0\x01\0\x06\0\0\0\0\0\0", $clean);
        $this->assertStringStartsWith("\xFF\xD8\xFF\xE0\0\x10JFIF", $clean);
        $tables = (int) strpos($jpeg, "\xFF\xDB");
        $this->assertTrue(str_ends_with($clean, substr($jpeg, $tables, (int) strpos($jpeg, "\xFF\xD9") + 2 - $tables)));

        $png = $this->bytes(self::PNG);
        $cleanPng = (string) PhotoMetadata::remove($png);
        $this->assertTrue(str_ends_with($cleanPng, substr($png, (int) strpos($png, 'IDAT') - 4)));

        $webp = (string) PhotoMetadata::remove($this->bytes(self::WEBP));
        $this->assertSame(pack('V', strlen($webp) - 8), substr($webp, 4, 4));
        // It says itself that it has no such parts any more.
        $this->assertSame("VP8X\x0A\0\0\0\0", substr($webp, 12, 9));

        foreach ([$clean, $cleanPng, $webp, 'GIF89a, or anything else'] as $done) {
            $this->assertSame($done, PhotoMetadata::remove($done));
        }
    }

    /** Whatever is in the file: this ends soon, and nothing that it does not understand gets through. */
    #[DataProvider('photos')]
    public function test_a_damaged_photo_is_refused(string $kind, string $photo): void
    {
        $bytes = $this->bytes($photo);
        for ($length = 13; $length < strlen($bytes); $length += 7) {
            $this->assertStringNotContainsString('Telefoon', (string) PhotoMetadata::remove(substr($bytes, 0, $length)));
        }
        mt_srand(1);
        for ($i = 0; $i < 300; $i++) {
            $broken = $bytes;
            $broken[mt_rand(12, strlen($bytes) - 1)] = chr(mt_rand(0, 255));
            $this->assertLessThanOrEqual(strlen($bytes) + 1, strlen((string) PhotoMetadata::remove($broken)));
        }

        Storage::fake('public');
        $this->signIn();
        $cut = base64_encode(substr($bytes, 0, 60));
        $this->post('/page/bouwer/foto', ['photo' => $this->file($kind, $cut)], ['Accept' => 'application/json'])->assertStatus(422)
            ->assertJsonPath('errors.photo.0', 'Deze foto is beschadigd. Sla hem opnieuw op als JPG en probeer het nog eens.');
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_a_photo_is_not_pasted_into_a_text_but_an_old_one_may_stay(): void
    {
        $this->signIn();
        $project = Project::query()->firstOrFail();
        $new = '<p><img src="data:image/jpeg;base64,'.self::JPEG.'"></p>';
        $old = '<p>Tekst <img src="data:image/png;base64,'.self::PNG.'"></p>';
        $photo = ProjectPhoto::query()->create(['project_id' => $project->id, 'image' => 'images/a.png', 'text' => $old]);

        $this->post("/workImage/update/{$photo->id}", ['text' => $old.'<p>Meer</p>'])->assertSessionHasNoErrors();
        $this->post("/workImage/update/{$photo->id}", ['text' => $old.$new])->assertSessionHasErrors('text');
        $this->assertSame($old.'<p>Meer</p>', $photo->refresh()->text);
        $this->post("/works/{$project->id}/photos", ['image' => $this->file('png', self::PNG), 'text' => $new])->assertSessionHasErrors('text');
        foreach ([$new, str_replace('data:image', 'DATA:image', $new), str_replace('data:image', "data:\nimage", $new)] as $text) {
            $this->post('/projecten/store', ['title' => 'Dienst', 'slug' => 'dienst', 'text1' => $text])->assertSessionHasErrors('text1');
        }
    }

    private function signIn(): void
    {
        $this->actingAs(User::query()->create(['name' => 'Beheer', 'email' => 'beheer@example.com', 'password' => 'geheim-wachtwoord']));
    }

    private function bytes(string $photo): string
    {
        return (string) base64_decode($photo, true);
    }

    /** Not a fake of Laravel: that one tells the kind of file by its name. */
    private function file(string $kind, string $photo): UploadedFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'foto');
        file_put_contents($path, $this->bytes($photo));

        return new UploadedFile($path, "tuin.{$kind}", test: true);
    }
}
