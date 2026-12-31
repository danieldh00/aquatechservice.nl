<?php

namespace App\Domains\Contact;

use RuntimeException;

/** The Hub did not take a request; the message is for the admin. */
final class HubFailed extends RuntimeException
{
    /** @param  bool  $isDown  Another request would fail now too */
    public function __construct(string $message, public readonly bool $isDown)
    {
        parent::__construct($message);
    }
}
