<?php

namespace App\Filament\Resources\LoadingCertificates;

use App\Enums\CertificateBasis;
use App\Enums\CertificateStatus;
use App\Filament\Resources\LoadingCertificates\Pages\ListLoadingCertificates;
use App\Filament\Resources\Shipments\ShipmentResource;
use App\Filament\Support\CertificateActions;
use App\Models\LoadingCertificate;
use App\Support\Weight;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Every بوجر, the ones that wait for a person first. They are changed on their shipment's page. */
class LoadingCertificateResource extends Resource
{
    protected static ?string $model = LoadingCertificate::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentCheck;

    protected static ?int $navigationSort = 4;

    protected static bool $hasTitleCaseModelLabel = false;

    public static function getModelLabel(): string
    {
        return __('certificates.resources.one');
    }

    public static function getPluralModelLabel(): string
    {
        return __('certificates.resources.many');
    }

    public static function getNavigationGroup(): string
    {
        return __('logistics.nav_group');
    }

    public static function getNavigationBadge(): ?string
    {
        return (string) (LoadingCertificate::query()->where('status', CertificateStatus::NeedsReview)->count() ?: '') ?: null;
    }

    public static function table(Table $table): Table
    {
        $tz = (string) config('sarh.display_timezone');

        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['shipment.loadingSite', 'shipment.driver'])->orderByRaw("status = 'needs_review' DESC"))
            ->defaultSort('id', 'desc')
            ->recordUrl(fn (LoadingCertificate $record): string => ShipmentResource::getUrl('view', ['record' => $record->shipment]))
            ->columns([
                TextColumn::make('certificate_no')->label(__('certificates.fields.certificate_no'))->searchable()->placeholder('—')->fontFamily('mono')->weight('medium')
                    ->description(fn (LoadingCertificate $record): ?string => $record->issued_on?->format('Y-m-d')),
                TextColumn::make('shipment.tracking_no')->label(__('certificates.fields.shipment'))->searchable()
                    ->description(fn (LoadingCertificate $record): string => $record->shipment->loadingSite->name),
                TextColumn::make('shipment.driver.full_name')->label(__('certificates.fields.driver'))->searchable()
                    ->description(fn (LoadingCertificate $record): ?string => $record->shipment->plate),
                TextColumn::make('net_kg')->label(__('certificates.fields.net_kg'))->formatStateUsing(fn (int $state): string => Weight::tons($state))->placeholder('—')
                    ->description(fn (LoadingCertificate $record): ?string => $record->volume_l ? number_format($record->volume_l).' L' : null),
                TextColumn::make('status')->label(__('certificates.fields.status'))->badge(),
                TextColumn::make('problems')->label(__('certificates.fields.problems'))->state(fn (LoadingCertificate $record): string => CertificateActions::problems($record))->wrap()->placeholder('—'),
                TextColumn::make('basis')->label(__('certificates.fields.basis'))->toggleable(),
                TextColumn::make('created_at')->label(__('certificates.fields.uploaded'))->since($tz)->dateTimeTooltip('Y-m-d H:i', $tz)->toggleable(),
            ])
            ->filters([
                SelectFilter::make('status')->label(__('certificates.fields.status'))->options(CertificateStatus::class),
                SelectFilter::make('basis')->label(__('certificates.fields.basis'))->options(CertificateBasis::class),
            ])
            ->recordActions([
                Action::make('open')->label(__('certificates.actions.open'))->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                    ->url(fn (LoadingCertificate $record): string => ShipmentResource::getUrl('view', ['record' => $record->shipment])),
            ]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => ListLoadingCertificates::route('/')];
    }
}
