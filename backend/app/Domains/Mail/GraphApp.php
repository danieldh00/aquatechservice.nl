<?php

namespace App\Domains\Mail;

/** What it takes to mail through one app registration. */
final readonly class GraphApp
{
    public function __construct(
        public string $tenant,
        public string $client,
        #[\SensitiveParameter] public string $secret,
        public string $sender,
    ) {}
}
