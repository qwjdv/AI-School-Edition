<?php

namespace App\Services;

use App\Models\AcademicYear;
use App\Models\Enrollment;
use App\Models\Exam;
use App\Models\Section;
use App\Models\Student;
use App\Models\TeachingAssignment;
use App\Models\Term;
use App\Models\TimetableEntry;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AcademicIntegrityService
{
    /**
     * Validate exam data against its related academic entities.
     * Call before creating or updating an exam.
     */
    public function validateExam(array $data): array
    {
        $validated = Validator::make($data, [
            'id' => ['nullable', 'integer', 'exists:exams,id'],
            'institution_id' => ['required', 'integer', 'exists:institutions,id'],
            'section_id' => ['required', 'integer', 'exists:sections,id'],
            'subject_id' => ['required', 'integer', 'exists:subjects,id'],
            'academic_year_id' => ['required', 'integer', 'exists:academic_years,id'],
            'term_id' => ['required', 'integer', 'exists:terms,id'],
            'name' => ['required', 'string', 'max:150'],
            'exam_date' => ['required', 'date'],
            'total_marks' => ['required', 'numeric', 'gt:0'],
            'passing_marks' => ['required', 'numeric', 'gte:0', 'lte:total_marks'],
        ])->validate();

        $section = Section::with(['branch', 'schoolClass', 'academicYear'])->findOrFail($validated['section_id']);
        $year = AcademicYear::findOrFail($validated['academic_year_id']);
        $term = Term::findOrFail($validated['term_id']);
        $subject = \App\Models\Subject::findOrFail($validated['subject_id']);

        $errors = [];
        if ((int) $section->academic_year_id !== (int) $year->id) {
            $errors['academic_year_id'] = 'السنة الدراسية للاختبار لا تطابق سنة الشعبة.';
        }
        if ((int) $section->branch?->institution_id !== (int) $validated['institution_id']
            || (int) $section->schoolClass?->institution_id !== (int) $validated['institution_id']
            || (int) $year->institution_id !== (int) $validated['institution_id']
            || (int) $subject->institution_id !== (int) $validated['institution_id']) {
            $errors['institution_id'] = 'الشعبة والسنة والمادة يجب أن تتبع المؤسسة نفسها.';
        }
        if ((int) $term->academic_year_id !== (int) $year->id) {
            $errors['term_id'] = 'الفصل الدراسي المحدد لا يتبع السنة الدراسية المختارة.';
        }

        if (!empty($validated['id'])) {
            $hasGrades = DB::table('grades')->where('exam_id', $validated['id'])->exists();

            if ($hasGrades) {
                $original = DB::table('exams')->where('id', $validated['id'])->first();

                foreach ([
                    'institution_id' => 'institution_id',
                    'section_id' => 'section_id',
                    'subject_id' => 'subject_id',
                    'academic_year_id' => 'academic_year_id',
                    'term_id' => 'term_id',
                ] as $field => $column) {
                    if ((int) $validated[$field] !== (int) $original->{$column}) {
                        $errors[$field] = 'لا يمكن تغيير بيانات الاختبار الأساسية بعد تسجيل درجات مرتبطة به.';
                    }
                }

                if (date('Y-m-d', strtotime($validated['exam_date'])) !== date('Y-m-d', strtotime($original->exam_date))) {
                    $errors['exam_date'] = 'لا يمكن تغيير تاريخ اختبار بعد تسجيل درجات مرتبطة به؛ حتى لا يتغير السجل التاريخي للشعب.';
                }

                $highestGrade = DB::table('grades')
                    ->where('exam_id', $validated['id'])
                    ->max('marks_obtained');

                if ($highestGrade !== null && (float) $validated['total_marks'] < (float) $highestGrade) {
                    $errors['total_marks'] = 'لا يمكن خفض الدرجة النهائية إلى أقل من درجة مسجلة بالفعل.';
                }
            }
        }

        $date = date('Y-m-d', strtotime($validated['exam_date']));
        if ($date < $year->start_date->format('Y-m-d') || $date > $year->end_date->format('Y-m-d')) {
            $errors['exam_date'] = 'تاريخ الاختبار يجب أن يقع داخل حدود السنة الدراسية.';
        }
        if ($date < $term->start_date->format('Y-m-d') || $date > $term->end_date->format('Y-m-d')) {
            $errors['exam_date'] = 'تاريخ الاختبار يجب أن يقع داخل حدود الفصل الدراسي.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $validated;
    }

    /**
     * Validate a grade against the exam and the student's active enrollment.
     */
    public function validateGrade(array $data): array
    {
        $validated = Validator::make($data, [
            'exam_id' => ['required', 'integer', 'exists:exams,id'],
            'enrollment_id' => ['required', 'integer', 'exists:enrollments,id'],
            'marks_obtained' => ['required', 'numeric', 'gte:0'],
        ])->validate();

        $exam = Exam::with('section.branch')->findOrFail($validated['exam_id']);
        $enrollment = Enrollment::with(['section.branch', 'student'])->findOrFail($validated['enrollment_id']);
        $errors = [];

        if ((float) $validated['marks_obtained'] > (float) $exam->total_marks) {
            $errors['marks_obtained'] = 'الدرجة المدخلة لا يمكن أن تتجاوز الدرجة النهائية للاختبار.';
        }
        if (!$enrollment->wasInSectionOnDate((int) $exam->section_id, $exam->exam_date)) {
            $errors['enrollment_id'] = 'تاريخ الاختبار لا يقع ضمن فترة تسجيل الطالب في هذه الشعبة.';
        }
        if ((int) $enrollment->academic_year_id !== (int) $exam->academic_year_id) {
            $errors['enrollment_id'] = 'تسجيل الطالب لا يتبع السنة الدراسية للاختبار.';
        }
        $examBranch = $exam->section?->branch;
        $student = $enrollment->student;
        if (!$examBranch || !$student
            || (int) $student->institution_id !== (int) $examBranch->institution_id
            || (int) $student->branch_id !== (int) $examBranch->id) {
            $errors['enrollment_id'] = 'الطالب لا يتبع المؤسسة والفرع المرتبطين بشعبة الاختبار.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $validated;
    }

    /**
     * Validate attendance against the student's enrollment and academic year.
     */
    public function validateAttendanceRecord(array $data): array
    {
        $validated = Validator::make($data, [
            'enrollment_id' => ['required', 'integer', 'exists:enrollments,id'],
            'attendance_date' => ['required', 'date'],
            'status' => ['required', 'in:present,absent,late,excused'],
        ])->validate();

        $enrollment = Enrollment::with(['academicYear', 'section.branch', 'student'])->findOrFail($validated['enrollment_id']);
        $date = date('Y-m-d', strtotime($validated['attendance_date']));
        $errors = [];

        if ($enrollment->enrollment_date && $date < $enrollment->enrollment_date->format('Y-m-d')) {
            $errors['attendance_date'] = 'لا يمكن تسجيل الحضور بتاريخ يسبق تاريخ تسجيل الطالب.';
        }

        $year = $enrollment->academicYear;
        if ($year && ($date < $year->start_date->format('Y-m-d') || $date > $year->end_date->format('Y-m-d'))) {
            $errors['attendance_date'] = 'تاريخ الحضور يجب أن يقع داخل حدود السنة الدراسية للتسجيل.';
        }

        $branch = $enrollment->section?->branch;
        $student = $enrollment->student;
        if (!$branch || !$student
            || (int) $student->institution_id !== (int) $branch->institution_id
            || (int) $student->branch_id !== (int) $branch->id) {
            $errors['enrollment_id'] = 'بيانات الطالب والشعبة لا تتبع المؤسسة والفرع نفسيهما.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $validated;
    }

    public function validateEnrollment(array $data): array
    {
        $validated = Validator::make($data, [
            'student_id' => ['required', 'integer', 'exists:students,id'],
            'section_id' => ['required', 'integer', 'exists:sections,id'],
            'academic_year_id' => ['required', 'integer', 'exists:academic_years,id'],
            'enrollment_date' => ['required', 'date'],
            'status' => ['required', 'in:active,completed,withdrawn,transferred'],
        ])->validate();

        $student = Student::findOrFail($validated['student_id']);
        $section = Section::with(['branch', 'academicYear'])->findOrFail($validated['section_id']);
        $year = AcademicYear::findOrFail($validated['academic_year_id']);
        $date = date('Y-m-d', strtotime($validated['enrollment_date']));
        $errors = [];

        if (!$section->is_active) {
            $errors['section_id'] = 'لا يمكن تسجيل طالب في شعبة غير نشطة.';
        }
        if ((int) $section->academic_year_id !== (int) $year->id) {
            $errors['academic_year_id'] = 'السنة الدراسية لا تطابق سنة الشعبة.';
        }
        if (!$section->branch
            || (int) $student->branch_id !== (int) $section->branch_id
            || (int) $student->institution_id !== (int) $section->branch->institution_id) {
            $errors['student_id'] = 'الطالب والشعبة يجب أن يتبعا الفرع والمؤسسة نفسيهما.';
        }
        if ($date < $year->start_date->format('Y-m-d') || $date > $year->end_date->format('Y-m-d')) {
            $errors['enrollment_date'] = 'تاريخ التسجيل يجب أن يقع داخل حدود السنة الدراسية.';
        }
        if ((int) $section->capacity < 1) {
            $errors['section_id'] = 'السعة الاستيعابية للشعبة يجب أن تكون أكبر من صفر.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $validated;
    }

    public function validateAcademicYear(array $data): array
    {
        $validated = Validator::make($data, [
            'id' => ['nullable', 'integer', 'exists:academic_years,id'],
            'institution_id' => ['required', 'integer', 'exists:institutions,id'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
        ])->validate();

        if (!empty($validated['id'])) {
            $yearId = (int) $validated['id'];
            $start = date('Y-m-d', strtotime($validated['start_date']));
            $end = date('Y-m-d', strtotime($validated['end_date']));
            $hasOutOfRangeTerms = DB::table('terms')->where('academic_year_id', $yearId)
                ->where(function ($query) use ($start, $end) {
                    $query->whereDate('start_date', '<', $start)->orWhereDate('end_date', '>', $end);
                })->exists();
            $hasOutOfRangeEnrollments = DB::table('enrollments')->where('academic_year_id', $yearId)
                ->where(function ($query) use ($start, $end) {
                    $query->whereDate('enrollment_date', '<', $start)->orWhereDate('enrollment_date', '>', $end);
                })->exists();
            $hasOutOfRangeExams = DB::table('exams')->where('academic_year_id', $yearId)
                ->where(function ($query) use ($start, $end) {
                    $query->whereDate('exam_date', '<', $start)->orWhereDate('exam_date', '>', $end);
                })->exists();
            $hasOutOfRangeAttendance = DB::table('attendance_records')
                ->join('enrollments', 'enrollments.id', '=', 'attendance_records.enrollment_id')
                ->where('enrollments.academic_year_id', $yearId)
                ->where(function ($query) use ($start, $end) {
                    $query->whereDate('attendance_records.attendance_date', '<', $start)
                        ->orWhereDate('attendance_records.attendance_date', '>', $end);
                })->exists();
            $hasOutOfRangeTransfers = DB::table('enrollment_transfers')
                ->where('academic_year_id', $yearId)
                ->where(function ($query) use ($start, $end) {
                    $query->whereDate('transfer_date', '<', $start)->orWhereDate('transfer_date', '>', $end);
                })->exists();
            $hasOutOfRangeBehavior = DB::table('student_behavior_records')
                ->join('enrollments', 'enrollments.id', '=', 'student_behavior_records.enrollment_id')
                ->where('enrollments.academic_year_id', $yearId)
                ->where(function ($query) use ($start, $end) {
                    $query->whereDate('student_behavior_records.observed_at', '<', $start)
                        ->orWhereDate('student_behavior_records.observed_at', '>', $end);
                })->exists();
            $hasOutOfRangeTransport = DB::table('student_transport_assignments')
                ->where('academic_year_id', $yearId)
                ->where(function ($query) use ($start, $end) {
                    $query->whereDate('start_date', '<', $start)
                        ->orWhereDate('start_date', '>', $end)
                        ->orWhere(function ($nested) use ($end) {
                            $nested->whereNotNull('end_date')->whereDate('end_date', '>', $end);
                        });
                })->exists();
            $hasOutOfRangeLibraryLoans = DB::table('library_loans')
                ->where('academic_year_id', $yearId)
                ->where(function ($query) use ($start, $end) {
                    $query->whereDate('loan_date', '<', $start)->orWhereDate('loan_date', '>', $end);
                })->exists();
            $hasOutOfRangeTimetable = DB::table('timetable_entries')
                ->join('teaching_assignments', 'teaching_assignments.id', '=', 'timetable_entries.teaching_assignment_id')
                ->where('teaching_assignments.academic_year_id', $yearId)
                ->where(function ($query) use ($start, $end) {
                    $query->where(function ($nested) use ($start, $end) {
                        $nested->whereNotNull('effective_from')
                            ->where(function ($range) use ($start, $end) {
                                $range->whereDate('effective_from', '<', $start)->orWhereDate('effective_from', '>', $end);
                            });
                    })->orWhere(function ($nested) use ($start, $end) {
                        $nested->whereNotNull('effective_until')
                            ->where(function ($range) use ($start, $end) {
                                $range->whereDate('effective_until', '<', $start)->orWhereDate('effective_until', '>', $end);
                            });
                    });
                })->exists();

            if ($hasOutOfRangeTerms || $hasOutOfRangeEnrollments || $hasOutOfRangeExams
                || $hasOutOfRangeAttendance || $hasOutOfRangeTransfers || $hasOutOfRangeBehavior
                || $hasOutOfRangeTransport || $hasOutOfRangeLibraryLoans || $hasOutOfRangeTimetable) {
                throw ValidationException::withMessages([
                    'end_date' => 'لا يمكن تغيير حدود السنة الدراسية بما يجعل سجلاتها الأكاديمية أو الحضور أو النقل أو السلوك أو الإعارات أو الجداول الموجودة خارجها.',
                ]);
            }
        }

        return $validated;
    }

    public function validateTerm(array $data): array
    {
        $validated = Validator::make($data, [
            'id' => ['nullable', 'integer', 'exists:terms,id'],
            'academic_year_id' => ['required', 'integer', 'exists:academic_years,id'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
        ])->validate();

        $year = AcademicYear::findOrFail($validated['academic_year_id']);
        $start = date('Y-m-d', strtotime($validated['start_date']));
        $end = date('Y-m-d', strtotime($validated['end_date']));
        if ($start < $year->start_date->format('Y-m-d') || $end > $year->end_date->format('Y-m-d')) {
            throw ValidationException::withMessages([
                'start_date' => 'يجب أن يقع الفصل الدراسي بالكامل داخل حدود السنة الدراسية.',
            ]);
        }

        if (!empty($validated['id'])) {
            $termId = (int) $validated['id'];
            $hasOutOfRangeExams = DB::table('exams')->where('term_id', $termId)
                ->where(function ($query) use ($start, $end) {
                    $query->whereDate('exam_date', '<', $start)->orWhereDate('exam_date', '>', $end);
                })->exists();

            if ($hasOutOfRangeExams) {
                throw ValidationException::withMessages([
                    'end_date' => 'لا يمكن تعديل تاريخ الفصل الدراسي بما يجعل اختبارات مسجلة خارجه.',
                ]);
            }
        }

        return $validated;
    }

    /**
     * Validate timetable consistency and prevent overlapping active sessions.
     * The caller should run this inside the same database transaction as the save.
     */
    public function validateTimetableEntry(array $data, ?TimetableEntry $entry = null): array
    {
        $validated = Validator::make($data, [
            'teaching_assignment_id' => ['required', 'integer', 'exists:teaching_assignments,id'],
            'section_id' => ['required', 'integer', 'exists:sections,id'],
            'day_of_week' => ['required', 'integer', 'between:0,6'],
            'starts_at' => ['required', 'date_format:H:i'],
            'ends_at' => ['required', 'date_format:H:i', 'after:starts_at'],
            'room' => ['nullable', 'string', 'max:100'],
            'effective_from' => ['nullable', 'date'],
            'effective_until' => ['nullable', 'date', 'after_or_equal:effective_from'],
            'is_active' => ['sometimes', 'boolean'],
        ])->validate();

        $assignment = TeachingAssignment::with(['section', 'academicYear', 'teacher'])->findOrFail($validated['teaching_assignment_id']);
        $section = Section::with(['branch', 'schoolClass'])->findOrFail($validated['section_id']);
        $errors = [];

        if ((int) $assignment->section_id !== (int) $section->id) {
            $errors['section_id'] = 'الشعبة المحددة لا تطابق الشعبة الموجودة في تكليف التدريس.';
        }
        if ((int) $assignment->academic_year_id !== (int) $section->academic_year_id) {
            $errors['teaching_assignment_id'] = 'تكليف التدريس لا يتبع السنة الدراسية للشعبة.';
        }

        $teacher = $assignment->teacher;
        $branch = $section->branch;
        if (!$teacher || $teacher->employment_status !== 'active'
            || !$branch
            || (int) $teacher->institution_id !== (int) $branch->institution_id
            || (int) $teacher->branch_id !== (int) $section->branch_id) {
            $errors['teaching_assignment_id'] = 'يجب أن يكون المعلم موظفاً نشطاً في فرع الشعبة نفسه.';
        }
        if (!$branch || (int) $section->schoolClass?->institution_id !== (int) $branch->institution_id) {
            $errors['section_id'] = 'الشعبة والصف الدراسي يجب أن يتبعا المؤسسة نفسها.';
        }

        $academicYear = $assignment->academicYear;
        if ($academicYear) {
            if (!empty($validated['effective_from'])
                && ($validated['effective_from'] < $academicYear->start_date->format('Y-m-d')
                    || $validated['effective_from'] > $academicYear->end_date->format('Y-m-d'))) {
                $errors['effective_from'] = 'بداية صلاحية الجدول يجب أن تقع داخل السنة الدراسية.';
            }
            if (!empty($validated['effective_until'])
                && ($validated['effective_until'] < $academicYear->start_date->format('Y-m-d')
                    || $validated['effective_until'] > $academicYear->end_date->format('Y-m-d'))) {
                $errors['effective_until'] = 'نهاية صلاحية الجدول يجب أن تقع داخل السنة الدراسية.';
            }
        }

        if (($validated['is_active'] ?? true) && $errors === []) {
            $query = TimetableEntry::query()
                ->where('is_active', true)
                ->where('day_of_week', $validated['day_of_week'])
                ->whereTime('starts_at', '<', $validated['ends_at'])
                ->whereTime('ends_at', '>', $validated['starts_at']);

            if (!empty($validated['effective_until'])) {
                $query->where(function ($q) use ($validated) {
                    $q->whereNull('effective_from')
                        ->orWhere('effective_from', '<=', $validated['effective_until']);
                });
            }

            if (!empty($validated['effective_from'])) {
                $query->where(function ($q) use ($validated) {
                    $q->whereNull('effective_until')
                        ->orWhere('effective_until', '>=', $validated['effective_from']);
                });
            }

            if ($entry) {
                $query->where('id', '!=', $entry->getKey());
            }

            $conflicts = (clone $query)->with(['teachingAssignment', 'section'])->get();
            foreach ($conflicts as $conflict) {
                if ((int) $conflict->section_id === (int) $section->id) {
                    $errors['section_id'] = 'يوجد درس آخر متداخل زمنياً للشعبة نفسها.';
                    break;
                }

                $otherTeacherId = $conflict->teachingAssignment?->teacher_id;
                if ($otherTeacherId !== null && (int) $otherTeacherId === (int) $assignment->teacher_id) {
                    $errors['teaching_assignment_id'] = 'يوجد تكليف آخر للمعلم نفسه في وقت متداخل.';
                    break;
                }

                if (!empty($validated['room']) && $conflict->room === $validated['room']) {
                    $otherBranchId = $conflict->section?->branch_id;
                    if ((int) $otherBranchId === (int) $section->branch_id) {
                        $errors['room'] = 'القاعـة مستخدمة في درس آخر خلال الوقت نفسه.';
                        break;
                    }
                }
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $validated;
    }
}
