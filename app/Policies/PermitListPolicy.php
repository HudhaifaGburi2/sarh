<?php

namespace App\Policies;

use App\Enums\PermitStatus;
use App\Models\PermitList;
use App\Models\User;

class PermitListPolicy extends LogisticsPolicy
{
    /** One the factory has had stays as a record of whom the permit was for. */
    public function delete(User $user, ?PermitList $list = null): bool
    {
        return parent::delete($user) && ($list === null || $list->status === PermitStatus::Draft);
    }
}
