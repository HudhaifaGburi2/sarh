<?php

namespace App\Filament\Resources\Products\RelationManagers;

use App\Enums\ShotType;
use App\Models\Media;
use App\Models\Page;
use App\Models\Product;
use App\Support\Images\ImageRenditions;
use App\Support\Locales;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ViewField;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Grid;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Spatie\MediaLibrary\Conversions\FileManipulator;
use Spatie\MediaLibrary\HasMedia;

/**
 * A photo gallery: upload several photos at once, drag to reorder, and set captions and
 * alt text in both languages, the focal point and, for grades and the products page, the shot type. Shown in the
 * Photos tab of the grade form and of the page form (where blocks pick from these photos).
 */
class GalleryRelationManager extends RelationManager
{
    protected static string $relationship = 'media';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('admin.fields.photos');
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    /** Shot types (product, packing, loading…) describe photos of grades, and of the products page: its blocks sort by them. */
    private function hasShotTypes(): bool
    {
        $owner = $this->getOwnerRecord();

        return $owner instanceof Product || ($owner instanceof Page && $owner->slug === 'products');
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->where('collection_name', 'gallery'))
            ->defaultSort('order_column')
            ->reorderable('order_column')
            ->recordTitle(fn (Media $record): string => $record->caption() ?? $record->name)
            ->columns([
                ImageColumn::make('preview')->label(__('admin.fields.photo'))
                    // Absolute: ImageColumn reads anything else as a path on a disk.
                    ->state(fn (Media $record): string => url($record->getAvailableUrl(['thumb-jpg'])))
                    ->imageHeight(72),
                TextColumn::make('caption')->label(__('admin.fields.caption'))
                    ->state(fn (Media $record): ?string => $record->caption())
                    ->description(fn (Media $record): ?string => $record->alt() ?: null)
                    ->placeholder('—')->wrap(),
                TextColumn::make('shot_type')->label(__('admin.fields.shot_type'))
                    ->state(fn (Media $record): ?string => $record->shotType()?->getLabel())->badge()
                    ->visible(fn (): bool => $this->hasShotTypes()),
                TextColumn::make('size')->label(__('admin.fields.size'))
                    ->state(fn (Media $record): ?string => $record->width() ? "{$record->width()} × {$record->height()}" : null)
                    ->description(fn (Media $record): ?string => $record->isLowResolution() ? __('admin.gallery.low_resolution') : null)
                    ->tooltip(fn (Media $record): ?string => $record->isLowResolution() ? __('admin.gallery.low_resolution_hint') : null)
                    ->color(fn (Media $record): string => $record->isLowResolution() ? 'warning' : 'gray')
                    ->icon(fn (Media $record): ?Heroicon => $record->isLowResolution() ? Heroicon::OutlinedExclamationTriangle : null)
                    ->extraAttributes(['dir' => 'ltr']),
                TextColumn::make('status')->label('')
                    ->state(fn (Media $record): ?string => $record->hasGeneratedConversion('card-jpg') ? null : __('admin.gallery.processing'))
                    ->badge()->color('info'),
                TextColumn::make('alt_missing')->label('')
                    ->state(fn (Media $record): ?string => $record->hasAlt() ? null : __('admin.gallery.missing_alt'))
                    ->badge()->color('warning')->icon(Heroicon::OutlinedExclamationTriangle),
            ])
            ->headerActions([$this->uploadAction()])
            ->recordActions([
                $this->editAction(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([DeleteBulkAction::make()]),
            ])
            ->emptyStateIcon(Heroicon::OutlinedPhoto)
            ->emptyStateHeading(__('admin.gallery.empty'))
            ->emptyStateDescription(__('admin.gallery.empty_text'));
    }

    private function uploadAction(): Action
    {
        return Action::make('upload')
            ->label(__('admin.actions.upload_photos'))
            ->icon(Heroicon::OutlinedArrowUpTray)
            ->visible(fn (): bool => (bool) auth()->user()?->can('update', $this->getOwnerRecord()))
            ->modalWidth('2xl')
            ->schema([
                FileUpload::make('photos')->label(__('admin.fields.photos'))->hiddenLabel()
                    ->multiple()
                    ->storeFiles(false)
                    ->acceptedFileTypes(ImageRenditions::ACCEPTED_TYPES)
                    ->maxSize(ImageRenditions::MAX_UPLOAD_KB)
                    ->helperText(__('admin.hints.photo'))
                    ->required(),
                Select::make('shot_type')->label(__('admin.fields.shot_type'))
                    ->options(ShotType::class)->default(ShotType::Product->value)->required()
                    ->visible(fn (): bool => $this->hasShotTypes()),
                // No photo goes up without alt text (WCAG 1.1.1).
                Grid::make(2)->schema($this->perLocale('alt', __('admin.hints.alt_batch'), required: true)),
            ])
            ->action(function (array $data): void {
                $owner = $this->getOwnerRecord();
                $lowResolution = false;
                $shotType = $data['shot_type'] ?? null;
                $properties = array_filter([
                    'shot_type' => $shotType instanceof ShotType ? $shotType->value : $shotType,
                    'alt' => array_filter((array) ($data['alt'] ?? [])),
                ]);

                if (! $owner instanceof HasMedia) {
                    return;
                }

                /** @var TemporaryUploadedFile $file */
                foreach ($data['photos'] as $file) {
                    $media = $owner->addMedia($file->getRealPath())
                        ->usingName(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME))
                        ->usingFileName($file->getClientOriginalName())
                        ->withCustomProperties($properties)
                        ->toMediaCollection('gallery');

                    $lowResolution = $lowResolution || ($media instanceof Media && $media->isLowResolution());
                }

                Notification::make()->title(__('admin.gallery.uploaded'))->success()->send();

                if ($lowResolution) {
                    Notification::make()->title(__('admin.gallery.low_resolution_uploaded'))
                        ->body(__('admin.gallery.low_resolution_hint'))->warning()->persistent()->send();
                }
            });
    }

    /**
     * One text field per language for a custom property (caption, alt).
     *
     * @return list<TextInput>
     */
    private function perLocale(string $field, string $hint = '', bool $required = false): array
    {
        return collect(Locales::all())
            ->map(fn (array $locale, string $code): TextInput => TextInput::make("{$field}.{$code}")
                ->label(__("admin.fields.{$field}")." ({$locale['native']})")
                ->helperText($hint ?: null)
                ->required($required)
                ->maxLength(200)
                ->extraInputAttributes(['dir' => $locale['dir']]))
            ->values()->all();
    }

    private function editAction(): EditAction
    {
        return EditAction::make()
            ->modalWidth('3xl')
            ->schema([
                Grid::make(2)->schema([
                    ...$this->perLocale('caption'),
                    ...$this->perLocale('alt', __('admin.hints.alt'), required: true),
                    Select::make('shot_type')->label(__('admin.fields.shot_type'))->options(ShotType::class)
                        ->visible(fn (): bool => $this->hasShotTypes()),
                ]),
                ViewField::make('focal')->label(__('admin.fields.focal'))
                    ->helperText(__('admin.hints.focal'))
                    ->view('filament.forms.focal-point'),
            ])
            ->fillForm(fn (Media $record): array => [
                'caption' => (array) $record->getCustomProperty('caption', []),
                'alt' => (array) $record->getCustomProperty('alt', []),
                'shot_type' => $record->shotType()?->value,
                'focal' => ['x' => $record->focal()[0], 'y' => $record->focal()[1]],
            ])
            ->using(function (Media $record, array $data): Media {
                $focal = ['x' => (int) ($data['focal']['x'] ?? 50), 'y' => (int) ($data['focal']['y'] ?? 50)];
                $focalChanged = $record->focal() !== [$focal['x'], $focal['y']];

                $record->setCustomProperty('caption', array_filter((array) ($data['caption'] ?? [])));
                $record->setCustomProperty('alt', array_filter((array) ($data['alt'] ?? [])));
                if (array_key_exists('shot_type', $data)) {
                    $record->setCustomProperty('shot_type', $data['shot_type'] instanceof ShotType ? $data['shot_type']->value : $data['shot_type']);
                }
                $record->setCustomProperty('focal', $focal);
                $record->save();

                // The link-preview crop follows the focal point.
                if ($focalChanged) {
                    app(FileManipulator::class)->createDerivedFiles($record, ['og']);
                }

                return $record;
            });
    }
}
