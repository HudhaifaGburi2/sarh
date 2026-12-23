<?php

namespace App\Enums;

enum ShipmentEventType: string
{
    case Created = 'created';
    case Status = 'status';
    case Note = 'note';

    public function label(): string
    {
        return __("shipments.event.{$this->value}");
    }
}
