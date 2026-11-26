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
                'description' => 'إدارة المؤسسة التعليمية ومتابعة أدائها.',
                'permissions' => [
                    'branches.manage', 'users.manage', 'roles.manage',
                    'students.view', 'students.create', 'students.update',
                    'guardians.manage', 'enrollments.manage',
                    'attendance.view', 'attendance.record', 'attendance.update',
                    'timetable.view', 'timetable.manage', 'exams.manage',
                    'grades.view', 'grades.record', 'grades.update',
                    'risk.view', 'risk.assess', 'risk.review',
                    'alerts.view', 'alerts.acknowledge', 'alerts.assign', 'alerts.resolve',
                    'reports.academic.view', 'settings.manage',
                ],
            ],
            'branch_manager' => [
                'name' => 'مدير الفرع',
                'scope' => 'branch',
                'description' => 'إدارة العمليات التعليمية ضمن الفرع المحدد.',
                'permissions' => [
                    'students.view', 'students.create', 'students.update',
                    'guardians.manage', 'enrollments.manage',
                    'attendance.view', 'attendance.record', 'attendance.update',
                    'timetable.view', 'timetable.manage', 'exams.manage',
                    'grades.view', 'grades.record', 'grades.update',
                    'risk.view', 'risk.review',
                    'alerts.view', 'alerts.acknowledge', 'alerts.assign', 'alerts.resolve',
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
                ],
            ],
            'student_counselor' => [
                'name' => 'المرشد الطلابي',
                'scope' => 'branch',
                'description' => 'متابعة حالات الطلاب والتدخلات والإحالات.',
                'permissions' => [
                    'students.view', 'attendance.view', 'risk.view', 'risk.review',
                    'alerts.view', 'alerts.acknowledge', 'alerts.assign', 'alerts.resolve',
                    'reports.academic.view',
                ],
            ],
            'parent' => [
                'name' => 'ولي الأمر',
                'scope' => 'institution',
                'description' => 'متابعة أبنائه والتنبيهات الموجهة إليه وفق نطاق الربط.',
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
