<?php

namespace App\Domains\Builder;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/** Something the page builder does not do, with the reason for the user. Laravel makes the answer with render(). */
final class BuilderRefused extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message, public readonly int $status = 422)
    {
        parent::__construct($message);
    }

    public static function changedElsewhere(): self
    {
        return new self('changed_elsewhere', 'Iemand anders heeft deze pagina intussen aangepast.', 409);
    }

    public static function tooLarge(): self
    {
        return new self('too_large', 'De pagina is te groot. Haal een tekst of een geplakte afbeelding weg.', 413);
    }

    public function render(): JsonResponse
    {
        return new JsonResponse(['code' => $this->reason, 'message' => $this->getMessage()], $this->status);
    }

    /** A wrong or late request is no fault of the site. */
    public function report(): bool
    {
        return true;
    }
}
