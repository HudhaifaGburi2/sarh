<?php

namespace App\Drivers;

use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * The driver's file does not allow this now. The app's API answers 409; other channels, such
 * as the WhatsApp bot, catch it and show the driver where they are.
 */
final class DriverLocked extends ConflictHttpException
{
    public static function unless(bool $allowed): void
    {
        if (! $allowed) {
            throw new self(__('driver.errors.locked'));
        }
    }
}
