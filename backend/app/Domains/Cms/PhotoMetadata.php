<?php

namespace App\Domains\Cms;

/**
 * Takes out of a photo what does not show but tells about it: where it was made (GPS), when, and with which phone. Photos in the
 * admin are often of the garden of a customer, and everybody can download them from the site.
 *
 * The admin makes a photo smaller in the browser, which already does this. This is for a browser that cannot, and for what is small
 * enough. The picture itself stays exactly as it is.
 */
final class PhotoMetadata
{
    /** The profile of the colours, and what an Adobe program did with them: without these the colours change. */
    private const array JPEG_COLOURS = [0xE0 => 'JFIF', 0xE2 => "ICC_PROFILE\0", 0xEE => 'Adobe'];

    private const array PNG_TEXTS = ['eXIf', 'tEXt', 'zTXt', 'iTXt', 'tIME'];

    /** @return string|null Null when the file is damaged. Other kinds of files come back as they are. */
    public static function remove(string $file): ?string
    {
        return match (true) {
            str_starts_with($file, "\xFF\xD8") => self::jpeg($file),
            str_starts_with($file, "\x89PNG\r\n\x1A\n") => self::png($file),
            str_starts_with($file, 'RIFF') && substr($file, 8, 4) === 'WEBP' => self::webp($file),
            default => $file,
        };
    }

    /** Up to the end of the picture: after it a phone may put another one, with a place of its own. */
    private static function jpeg(string $file): ?string
    {
        $kept = "\xFF\xD8";
        $at = 2;
        while (($file[$at] ?? '') === "\xFF") {
            $marker = ord($file[$at + 1] ?? "\0");
            if ($marker === 0xFF) {
                $at++;

                continue;
            }
            if ($marker === 0xD9) {
                return $kept."\xFF\xD9";
            }
            $length = self::number('n', $file, $at + 2);
            if ($length === null || $length < 2 || $at + 2 + $length > strlen($file)) {
                return null;
            }
            $part = substr($file, $at, 2 + $length);
            $at += 2 + $length;
            $isText = ($marker >= 0xE0 && $marker <= 0xEF) || $marker === 0xFE;
            $colours = self::JPEG_COLOURS[$marker] ?? null;
            if (! $isText || ($colours !== null && str_starts_with(substr($part, 4), $colours))) {
                $kept .= $part;
            } elseif ($marker === 0xE1) {
                $kept .= self::rotation(substr($part, 4));
            }
            if ($marker === 0xDA) {
                // The picture itself, up to the next marker. Inside it 0xFF is always followed by one of these.
                $found = preg_match('/\xFF[^\x00\xD0-\xD7\xFF]/', $file, $next, PREG_OFFSET_CAPTURE, $at);
                if ($found !== 1) {
                    // Cut off, which a browser still shows.
                    return $found === 0 ? $kept.substr($file, $at) : null;
                }
                $kept .= substr($file, $at, $next[0][1] - $at);
                $at = $next[0][1];
            }
        }

        return null;
    }

    /** Only how the phone was held, or a photo would lie on its side. */
    private static function rotation(string $exif): string
    {
        if (! str_starts_with($exif, "Exif\0\0")) {
            return '';
        }
        $tiff = substr($exif, 6);
        [$short, $long] = str_starts_with($tiff, 'II') ? ['v', 'V'] : ['n', 'N'];
        $start = self::number($long, $tiff, 4) ?? 0;
        $count = self::number($short, $tiff, $start) ?? 0;
        for ($entry = 0; $entry < min($count, 200); $entry++) {
            $at = $start + 2 + 12 * $entry;
            if (self::number($short, $tiff, $at) !== 0x0112) {
                continue;
            }
            $rotation = self::number($short, $tiff, $at + 8) ?? 1;

            return $rotation < 2 || $rotation > 8 ? '' : "\xFF\xE1\x00\x22Exif\0\0MM\0*\0\0\0\x08\0\x01\x01\x12\0\x03\0\0\0\x01".pack('n', $rotation)."\0\0\0\0\0\0";
        }

        return '';
    }

    private static function png(string $file): ?string
    {
        $kept = substr($file, 0, 8);
        $at = 8;
        while (($length = self::number('N', $file, $at)) !== null) {
            $kind = substr($file, $at + 4, 4);
            $part = substr($file, $at, 12 + $length);
            if (strlen($part) !== 12 + $length) {
                return null;
            }
            $kept .= in_array($kind, self::PNG_TEXTS, true) ? '' : $part;
            if ($kind === 'IEND') {
                return $kept;
            }
            $at += 12 + $length;
        }

        return null;
    }

    private static function webp(string $file): ?string
    {
        $end = min(strlen($file), 8 + (self::number('V', $file, 4) ?? 0));
        $kept = '';
        for ($at = 12; $at < $end; $at += 8 + $length + $length % 2) {
            $kind = substr($file, $at, 4);
            $length = self::number('V', $file, $at + 4);
            if ($length === null || $at + 8 + $length > $end) {
                return null;
            }
            $part = substr($file, $at, 8 + $length + $length % 2);
            if ($kind === 'VP8X' && $length > 0) {
                // This part says which others there are.
                $part[8] = chr(ord($part[8]) & ~0x0C);
            }
            $kept .= in_array($kind, ['EXIF', 'XMP '], true) ? '' : $part;
        }

        return $kept === '' ? null : 'RIFF'.pack('V', 4 + strlen($kept)).'WEBP'.$kept;
    }

    private static function number(string $format, string $bytes, int $at): ?int
    {
        $size = in_array($format, ['n', 'v'], true) ? 2 : 4;
        if ($at < 0 || $at + $size > strlen($bytes)) {
            return null;
        }
        $number = unpack($format, $bytes, $at);

        return is_array($number) && is_int($number[1]) ? $number[1] : null;
    }
}
