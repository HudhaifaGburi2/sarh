<?php

namespace App\Filament\Resources\LoadingCertificates\Pages;

use App\Certificates\Sheet\ImportSheet;
use App\Certificates\Sheet\SheetForSite;
use App\Certificates\Sheet\SheetNotRead;
use App\Enums\SiteType;
use App\Enums\Source;
use App\Filament\Resources\LoadingCertificates\LoadingCertificateResource;
use App\Filament\Resources\SheetImports\SheetImportResource;
use App\Filament\Support\LogisticsFields;
use App\Models\SheetImport;
use App\Models\Site;
use App\Models\User;
use App\Support\Origin;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Certificates, and the Excel sheet that goes to a manufacturer and comes back. */
class ListLoadingCertificates extends ListRecords
{
    protected static string $resource = LoadingCertificateResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('download')->label(__('certificates.actions.download'))->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                ->authorize(fn (): bool => LoadingCertificateResource::canViewAny())
                ->modalDescription(__('certificates.hints.sheet'))->modalWidth('md')
                ->schema([self::site()])
                ->action(fn (array $data): StreamedResponse => self::attempt(fn () => SheetForSite::download(Site::query()->findOrFail($data['loading_site_id'])))),
            Action::make('upload')->label(__('certificates.actions.upload'))->icon(Heroicon::OutlinedArrowUpTray)
                ->authorize(fn (): bool => auth()->user()?->can('create', SheetImport::class) ?? false)
                ->modalDescription(__('certificates.hints.upload'))->modalWidth('md')
                ->schema([
                    self::site(),
                    FileUpload::make('path')->label(__('certificates.fields.file'))->required()->maxSize(5120)
                        ->disk(SheetImport::DISK)->directory('sheets')->visibility('private')->storeFileNamesIn('file_name')->preventFilePathTampering()
                        ->acceptedFileTypes(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream']),
                ])
                ->action(function (array $data, ImportSheet $import): void {
                    /** @var User $staff */
                    $staff = auth()->user();
                    $sheet = self::attempt(
                        fn () => $import(Site::query()->findOrFail($data['loading_site_id']), $data['path'], (string) $data['file_name'], new Origin($staff, Source::Excel)),
                        // Nothing came of it, so it is not kept.
                        fn () => Storage::disk(SheetImport::DISK)->delete($data['path']),
                    );
                    $this->redirect(SheetImportResource::getUrl('view', ['record' => $sheet]));
                }),
        ];
    }

    private static function site(): Select
    {
        return LogisticsFields::site('loading_site_id', __('certificates.fields.site'), type: SiteType::Manufacturer)->required();
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $do
     * @return T
     */
    private static function attempt(Closure $do, ?Closure $otherwise = null): mixed
    {
        try {
            return $do();
        } catch (SheetNotRead $e) {
            $otherwise && $otherwise();
            Notification::make()->title($e->getMessage())->danger()->send();

            throw new Halt;
        }
    }
}
