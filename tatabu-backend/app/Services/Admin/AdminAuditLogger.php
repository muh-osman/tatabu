<?php

namespace App\Services\Admin;

use App\Models\AdminAuditLog;
use App\Models\User;

class AdminAuditLogger
{
    public function log(User $actor, ?User $subject, string $action): AdminAuditLog
    {
        return AdminAuditLog::query()->create([
            'actor_id' => $actor->id,
            'subject_user_id' => $subject?->id,
            'action' => $action,
        ]);
    }
}
