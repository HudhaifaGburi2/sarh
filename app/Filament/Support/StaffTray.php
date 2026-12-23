<?php

namespace App\Filament\Support;

use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;

/** The bell of everyone who runs the transport, in Arabic like the rest of the office. */
final class StaffTray
{
    public static function send(string $title, ?string $body, string $icon, string $color, string $open, string $url): void
    {
        $staff = User::permission('logistics.manage')->get();

        if ($staff->isEmpty()) {
            return;
        }

        // Filament reads both as HTML, and there are names in them that drivers and customers wrote themselves.
        Notification::make()->title(e($title))->body($body === null ? null : e($body))->icon($icon)->iconColor($color)
            ->actions([Action::make('view')->label($open)->url($url)->markAsRead()])
            ->sendToDatabase($staff);
    }
}
