<?php

namespace App\Enums;

/** Why a rule said no. The code is for the doors (app, bot, admin); the text is in the refusals language file. */
enum Refusal: string
{
    // The load
    case Full = 'full';
    case Closed = 'closed';
    case NotForDriver = 'not_for_driver';
    case NotYet = 'not_yet';
    case HadPlace = 'had_place';
    // The driver
    case NotApproved = 'not_approved';
    case NotAvailable = 'not_available';
    case WrongProduct = 'wrong_product';
    case WrongCountry = 'wrong_country';
    case WrongTruck = 'wrong_truck';
    case NoTruck = 'no_truck';
    case ExpiredDocument = 'expired_document';
    case Busy = 'busy';
    case TruckBusy = 'truck_busy';
    // The trip
    case WrongStep = 'wrong_step';
    case TooLate = 'too_late';
    // The manufacturer's certificate, البوجر
    case NeedsCertificate = 'needs_certificate';
    case CertificateDone = 'certificate_done';
    case CertificateBlocked = 'certificate_blocked';
    case SlipBlocked = 'slip_blocked';
    // The delivery
    case NeedsDelivery = 'needs_delivery';
    case NeedsWeight = 'needs_weight';
    case LessTooHeavy = 'less_too_heavy';
    case DeliveryDone = 'delivery_done';
    // The driver's pay
    case NoFee = 'no_fee';
    case AboveFee = 'above_fee';
    case BelowPaid = 'below_paid';
    case OtherCurrency = 'other_currency';
    // Points and rewards
    case NoReward = 'no_reward';
    case FewPoints = 'few_points';
    case RewardChanged = 'reward_changed';
    case RewardSettled = 'reward_settled';
    // Customs
    case NoBorder = 'no_border';
    case NeedsDeclaration = 'needs_declaration';
    case CustomsDone = 'customs_done';
    case NoOrder = 'no_order';
    // The order
    case OrderClosed = 'order_closed';
    case OrderMoving = 'order_moving';
    case HasOrder = 'has_order';
    case OtherFactory = 'other_factory';
    case TraderPays = 'trader_pays';
    // The security permit, البرقية
    case NoPermit = 'no_permit';
    case PermitSent = 'permit_sent';
    case PermitTwice = 'permit_twice';
    case PermitEmpty = 'permit_empty';
    case PermitState = 'permit_state';
    // Staff
    case BelowTaken = 'below_taken';
    case HasTrips = 'has_trips';
    // The same key used for something else
    case KeyUsed = 'key_used';
}
