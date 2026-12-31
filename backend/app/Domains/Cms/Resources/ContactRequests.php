<?php

namespace App\Domains\Cms\Resources;

use App\Domains\Contact\ContactRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

final class ContactRequests extends Resource
{
    public const string IMPORT = '/contact/importeren';

    /** @return Builder<ContactRequest> */
    public function query(): Builder
    {
        return ContactRequest::query();
    }

    public function singular(): string
    {
        return 'Inzending';
    }

    public function plural(): string
    {
        return 'Contactformulier';
    }

    public function indexPath(): string
    {
        return '/contact/index';
    }

    /** Only visitors make them. */
    public function createPath(): ?string
    {
        return null;
    }

    public function storePath(): ?string
    {
        return null;
    }

    public function editPath(int $id): string
    {
        return "/contact/edit/{$id}";
    }

    public function updatePath(int $id): string
    {
        return "/contact/update/{$id}";
    }

    public function destroyPath(int $id): string
    {
        return "/contact/{$id}/destroy";
    }

    public function bulkDestroy(): array
    {
        return ['path' => '/contact/verwijderen', 'one' => 'inzending', 'many' => 'inzendingen'];
    }

    public function perPage(): int
    {
        return 50;
    }

    /** Newest first; those of the old CMS come after the ones of this site, by their old number. */
    public function sort(Builder $query): void
    {
        $query->orderByRaw('old_id desc nulls first')->orderByDesc('id');
    }

    public function actions(): array
    {
        return [['label' => 'Oude inzendingen importeren', 'path' => self::IMPORT, 'opens' => true]];
    }

    public function searchIn(): array
    {
        return ['first_name', 'last_name', 'email', 'phone', 'address', 'message'];
    }

    public function columns(): array
    {
        return ['date' => 'Datum', 'name' => 'Naam', 'email' => 'E-mailadres', 'phone' => 'Telefoon', 'mail' => 'Mail'];
    }

    public function row(Model $item): array
    {
        return $item instanceof ContactRequest ? [
            'date' => $item->created_at?->timezone('Europe/Amsterdam')->format('d-m-Y H:i') ?? 'Onbekend',
            'name' => $item->fullName(),
            'email' => $item->email,
            'phone' => $item->phone,
            'mail' => $item->mailStatus(),
        ] : [];
    }

    public function fields(): array
    {
        return [
            Field::text('first_name', 'Voornaam', required: true),
            Field::text('last_name', 'Achternaam', required: true),
            Field::text('email', 'E-mailadres', required: true),
            Field::text('phone', 'Telefoon'),
            Field::text('address', 'Adres'),
            Field::textarea('message', 'Bericht', required: true),
        ];
    }

    public function extraProps(Model $item): array
    {
        return $item instanceof ContactRequest ? ['contact' => [
            'photo' => $item->photo === null ? null : "/contact/photo/{$item->id}",
            'origin' => $item->origin(),
            'status' => $item->mailStatus(),
            'error' => $item->mailProblem(),
            'hub' => $item->hubStatus(),
            'resendPath' => "/contact/mail/{$item->id}",
        ]] : [];
    }
}
