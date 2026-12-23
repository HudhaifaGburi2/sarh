<?php

namespace App\Loads;

use App\Models\Load;

final class AppLink implements GroupLink
{
    public function to(Load $load, string $locale): string
    {
        return GroupMessage::url($load, $locale);
    }
}
