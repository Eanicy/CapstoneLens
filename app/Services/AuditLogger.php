<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class AuditLogger
{
    /**
     * Store a concise, append-only record of a security or workflow action.
     * Sensitive values such as passwords, session tokens, and review comments
     * must never be included in the metadata passed to this method.
     *
     * @param  array<string, mixed>  $metadata
     */
    public function record(Request $request, string $event, ?Model $auditable = null, array $metadata = []): AuditLog
    {
        return AuditLog::query()->create([
            'actor_id' => $request->user()?->getAuthIdentifier(),
            'event' => $event,
            'auditable_type' => $auditable?->getMorphClass(),
            'auditable_id' => $auditable?->getKey(),
            'metadata' => $metadata === [] ? null : $metadata,
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 1000, ''),
        ]);
    }
}
