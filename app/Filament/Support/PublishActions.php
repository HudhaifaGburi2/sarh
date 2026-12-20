<?php

namespace App\Filament\Support;

use Filament\Actions\BulkAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/** Bulk publish and unpublish for records with an is_published column. */
final class PublishActions
{
    /** @return list<BulkAction> */
    public static function bulk(): array
    {
        return [self::make(true), self::make(false)];
    }

    private static function make(bool $publish): BulkAction
    {
        return BulkAction::make($publish ? 'publish' : 'unpublish')
            ->label(__($publish ? 'admin.actions.publish' : 'admin.actions.unpublish'))
            ->icon($publish ? Heroicon::OutlinedEye : Heroicon::OutlinedEyeSlash)
            ->authorize('update')
            ->action(function (Collection $records) use ($publish): void {
                $records->each(fn (Model $record) => $record->update(['is_published' => $publish]));

                Notification::make()
                    ->title(__($publish ? 'admin.actions.published' : 'admin.actions.unpublished'))
                    ->success()
                    ->send();
            })
            ->deselectRecordsAfterCompletion();
    }
}
