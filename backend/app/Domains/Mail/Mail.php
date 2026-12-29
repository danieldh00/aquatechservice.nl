<?php

namespace App\Domains\Mail;

final readonly class Mail
{
    /** @param  list<string>  $to */
    public function __construct(
        public array $to,
        public string $subject,
        public string $html,
        public ?string $replyTo = null,
        public ?string $attachment = null,
        public string $attachmentName = 'foto.jpg',
    ) {}
}
