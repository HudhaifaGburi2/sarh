<?php

namespace App\Filament\Resources\Orders\RelationManagers;

use App\Filament\Resources\Loads\LoadResource;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** The rounds of trucks announced for an order. */
class LoadsRelationManager extends RelationManager
{
    protected static string $relationship = 'loads';

    protected static ?string $relatedResource = LoadResource::class;

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('loads.resources.load.many');
    }

    public function table(Table $table): Table
    {
        return $table->filters([]);
    }
}
