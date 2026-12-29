<?php

namespace App\Domains\Cms\Resources;

use App\Domains\Cms\Mfa;
use App\Domains\Cms\OwnPassword;
use App\Domains\Cms\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/** Who can sign in to the CMS. Your own account is under Mijn profiel, and nobody can delete that, so one always stays. */
final class Users extends Resource
{
    /** Not saved: your own password, asked again before an account changes. */
    private const string OWN_PASSWORD = 'own_password';

    /** @return Builder<User> */
    public function query(): Builder
    {
        return User::query();
    }

    public function singular(): string
    {
        return 'Gebruiker';
    }

    public function plural(): string
    {
        return 'Gebruikers';
    }

    public function indexPath(): string
    {
        return '/gebruikers';
    }

    public function createPath(): string
    {
        return '/gebruikers/toevoegen';
    }

    public function storePath(): string
    {
        return '/gebruikers';
    }

    public function editPath(int $id): string
    {
        return $id === Auth::id() ? '/profiel' : "/gebruikers/{$id}";
    }

    public function updatePath(int $id): ?string
    {
        return $id === Auth::id() ? null : "/gebruikers/{$id}";
    }

    public function destroyPath(int $id): ?string
    {
        return $id === Auth::id() ? null : "/gebruikers/{$id}";
    }

    public function searchIn(): array
    {
        return ['name', 'email'];
    }

    public function columns(): array
    {
        return ['name' => 'Naam', 'email' => 'E-mailadres', 'mfa' => 'MFA', 'microsoft' => 'Microsoft', 'since' => 'Toegevoegd'];
    }

    public function row(Model $item): array
    {
        return $item instanceof User ? [
            'name' => $item->name.($item->id === Auth::id() ? ' (jij)' : ''),
            'email' => $item->email,
            'mfa' => $item->hasMfa() ? 'Aan' : 'Nog niet ingesteld',
            'microsoft' => $item->microsoft_id === null ? 'Niet gekoppeld' : (string) $item->microsoft_name,
            'since' => $item->created_at?->timezone('Europe/Amsterdam')->format('d-m-Y'),
        ] : [];
    }

    public function fields(): array
    {
        return [
            Field::text('name', 'Naam', required: true),
            Field::text('email', 'E-mailadres', required: true, hint: 'Hiermee logt de gebruiker in.'),
            Field::password('password', 'Wachtwoord', hint: 'Minstens 12 tekens. Bij een bestaande gebruiker: leeg laten om het wachtwoord te houden.'),
            Field::password(self::OWN_PASSWORD, 'Je eigen wachtwoord', hint: 'Ter controle, omdat je iemand toegang geeft.', required: true, saved: false),
            ...($this->me()?->hasMfa() === true ? [Field::code('code', 'Je eigen code uit de app of herstelcode')] : []),
        ];
    }

    /** Last, as a code works only once. */
    public function confirm(Request $request): void
    {
        $user = $this->me();
        if ($user !== null && $user->hasMfa()) {
            app(Mfa::class)->check($user, $request->string('code')->toString());
        }
    }

    private function me(): ?User
    {
        $user = Auth::user();

        return $user instanceof User ? $user : null;
    }

    public function extraProps(Model $item): array
    {
        return $item instanceof User && $item->hasMfa() ? ['mfaPath' => "/gebruikers/{$item->id}/mfa"] : [];
    }

    public function extraRules(Request $request, ?Model $item): array
    {
        $request->merge(['email' => $request->string('email')->lower()->toString()]);

        return [
            'email' => ['email:rfc,filter', Rule::unique('users')->withoutTrashed()->ignore($item?->getKey())],
            'password' => [...($item === null ? ['required'] : []), Password::min(12)],
            self::OWN_PASSWORD => [new OwnPassword],
        ];
    }
}
