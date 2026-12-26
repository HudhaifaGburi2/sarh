<?php

namespace App\Filament\Resources\PermitLists\Pages;

use App\Filament\Resources\PermitLists\PermitListResource;
use App\Models\PermitList;
use Filament\Resources\Pages\CreateRecord;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class CreatePermitList extends CreateRecord
{
    protected static string $resource = PermitListResource::class;

    protected static bool $canCreateAnother = false;

    private ?TemporaryUploadedFile $file = null;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $this->file = $data['file'] ?? null;
        unset($data['file']);

        return [...$data, 'created_by' => auth()->id()];
    }

    /** A file we cannot read does not lose the list: it is said, and can be added on the next page. */
    protected function afterCreate(): void
    {
        /** @var PermitList $list */
        $list = $this->getRecord();

        if ($this->file) {
            ViewPermitList::import($list, $this->file);
        }
    }

    protected function getRedirectUrl(): string
    {
        return PermitListResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
