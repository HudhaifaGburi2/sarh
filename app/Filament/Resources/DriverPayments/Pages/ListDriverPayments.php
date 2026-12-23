<?php

namespace App\Filament\Resources\DriverPayments\Pages;

use App\Filament\Resources\DriverPayments\DriverPaymentResource;
use Filament\Resources\Pages\ListRecords;

class ListDriverPayments extends ListRecords
{
    protected static string $resource = DriverPaymentResource::class;
}
