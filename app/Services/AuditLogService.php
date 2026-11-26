<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Request;

class AuditLogService
{
    private const SENSITIVE_KEYS = [
        'password', 'password_confirmation', 'remember_token',
        'token', 'access_token', 'refresh_token', 'api_key',
        'secret', 'authorization',
    ];

    /**
     * Store a compact audit event. Call from the same transaction as the change.
     */
    public function record(
        Model $subject,
        string $event,
        ?User $actor = null,
        array $oldValues = [],
        array $newValues = [],
        ?int $institutionId = null,
        ?int $branchId = null,
    ): AuditLog {
        return AuditLog::query()->create([
            'institution_id' => $institutionId,
            'branch_id' => $branchId,
            'actor_user_id' => $actor?->getKey(),
            'event' => $event,
            'auditable_type' => $subject->getMorphClass(),
            'auditable_id' => $subject->getKey(),
            'old_values' => $this->sanitize($oldValues),
            'new_values' => $this->sanitize($newValues),
            'ip_address' => Request::ip(),
            'user_agent' => mb_substr((string) Request::userAgent(), 0, 2000),
            'occurred_at' => now(),
        ]);
    }

    private function sanitize(array $values): array
    {
        $safe = [];

        foreach ($values as $key => $value) {
            if (in_array(strtolower((string) $key), self::SENSITIVE_KEYS, true)) {
                continue;
            }

            if (is_array($value)) {
                $safe[$key] = $this->sanitize($value);
                continue;
            }

            if (is_scalar($value) || $value === null) {
                $safe[$key] = $value;
            }
        }

        return Arr::only($safe, array_keys($safe));
    }
}
