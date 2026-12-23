<?php

namespace App\Filament\Resources\Pages\Schemas;

use App\Filament\Resources\Pages\Pages\EditPage;
use App\Filament\Resources\Products\RelationManagers\GalleryRelationManager;
use App\Models\Page;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;

class PageForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Tabs::make('page')
                ->persistTabInQueryString()
                ->columnSpanFull()
                ->tabs([
                    Tab::make(__('admin.tabs.general'))->key('general')->schema([
                        BlockSchemas::text('title', required: true),
                        BlockSchemas::text('summary', rows: 2),
                        Toggle::make('is_published')->label(__('pages.fields.is_published'))
                            ->helperText(__('pages.hints.is_published')),
                        Section::make(__('pages.fields.film'))
                            ->description(__('pages.hints.film'))
                            ->compact()
                            ->schema([
                                SpatieMediaLibraryFileUpload::make('film')->disk(config('media-library.disk_name'))->label(__('pages.fields.film'))->hiddenLabel()
                                    ->collection('film')
                                    ->acceptedFileTypes(['video/mp4', 'video/webm'])
                                    ->maxSize(25 * 1024),
                            ]),
                    ]),
                    Tab::make(__('pages.fields.content'))->key('content')->schema([
                        Builder::make('blocks')->label(__('pages.fields.content'))->hiddenLabel()
                            ->blocks(BlockSchemas::blocks())
                            ->blockNumbers(false)
                            ->collapsible()
                            ->collapsed()
                            ->cloneable()
                            ->reorderableWithButtons()
                            ->addActionLabel(__('pages.fields.add_block'))
                            ->blockPickerColumns(['md' => 2])
                            ->blockPickerWidth('3xl'),
                    ]),
                    Tab::make(__('admin.tabs.gallery'))->key('gallery')->schema([
                        Livewire::make(GalleryRelationManager::class, fn (Page $record): array => [
                            'ownerRecord' => $record,
                            'pageClass' => EditPage::class,
                        ])->key('gallery'),
                    ]),
                    Tab::make(__('admin.tabs.seo'))->key('seo')->schema([
                        BlockSchemas::text('seo_title', hint: __('admin.hints.seo_title')),
                        BlockSchemas::text('seo_description', rows: 3, hint: __('admin.hints.seo_description')),
                    ]),
                ]),
        ]);
    }
}
