<?php

namespace App\Filament\Support;

use Filament\Actions\Contracts\HasActions;
use Filament\Notifications\Notification;
use Livewire\Component;
use WeakMap;

use function Livewire\before;

/**
 * Someone presses "Approve" in a window that was open while a colleague already did it. Filament
 * then closes the window without a word, as if it had worked. This says that nothing was done.
 */
final class StaleAction
{
    public static function listen(): void
    {
        /** @var WeakMap<Component, true> $open pages that arrived with an action's window open */
        $open = new WeakMap;

        before('hydrate', function (Component $component) use ($open): void {
            if ($component instanceof HasActions && filled($component->mountedActions ?? null)) {
                $open[$component] = true;
            }
        });

        before('call', function (Component $component, string $method) use ($open): void {
            if ($method === 'callMountedAction' && isset($open[$component]) && method_exists($component, 'getMountedAction') && $component->getMountedAction() === null) {
                Notification::make()->title(__('admin.actions.stale'))->warning()->send();
            }

            // A second press in the same request comes after the window closed.
            if ($method === 'callMountedAction') {
                unset($open[$component]);
            }
        });
    }
}
