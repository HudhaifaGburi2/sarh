<?php

namespace App\Filament\Resources\Shipments\RelationManagers;

use App\Filament\Resources\Shipments\ShipmentResource;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** The trucks of an order, or the trips of a driver. */
class ShipmentsRelationManager extends RelationManager
{
    protected static string $relationship = 'shipments';

    protected static ?string $relatedResource = ShipmentResource::class;

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('shipments.resources.many');
    }

    public function table(Table $table): Table
    {
        return $table->filters([]);
    }
}
