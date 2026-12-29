<!DOCTYPE html>
<html lang="nl">
<body style="margin: 0; padding: 24px; background: #f4f6f8; color: #1f2933; font: 15px/1.5 Arial, sans-serif">
    <div style="max-width: 600px; margin: 0 auto; padding: 24px; background: #ffffff; border-radius: 8px">
        @if ($intro !== null)
            <p style="margin: 0 0 20px">{!! nl2br(e($intro)) !!}</p>
        @endif
        <table style="width: 100%; border-collapse: collapse">
            @foreach ($rows as $label => $value)
                <tr>
                    <th style="padding: 8px 16px 8px 0; border-bottom: 1px solid #e4e7eb; text-align: left; vertical-align: top; white-space: nowrap">{{ $label }}</th>
                    <td style="padding: 8px 0; border-bottom: 1px solid #e4e7eb">{!! nl2br(e($value)) !!}</td>
                </tr>
            @endforeach
        </table>
        @if ($link !== null)
            <p style="margin: 20px 0 0"><a href="{{ $link }}">Openen in het beheer</a></p>
        @endif
    </div>
</body>
</html>
