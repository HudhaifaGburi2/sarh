<?php

namespace App\Enums;

/** What we tell a driver in their app. The words are in lang/{ar,en}/news.php, by value. */
enum NewsKind: string
{
    case Approved = 'approved';
    case SentBack = 'sent_back';
    case NewLoad = 'new_load';
    case PlaceOffered = 'place_offered';
    case OfferExpired = 'offer_expired';
    case TripGiven = 'trip_given';
    case TripCancelled = 'trip_cancelled';
    case CertificateAgain = 'certificate_again';
    case Paid = 'paid';
    case FeeChanged = 'fee_changed';
    case PaperExpiring = 'paper_expiring';
    case Points = 'points';
    case LevelUp = 'level_up';
    case RewardApproved = 'reward_approved';
    case RewardGiven = 'reward_given';
    case RewardRefused = 'reward_refused';
    case CustomsCleared = 'customs_cleared';
    case CustomsPapers = 'customs_papers';

    /** The driver has to do something soon, so the phone may ring even when it sleeps. */
    public function isUrgent(): bool
    {
        return in_array($this, [self::PlaceOffered, self::TripGiven, self::TripCancelled, self::CertificateAgain, self::CustomsCleared, self::CustomsPapers], true);
    }

    /** Only in the app's list: nothing is lost if it is read later. */
    public function isQuiet(): bool
    {
        return in_array($this, [self::OfferExpired, self::RewardGiven], true);
    }
}
