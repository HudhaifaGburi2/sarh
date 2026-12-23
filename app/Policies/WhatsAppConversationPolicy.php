<?php

namespace App\Policies;

use App\Models\User;

class WhatsAppConversationPolicy extends LogisticsPolicy
{
    /** Chats start on WhatsApp. */
    public function create(User $user): bool
    {
        return false;
    }

    public function delete(User $user): bool
    {
        return false;
    }
}
