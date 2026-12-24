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
    case WeighSlip = 'weigh_slip';             // staff confirmed or corrected the weight of القبان
    case Delivery = 'delivery';                 // staff or the customer confirmed what arrived
    case Fee = 'fee';                           // the driver's fee was changed
    case Expected = 'expected';                 // staff said when it will arrive; the note is the day
    case Customs = 'customs';                   // a step of its customs file; the note says which

    public function label(): string
    {
        return __("shipments.event.{$this->value}");
    }
}
