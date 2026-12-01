<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Request;
use InvalidArgumentException;

class AuditLogService
{
    private const SENSITIVE_KEYS = [
        'password', 'password_confirmation', 'password_hash', 'current_password',
        'new_password', 'remember_token', 'token', 'access_token',
        'refresh_token', 'api_key', 'secret', 'client_secret',
        'private_key', 'authorization', 'cookie', 'session',
        'email', 'phone', 'mobile', 'national_id', 'identity_number',
        'address', 'date_of_birth', 'birth_date', 'dob',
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
        $event = trim($event);

        if (!$subject->exists || $subject->getKey() === null) {
            throw new InvalidArgumentException('لا يمكن تسجيل حدث تدقيق لسجل لم يتم حفظه.');
        }

        if ($event === '' || mb_strlen($event) > 80) {
            throw new InvalidArgumentException('اسم حدث التدقيق مطلوب ويجب ألا يتجاوز 80 حرفاً.');
        }

        if ($actor !== null && !$actor->exists) {
            throw new InvalidArgumentException('حساب منفذ العملية غير محفوظ.');
        }

        $subjectInstitutionId = $subject->getAttribute('institution_id');
        $subjectBranchId = $subject->getAttribute('branch_id');

        if ($subjectInstitutionId !== null) {
            if ($institutionId !== null && (int) $subjectInstitutionId !== $institutionId) {
                throw new InvalidArgumentException('المؤسسة المحددة لا تطابق مؤسسة السجل محل التدقيق.');
            }

            $institutionId ??= (int) $subjectInstitutionId;
        }

        if ($subjectBranchId !== null) {
            if ($branchId !== null && (int) $subjectBranchId !== $branchId) {
                throw new InvalidArgumentException('الفرع المحدد لا يطابق فرع السجل محل التدقيق.');
            }

            $branchId ??= (int) $subjectBranchId;
        }

        if ($branchId !== null) {
            $branchInstitutionId = Branch::query()->whereKey($branchId)->value('institution_id');

            if ($branchInstitutionId === null) {
                throw new InvalidArgumentException('الفرع المحدد غير موجود في سجل التدقيق.');
            }

            if ($institutionId !== null && (int) $branchInstitutionId !== $institutionId) {
                throw new InvalidArgumentException('الفرع المحدد لا يتبع المؤسسة المحددة في سجل التدقيق.');
            }

            $institutionId ??= (int) $branchInstitutionId;
        }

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
            $tokenizedKey = preg_replace('/([a-z0-9])([A-Z])/', '$1_$2', (string) $key);
            $segments = preg_split('/[^a-z0-9]+/i', strtolower($tokenizedKey));
            $segments = $segments ?: [];
            $normalizedKey = implode('', $segments);

            $sensitiveKeys = array_map(
                static fn (string $sensitiveKey): string => str_replace('_', '', $sensitiveKey),
                self::SENSITIVE_KEYS
            );

            $compoundSensitiveKeys = ['nationalid', 'identitynumber', 'dateofbirth', 'birthdate'];
            $containsCompoundSensitiveKey = false;
            foreach ($compoundSensitiveKeys as $sensitiveKey) {
                if (str_contains($normalizedKey, $sensitiveKey)) {
                    $containsCompoundSensitiveKey = true;
                    break;
                }
            }

            if (in_array($normalizedKey, $sensitiveKeys, true)
                || array_intersect($segments, self::SENSITIVE_KEYS) !== []
                || $containsCompoundSensitiveKey) {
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

        return $safe;
    }
}
