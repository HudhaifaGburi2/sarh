<?php

namespace App\Filament\Support;

use Illuminate\Support\Arr;
use Livewire\Attributes\Locked;

/**
 * For an edit page of something that also changes by itself: a page that stood open for a while
 * saves what this person typed, and does not put the rest back to how it was.
 */
trait SavesOnlyChanges
{
    /** @var array<string, mixed> the record as this page showed it */
    #[Locked]
    public array $opened = [];

    protected function afterFill(): void
    {
        $this->opened = $this->getRecord()->getRawOriginal();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $typed = $this->getRecord()->newInstance()->setRawAttributes($this->opened, sync: true)->fill($data);

        return Arr::only($data, array_keys($typed->getDirty()));
    }
}
