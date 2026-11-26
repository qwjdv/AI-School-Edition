<?php

namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Relations\\Pivot;
use InvalidArgumentException;

class GuardianStudent extends Pivot
{
    protected $table = 'guardian_student';

    public $incrementing = true;

    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
            'can_receive_notifications' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $link): void {
            $studentInstitution = Student::query()
                ->whereKey($link->student_id)
                ->value('institution_id');

            $guardianInstitution = Guardian::query()
                ->whereKey($link->guardian_id)
                ->value('institution_id');

            if (!$studentInstitution || !$guardianInstitution
                || (int) $studentInstitution !== (int) $guardianInstitution) {
                throw new InvalidArgumentException(
                    'يجب ربط ولي الأمر بطالب من المؤسسة التعليمية نفسها.'
                );
            }

            $link->institution_id = $studentInstitution;
        });
    }
}
