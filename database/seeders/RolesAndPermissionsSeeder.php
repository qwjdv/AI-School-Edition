<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RolesAndPermissionsSeeder extends Seeder
{
    /**
     * Create the initial role and permission catalogue.
     *
     * This seeder is safe to run more than once. It does not create users
     * or assign privileged roles to existing accounts.
     */
    public function run(): void
    {
        $permissions = [
            'institution.manage' => ['إدارة المؤسسة', 'institutions'],
            'branches.manage' => ['إدارة الفروع', 'institutions'],
            'users.manage' => ['إدارة المستخدمين', 'access'],
            'roles.manage' => ['إدارة الأدوار والصلاحيات', 'access'],
            'students.view' => ['عرض الطلاب', 'students'],
            'students.create' => ['إضافة الطلاب', 'students'],
            'students.update' => ['تعديل بيانات الطلاب', 'students'],
            'guardians.manage' => ['إدارة أولياء الأمور', 'students'],
            'enrollments.manage' => ['إدارة تسجيل الطلاب', 'academic'],
            'attendance.view' => ['عرض الحضور والغياب', 'attendance'],
            'attendance.record' => ['تسجيل الحضور والغياب', 'attendance'],
            'attendance.update' => ['تعديل سجلات الحضور', 'attendance'],
            'timetable.view' => ['عرض الجدول الدراسي', 'academic'],
            'timetable.manage' => ['إدارة الجدول الدراسي', 'academic'],
            'exams.manage' => ['إدارة الاختبارات', 'assessment'],
            'grades.view' => ['عرض الدرجات', 'assessment'],
            'grades.record' => ['إدخال الدرجات', 'assessment'],
            'grades.update' => ['تعديل الدرجات', 'assessment'],
            'risk.view' => ['عرض تقييمات التعثر', 'student_success'],
            'risk.assess' => ['تشغيل تقييم التعثر', 'student_success'],
            'risk.review' => ['مراجعة تقييمات التعثر', 'student_success'],
            'alerts.view' => ['عرض تنبيهات الطلاب', 'student_success'],
            'alerts.acknowledge' => ['الإقرار باستلام التنبيه', 'student_success'],
            'alerts.assign' => ['إسناد التنبيهات للموظفين', 'student_success'],
            'alerts.resolve' => ['معالجة وإغلاق التنبيهات', 'student_success'],
            'behavior.view' => ['عرض سجلات السلوك', 'student_success'],
            'behavior.record' => ['تسجيل ملاحظات السلوك', 'student_success'],
            'behavior.update' => ['تعديل سجلات السلوك', 'student_success'],
            'interventions.view' => ['عرض التدخلات الطلابية', 'student_success'],
            'interventions.manage' => ['إدارة التدخلات الطلابية', 'student_success'],
            'transport.view' => ['عرض النقل المدرسي', 'transport'],
            'transport.manage' => ['إدارة المسارات والمركبات', 'transport'],
            'transport.assign' => ['إسناد الطلاب إلى النقل', 'transport'],
            'library.view' => ['عرض المكتبة', 'library'],
            'library.manage' => ['إدارة الكتب والنسخ', 'library'],
            'library.loans.manage' => ['إدارة إعارة الكتب', 'library'],
            'reports.academic.view' => ['عرض التقارير الأكاديمية', 'reports'],
            'settings.manage' => ['إدارة إعدادات المؤسسة', 'settings'],
        ];

        $permissionIds = [];

        foreach ($permissions as $slug => [$name, $module]) {
            $permission = Permission::updateOrCreate(
                ['slug' => $slug],
                [
                    'name' => $name,
                    'module' => $module,
                    'description' => null,
                ]
            );

            $permissionIds[$slug] = $permission->id;
        }

        $roles = [
            'platform_admin' => [
                'name' => 'مدير المنصة',
                'scope' => 'platform',
                'description' => 'إدارة المنصة ومؤسساتها وإعداداتها العامة.',
                'permissions' => array_keys($permissions),
            ],
            'institution_admin' => [
                'name' => 'مدير المؤسسة',
                'scope' => 'institution',
                'description' => 'إدارة المؤسسة التعليمية ومتابعة جميع وحداتها.',
                'permissions' => array_keys($permissions),
            ],
            'branch_manager' => [
                'name' => 'مدير الفرع',
                'scope' => 'branch',
                'description' => 'إدارة العمليات التعليمية والخدمية ضمن الفرع المحدد.',
                'permissions' => [
                    'students.view', 'students.create', 'students.update',
                    'guardians.manage', 'enrollments.manage',
                    'attendance.view', 'attendance.record', 'attendance.update',
                    'timetable.view', 'timetable.manage', 'exams.manage',
                    'grades.view', 'grades.record', 'grades.update',
                    'risk.view', 'risk.assess', 'risk.review',
                    'alerts.view', 'alerts.acknowledge', 'alerts.assign', 'alerts.resolve',
                    'behavior.view', 'behavior.record', 'behavior.update',
                    'interventions.view', 'interventions.manage',
                    'transport.view', 'transport.manage', 'transport.assign',
                    'library.view', 'library.manage', 'library.loans.manage',
                    'reports.academic.view',
                ],
            ],
            'academic_supervisor' => [
                'name' => 'المشرف الأكاديمي',
                'scope' => 'institution',
                'description' => 'الإشراف على الأداء الأكاديمي والتعثر والتدخل المبكر.',
                'permissions' => [
                    'students.view', 'attendance.view', 'timetable.view',
                    'exams.manage', 'grades.view', 'grades.record', 'grades.update',
                    'risk.view', 'risk.assess', 'risk.review',
                    'alerts.view', 'alerts.acknowledge', 'alerts.assign', 'alerts.resolve',
                    'behavior.view', 'interventions.view', 'interventions.manage',
                    'reports.academic.view',
                ],
            ],
            'teacher' => [
                'name' => 'المعلم',
                'scope' => 'branch',
                'description' => 'متابعة طلاب الشعب المسندة إليه وتسجيل بياناتهم التعليمية.',
                'permissions' => [
                    'students.view', 'attendance.view', 'attendance.record',
                    'timetable.view', 'grades.view', 'grades.record',
                    'risk.view', 'alerts.view', 'alerts.acknowledge',
                    'behavior.view', 'behavior.record', 'interventions.view',
                ],
            ],
            'student_counselor' => [
                'name' => 'المرشد الطلابي',
                'scope' => 'branch',
                'description' => 'متابعة حالات الطلاب والسلوك والتدخلات والإحالات.',
                'permissions' => [
                    'students.view', 'attendance.view', 'risk.view', 'risk.review',
                    'alerts.view', 'alerts.acknowledge', 'alerts.assign', 'alerts.resolve',
                    'behavior.view', 'behavior.record', 'behavior.update',
                    'interventions.view', 'interventions.manage',
                    'reports.academic.view',
                ],
            ],
            'admin_staff' => [
                'name' => 'الموظف الإداري',
                'scope' => 'branch',
                'description' => 'تنفيذ الأعمال الإدارية وسجلات الطلاب ضمن الفرع.',
                'permissions' => [
                    'students.view', 'students.create', 'students.update',
                    'guardians.manage', 'enrollments.manage',
                    'attendance.view', 'attendance.record', 'attendance.update',
                    'reports.academic.view',
                ],
            ],
            'transport_officer' => [
                'name' => 'مسؤول النقل',
                'scope' => 'branch',
                'description' => 'إدارة مسارات ومركبات النقل وتكليفات الطلاب ضمن الفرع.',
                'permissions' => [
                    'students.view', 'transport.view', 'transport.manage', 'transport.assign',
                ],
            ],
            'library_officer' => [
                'name' => 'مسؤول المكتبة',
                'scope' => 'branch',
                'description' => 'إدارة الكتب والنسخ وعمليات الإعارة ضمن الفرع.',
                'permissions' => [
                    'students.view', 'library.view', 'library.manage', 'library.loans.manage',
                ],
            ],
            'student' => [
                'name' => 'الطالب',
                'scope' => 'institution',
                'description' => 'الوصول إلى سجل الطالب المرتبط بحسابه فقط.',
                'permissions' => [
                    'students.view', 'attendance.view', 'timetable.view',
                    'grades.view', 'risk.view', 'alerts.view', 'alerts.acknowledge',
                ],
            ],
            'parent' => [
                'name' => 'ولي الأمر',
                'scope' => 'institution',
                'description' => 'متابعة الأبناء والتنبيهات وفق روابط ولي الأمر المعتمدة.',
                'permissions' => [
                    'students.view', 'attendance.view', 'grades.view',
                    'risk.view', 'alerts.view', 'alerts.acknowledge',
                ],
            ],
        ];

        foreach ($roles as $slug => $definition) {
            $role = Role::updateOrCreate(
                ['slug' => $slug],
                [
                    'name' => $definition['name'],
                    'scope' => $definition['scope'],
                    'description' => $definition['description'],
                    'is_active' => true,
                ]
            );

            $role->permissions()->sync(
                collect($definition['permissions'])
                    ->map(fn (string $permissionSlug) => $permissionIds[$permissionSlug])
                    ->all()
            );
        }
    }
}
