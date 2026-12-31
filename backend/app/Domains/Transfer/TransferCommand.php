<?php

namespace App\Domains\Transfer;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Symfony\Component\Console\Output\OutputInterface;

#[Signature('website:exporteren')]
#[Description('Writes the content, settings, figures and images of this site to stdout, for website:inlezen of the Hub (reads only)')]
final class TransferCommand extends Command
{
    public function handle(TransferExport $export): int
    {
        // Keys must not end up on a screen or in the history of a terminal.
        if (stream_isatty(STDOUT)) {
            $this->error('Dit commando schrijft sleutels leesbaar weg en is alleen voor een pipe naar website:inlezen van de Hub.');

            return self::FAILURE;
        }
        $export->write(function (string $line): void {
            $this->output->write($line."\n", false, OutputInterface::OUTPUT_RAW);
        });

        return self::SUCCESS;
    }
}
