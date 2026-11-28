<?php

namespace Tests\Unit;

use App\Models\Student;
use App\Services\AuditLogService;
use InvalidArgumentException;
use ReflectionMethod;
use Tests\TestCase;

class AuditLogServiceTest extends TestCase
{
    public function test_it_removes_sensitive_fields_recursively(): void
    {
        $service = new AuditLogService();
        $method = new ReflectionMethod($service, 'sanitize');

        $safe = $method->invoke($service, [
            'full_name' => 'طالب',
            'national_id' => '123456789',
            'guardian_national_id' => '987654321',
            'contact_phone' => '+967700000000',
            'home_address' => 'Private address',
            'secretary_name' => 'Office Secretary',
            'headphone_model' => 'Studio Headphones',
            'password' => 'hidden',
            'auth.password' => 'hidden',
            'accessToken' => 'hidden',
            'client-secret' => 'hidden',
            'apiKey' => 'hidden',
            'passwordHash' => 'hidden',
            'privateKey' => 'hidden',
            'profile' => [
                'email' => 'student@example.test',
                'access_token' => 'hidden',
                'refreshToken' => 'hidden',
                'grade' => 92,
            ],
            'unsupported' => new \stdClass(),
        ]);

        self::assertSame([
            'full_name' => 'طالب',
            'secretary_name' => 'Office Secretary',
            'headphone_model' => 'Studio Headphones',
            'profile' => [
                'grade' => 92,
            ],
        ], $safe);
    }

    public function test_it_rejects_an_unsaved_audit_subject(): void
    {
        $this->expectException(InvalidArgumentException::class);

        app(AuditLogService::class)->record(new Student(), 'student.updated');
    }

    public function test_it_rejects_audit_event_names_longer_than_the_column_limit(): void
    {
        $subject = new Student();
        $subject->setAttribute('id', 1);
        $subject->exists = true;

        $this->expectException(InvalidArgumentException::class);

        app(AuditLogService::class)->record($subject, str_repeat('x', 81));
    }
}
