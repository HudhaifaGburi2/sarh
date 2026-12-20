<?php

namespace App\Filament\Support;

use App\Support\BrandTokens;
use Filament\AvatarProviders\Contracts\AvatarProvider;
use Filament\Facades\Filament;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;

/**
 * Staff avatars drawn here as an inline SVG of their initials. Filament's default sends
 * each name to ui-avatars.com: a third party, and blocked by the content security policy.
 */
class InitialsAvatarProvider implements AvatarProvider
{
    public function get(Model|Authenticatable $record): string
    {
        $initials = str(Filament::getNameForDefaultAvatar($record))
            ->trim()
            ->explode(' ')
            ->map(fn (string $word): string => mb_substr((string) preg_replace('/^[^\p{L}\p{N}]+/u', '', $word), 0, 1))
            ->filter()
            ->take(2)
            ->join(' ');

        $svg = sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" fill="%s"/>'
            .'<text x="32" y="32" dy=".35em" text-anchor="middle" fill="%s" font-family="system-ui, sans-serif" font-size="24" font-weight="600">%s</text></svg>',
            BrandTokens::get('navy-900'),
            BrandTokens::get('white'),
            e($initials),
        );

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }
}
