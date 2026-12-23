<?php

namespace App\Enums;

enum ShipmentEventType: string
{
    case Created = 'created';
    case Status = 'status';
    case Note = 'note';
    case Paper = 'paper';                       // a photo of a paper arrived
    case Certificate = 'certificate';           // confirmed after the trip had already gone on
    case CertificateVoid = 'certificate_void';

    public function label(): string
    {
        return __("shipments.event.{$this->value}");
    }
}
