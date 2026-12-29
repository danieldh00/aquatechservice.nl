<?php

namespace App\Domains\Cms;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

#[Signature('cms:gebruiker {email} {--naam= : Name in the CMS; by default the part before the @}')]
#[Description('Makes a user of the CMS, or gives an existing one a new password and takes MFA off')]
final class MakeUserCommand extends Command
{
    public function handle(): int
    {
        $email = Str::lower($this->argument('email'));
        if (Validator::make(['email' => $email], ['email' => 'required|email|max:255'])->fails()) {
            $this->error("{$email} is geen geldig e-mailadres.");

            return self::FAILURE;
        }

        $user = User::query()->firstOrNew(['email' => $email]);
        $name = $this->option('naam');
        if (is_string($name) || ! $user->exists) {
            $user->name = is_string($name) ? $name : Str::before($email, '@');
        }
        $password = Str::password(20, symbols: false);
        $user->password = $password;
        $hadMfa = $user->hasMfa();
        $user->removeMfa();
        // Whoever linked an account to this user is out as well.
        $hadMicrosoft = $user->microsoft_id !== null;
        $user->unlinkMicrosoft();
        $user->save();

        $this->info(($user->wasRecentlyCreated ? 'Gebruiker gemaakt' : 'Nieuw wachtwoord ingesteld').": {$email}");
        $this->line("Wachtwoord: {$password}");
        if ($hadMfa) {
            $this->line('MFA is uitgezet; na het inloggen stel je het opnieuw in.');
        }
        if ($hadMicrosoft) {
            $this->line('Het Microsoft-account is ontkoppeld.');
        }
        $this->line('Dit wachtwoord is hierna niet meer op te vragen. Wijzig het in het beheer onder Mijn profiel.');

        return self::SUCCESS;
    }
}
