<?php

namespace App\Domains\Transfer;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Symfony\Component\Console\Output\OutputInterface;

#[Signature('website:aanvragen-exporteren')]
#[Description('Writes what visitors asked, with their photos, to stdout, for website:aanvragen-inlezen of the Hub')]
final class ContactExportCommand extends Command
{
    public function handle(ContactExport $export): int
    {
        // Personal data must not end up on a screen or in the history of a terminal.
        if (stream_isatty(STDOUT)) {
            $this->error('Dit commando schrijft persoonsgegevens weg en is alleen voor een pipe naar website:aanvragen-inlezen van de Hub.');

            return self::FAILURE;
        }
        $export->write(function (string $line): void {
            $this->output->write($line."\n", false, OutputInterface::OUTPUT_RAW);
        });

        return self::SUCCESS;
    }
}
