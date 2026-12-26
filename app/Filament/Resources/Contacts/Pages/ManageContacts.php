<?php

namespace App\Filament\Resources\Contacts\Pages;

use App\Contacts\ContactExport;
use App\Filament\Resources\Contacts\ContactResource;
use App\Models\Contact;
use Filament\Actions\Action;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ManageContacts extends ManageRecords
{
    protected static string $resource = ContactResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // Everything the current filters and search show.
            Action::make('export')->label(__('quote.contacts.export'))->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                ->action(function (): StreamedResponse {
                    /** @var Builder<Contact> $query */
                    $query = $this->getFilteredSortedTableQuery() ?? Contact::query();

                    return ContactExport::download($query);
                }),
        ];
    }
}
