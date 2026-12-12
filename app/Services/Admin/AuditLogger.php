<?php

namespace App\Services\Admin;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Records who did what to which record for sensitive administration
 * operations. Callers must pass only non-sensitive details: never
 * credentials, reset tokens, message bodies or private storage paths.
 */
class AuditLogger
{
    public function record(string $action, ?Model $subject = null, array $details = []): AuditLog
    {
        return AuditLog::query()->create([
            'actor_user_id' => Auth::id(),
            'action' => $action,
            'auditable_type' => $subject?->getMorphClass(),
            'auditable_id' => $subject?->getKey(),
            'details' => $details === [] ? null : json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'created_at' => now(),
        ]);
    }
}
