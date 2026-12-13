# AI School Edition — Database ERD

This document describes the schema on `feature/parent-mobile-app-foundation`, including the proposed parent mobile notification database foundation in PR #58. The two new tables are pending review and merge; until then, `master` remains at the previously approved 37-table application schema.

It is the implementation reference for database work; it intentionally excludes Laravel's cache,
queue, session, and password-reset infrastructure tables from the domain diagrams.

## 1. Tenant, identity, and student registration

```mermaid
erDiagram
    INSTITUTIONS ||--o{ BRANCHES : has
    INSTITUTIONS ||--o{ ACADEMIC_YEARS : owns
    INSTITUTIONS ||--o{ SUBJECTS : defines
    INSTITUTIONS ||--o{ CLASSES : defines
    INSTITUTIONS ||--o{ STUDENTS : registers
    INSTITUTIONS ||--o{ GUARDIANS : registers

    BRANCHES ||--o{ STUDENTS : contains
    BRANCHES ||--o{ SECTIONS : contains
    BRANCHES ||--o{ STAFF : employs

    USERS ||--o{ USER_ROLES : receives
    USERS ||--o{ GUARDIANS : account
    USERS ||--o| STAFF : account
    USERS ||--o{ STUDENTS : student_account
    ROLES ||--o{ USER_ROLES : assigned
    ROLES ||--o{ ROLE_PERMISSIONS : grants
    PERMISSIONS ||--o{ ROLE_PERMISSIONS : included

    STUDENTS ||--o{ GUARDIAN_STUDENT : linked
    GUARDIANS ||--o{ GUARDIAN_STUDENT : linked

    STUDENTS ||--o{ ENROLLMENTS : has
    SECTIONS ||--o{ ENROLLMENTS : hosts
    ACADEMIC_YEARS ||--o{ ENROLLMENTS : groups

    INSTITUTIONS {
        bigint id PK
        string name
        string code UK
        string status
    }
    BRANCHES {
        bigint id PK
        bigint institution_id FK
        string name
        string code
    }
    USERS {
        bigint id PK
        string name
        string email UK
    }
    ROLES {
        bigint id PK
        string name
        string scope
    }
    PERMISSIONS {
        bigint id PK
        string name UK
    }
    USER_ROLES {
        bigint id PK
        bigint user_id FK
        bigint role_id FK
        bigint institution_id FK
        bigint branch_id FK
    }
    STUDENTS {
        bigint id PK
        bigint user_id FK
        bigint institution_id FK
        bigint branch_id FK
        string student_no
        string full_name
    }
    GUARDIANS {
        bigint id PK
        bigint institution_id FK
        bigint user_id FK
        string national_id
    }
    GUARDIAN_STUDENT {
        bigint student_id FK
        bigint guardian_id FK
        boolean is_primary
        boolean can_receive_notifications
    }
    ACADEMIC_YEARS {
        bigint id PK
        bigint institution_id FK
        date start_date
        date end_date
        boolean is_current
        string status
    }
    CLASSES {
        bigint id PK
        bigint institution_id FK
        string name
    }
    SECTIONS {
        bigint id PK
        bigint institution_id FK
        bigint branch_id FK
        bigint class_id FK
        bigint academic_year_id FK
        unsignedSmallInteger capacity
    }
    ENROLLMENTS {
        bigint id PK
        bigint student_id FK
        bigint section_id FK
        bigint academic_year_id FK
        date enrollment_date
        string status
    }
```

## 2. Academic delivery and assessment

```mermaid
erDiagram
    ACADEMIC_YEARS ||--o{ TERMS : contains
    ACADEMIC_YEARS ||--o{ SECTIONS : schedules
    CLASSES ||--o{ SECTIONS : groups
    SECTIONS ||--o{ TEACHING_ASSIGNMENTS : assigned
    STAFF ||--o| TEACHER_PROFILES : profile
    STAFF ||--o{ TEACHING_ASSIGNMENTS : teaches
    SUBJECTS ||--o{ TEACHING_ASSIGNMENTS : taught
    ACADEMIC_YEARS ||--o{ TEACHING_ASSIGNMENTS : scopes
    TEACHING_ASSIGNMENTS ||--o{ TIMETABLE_ENTRIES : schedules
    SECTIONS ||--o{ TIMETABLE_ENTRIES : timetable
    SECTIONS ||--o{ EXAMS : hosts
    SUBJECTS ||--o{ EXAMS : assesses
    ACADEMIC_YEARS ||--o{ EXAMS : scopes
    TERMS ||--o{ EXAMS : scopes
    ENROLLMENTS ||--o{ ENROLLMENT_TRANSFERS : history
    SECTIONS ||--o{ ENROLLMENT_TRANSFERS : from_or_to
    ENROLLMENTS ||--o{ ATTENDANCE_RECORDS : attendance
    ENROLLMENTS ||--o{ GRADES : receives
    EXAMS ||--o{ GRADES : produces

    TERMS {
        bigint id PK
        bigint academic_year_id FK
        unsignedTinyInteger term_number
        date start_date
        date end_date
        boolean is_current
        string status
    }
    STAFF {
        bigint id PK
        bigint institution_id FK
        bigint branch_id FK
        bigint user_id FK
        string employment_status
    }
    TEACHER_PROFILES {
        bigint staff_id PK,FK
        string qualification
    }
    TEACHING_ASSIGNMENTS {
        bigint id PK
        bigint teacher_id FK
        bigint subject_id FK
        bigint section_id FK
        bigint academic_year_id FK
    }
    TIMETABLE_ENTRIES {
        bigint id PK
        bigint teaching_assignment_id FK
        bigint section_id FK
        unsignedTinyInteger day_of_week
        time starts_at
        time ends_at
        date effective_from
        date effective_until
        boolean is_active
    }
    ENROLLMENT_TRANSFERS {
        bigint id PK
        bigint enrollment_id FK
        bigint from_section_id FK
        bigint to_section_id FK
        date transfer_date
    }
    ATTENDANCE_RECORDS {
        bigint id PK
        bigint enrollment_id FK
        date attendance_date
        string status
        time check_in
        time check_out
    }
    EXAMS {
        bigint id PK
        bigint institution_id FK
        bigint section_id FK
        bigint subject_id FK
        bigint academic_year_id FK
        bigint term_id FK
        date exam_date
        decimal total_marks
        decimal passing_marks
    }
    GRADES {
        bigint id PK
        bigint exam_id FK
        bigint enrollment_id FK
        bigint section_id FK
        bigint academic_year_id FK
        decimal marks_obtained
    }
```

## 3. Student support, risk, alerts, and notifications

```mermaid
erDiagram
    STUDENTS ||--o{ STUDENT_RISK_ASSESSMENTS : assessed
    ENROLLMENTS ||--o{ STUDENT_RISK_ASSESSMENTS : scoped
    STUDENTS ||--o{ STUDENT_ALERTS : receives
    ENROLLMENTS ||--o{ STUDENT_ALERTS : scoped
    STUDENT_RISK_ASSESSMENTS ||--o{ STUDENT_ALERTS : triggers
    STUDENT_ALERTS ||--o{ STUDENT_ALERT_EVENTS : records
    STUDENT_ALERTS ||--o{ STUDENT_INTERVENTIONS : addressed_by
    STUDENTS ||--o{ STUDENT_INTERVENTIONS : receives
    ENROLLMENTS ||--o{ STUDENT_INTERVENTIONS : scoped
    STUDENT_RISK_ASSESSMENTS ||--o{ STUDENT_INTERVENTIONS : informs
    STUDENTS ||--o{ STUDENT_BEHAVIOR_RECORDS : observed
    ENROLLMENTS o|--o{ STUDENT_BEHAVIOR_RECORDS : optionally_scoped
    USERS ||--o{ NOTIFICATIONS : receives
    USERS ||--o{ USER_DEVICE_TOKENS : registers
    NOTIFICATIONS ||--o{ NOTIFICATION_DELIVERIES : delivery_attempts
    USER_DEVICE_TOKENS ||--o{ NOTIFICATION_DELIVERIES : target_device
    USERS ||--o{ AUDIT_LOGS : performs

    STUDENT_RISK_ASSESSMENTS {
        bigint id PK
        bigint student_id FK
        bigint enrollment_id FK
        unsignedTinyInteger risk_score
        string risk_level
        decimal confidence_score
        date period_start
        date period_end
        json indicators
        timestamp assessed_at
        bigint reviewed_by FK
    }
    STUDENT_ALERTS {
        bigint id PK
        bigint student_id FK
        bigint enrollment_id FK
        bigint risk_assessment_id FK
        bigint recipient_user_id FK
        bigint assigned_to FK
        string category
        string severity
        string status
        string dedupe_key UK
    }
    STUDENT_ALERT_EVENTS {
        bigint id PK
        bigint alert_id FK
        bigint actor_user_id FK
        string event_type
        json metadata
    }
    STUDENT_INTERVENTIONS {
        bigint id PK
        bigint student_id FK
        bigint enrollment_id FK
        bigint risk_assessment_id FK
        bigint alert_id FK
        string intervention_type
        string status
        bigint assigned_to FK
        bigint created_by FK
        datetime due_at
        datetime completed_at
    }
    STUDENT_BEHAVIOR_RECORDS {
        bigint id PK
        bigint student_id FK
        bigint enrollment_id FK
        string category
        string severity
        timestamp observed_at
        bigint recorded_by FK
    }
    NOTIFICATIONS {
        string id PK
        string notifiable_type
        bigint notifiable_id
        timestamp read_at
    }
    USER_DEVICE_TOKENS {
        bigint id PK
        bigint user_id FK
        string platform
        text token_encrypted
        char token_hash UK
        string device_name
        timestamp last_seen_at
        timestamp revoked_at
    }
    NOTIFICATION_DELIVERIES {
        bigint id PK
        uuid notification_id FK
        bigint recipient_user_id FK
        bigint user_device_token_id FK
        string provider
        string status
        unsignedSmallInteger attempts
        string provider_message_id
        string failure_code
        text failure_message
        timestamp sent_at
    }
    AUDIT_LOGS {
        bigint id PK
        bigint actor_user_id FK
        string event
        bigint institution_id FK
        bigint branch_id FK
        string auditable_type
        bigint auditable_id
        timestamp occurred_at
    }
```

## 4. Transport and library

```mermaid
erDiagram
    BRANCHES ||--o{ TRANSPORT_ROUTES : operates
    BRANCHES ||--o{ TRANSPORT_VEHICLES : owns
    STAFF o|--o{ TRANSPORT_VEHICLES : drives
    TRANSPORT_ROUTES ||--o{ TRANSPORT_ROUTE_STOPS : includes
    ENROLLMENTS ||--o{ STUDENT_TRANSPORT_ASSIGNMENTS : assigned
    TRANSPORT_ROUTES ||--o{ STUDENT_TRANSPORT_ASSIGNMENTS : serves
    TRANSPORT_VEHICLES o|--o{ STUDENT_TRANSPORT_ASSIGNMENTS : uses
    TRANSPORT_ROUTE_STOPS o|--o{ STUDENT_TRANSPORT_ASSIGNMENTS : boards_at

    INSTITUTIONS ||--o{ LIBRARY_BOOKS : catalogs
    LIBRARY_BOOKS ||--o{ LIBRARY_BOOK_COPIES : has
    BRANCHES ||--o{ LIBRARY_BOOK_COPIES : stores
    ENROLLMENTS ||--o{ LIBRARY_LOANS : borrows
    LIBRARY_BOOK_COPIES ||--o{ LIBRARY_LOANS : loan_history

    TRANSPORT_ROUTES {
        bigint id PK
        bigint institution_id FK
        bigint branch_id FK
        string code
        string direction
        boolean is_active
    }
    TRANSPORT_VEHICLES {
        bigint id PK
        bigint institution_id FK
        bigint branch_id FK
        bigint driver_id FK
        string plate_number
        unsignedSmallInteger capacity
        string status
    }
    TRANSPORT_ROUTE_STOPS {
        bigint id PK
        bigint route_id FK
        bigint branch_id FK
        unsignedSmallInteger sequence
    }
    STUDENT_TRANSPORT_ASSIGNMENTS {
        bigint id PK
        bigint enrollment_id FK
        bigint branch_id FK
        bigint academic_year_id FK
        bigint route_id FK
        bigint vehicle_id FK
        bigint stop_id FK
        date start_date
        date end_date
        string status
    }
    LIBRARY_BOOKS {
        bigint id PK
        bigint institution_id FK
        string isbn
        string title
    }
    LIBRARY_BOOK_COPIES {
        bigint id PK
        bigint institution_id FK
        bigint branch_id FK
        bigint book_id FK
        string barcode
        string status
    }
    LIBRARY_LOANS {
        bigint id PK
        bigint enrollment_id FK
        bigint branch_id FK
        bigint academic_year_id FK
        bigint copy_id FK
        date loan_date
        date due_date
        date returned_at
        string status
    }
```

## Enforced integrity rules

The migrations and model hooks currently enforce these core rules:

- Branches, sections, staff, students, assignments, transport, and library records are constrained to matching institution/branch scopes through composite foreign keys. Teaching assignments must also use the same academic year as their section.
- A student has at most one enrollment per academic year. A student profile may be linked to one user account per institution; deleting the user account preserves the student and nulls the account reference. The same user may have student profiles in different institutions. The `student` role is institution-scoped and access is restricted to the linked profile.
- The seeded role catalogue includes platform/institution/branch administration, academic supervision, teachers, counselors, administrative staff, transport officers, library officers, students, and parents, with module-specific permissions.
- A student has at most one primary guardian.
- A school has at most one current academic year; an academic year has at most one current term.
- Student alerts, risk assessments, interventions, transport assignments, and library loans cannot be deleted through direct SQL; Eloquent deletion guards remain in place. Student alert events are immutable and append-only: Eloquent guards and SQLite/MySQL triggers prevent updating or deleting events. Intervention and transport records use lifecycle/status changes rather than deletion.
- Student risk assessments enforce `risk_score` and `confidence_score` within 0–100 and require `period_start` not to exceed `period_end`; SQLite and MySQL/MariaDB triggers protect both inserts and updates.
- Exams require a positive `total_marks` and `passing_marks` between zero and the total; grades must remain between zero and their linked exam total; attendance `check_out` cannot precede `check_in`. SQLite and MySQL/MariaDB triggers enforce these rules on inserts and updates.
- Audit logs are append-only: Eloquent guards and SQLite/MySQL triggers prevent updating or deleting audit records; corrections must be recorded as new audit events.
- Attendance and grade rows cannot be deleted through Eloquent or direct SQL; correct mistakes by updating the existing academic record rather than removing its history.
- Library loan identity is immutable after creation (student enrollment, branch, academic year, copy, and loan date): Eloquent guards and SQLite/MySQL triggers prevent reassignment; due date, return date, and lifecycle status may still be updated.
- A physical library copy cannot be reassigned to a different book once any loan history exists; Eloquent validation and SQLite/MySQL triggers preserve the book-to-copy relationship used by historical loans.
- A grade is tied to the exam's section and year, and the student's enrollment must have covered that section on the exam date. Once grades exist, an exam's institution, section, subject, year, term, and date cannot be changed; its total marks cannot be reduced below an existing grade. Transfers are date-ordered; two transfers for the same enrollment cannot share a date. Transfer history is immutable at both the Eloquent and database-trigger levels because it is required to reconstruct historical section membership. Creating a transfer through Eloquent updates the enrollment's current section in the same transaction, with enrollment and section locks. Grade writes lock the old/new exam and enrollment rows in a stable order, and exam updates lock the exam row, serializing grade writes with exam edits and enrollment transfers.
- Academic-year and term date ranges are validated when saved. Existing terms, enrollments, exams, attendance, transfers, enrollment-linked behavior, transport assignments, library loan dates, and timetable effective periods prevent shrinking a year around them; existing exams prevent shrinking their term around them. Exams must fall inside both ranges.
- Attendance and enrollment-linked behavior observations must fall within the enrollment's academic-year period; both are rejected when dated before the student's enrollment. Attendance also cannot have check-out earlier than check-in.
- Enrollment transfers must fall within the academic-year period, occur after enrollment, and use strictly increasing dates; two transfers for the same enrollment cannot share a date.
- A student cannot have more than one active transport assignment for an enrollment. Active assignments require an active enrollment, route, valid stop, and an in-year date range; an enrollment cannot be completed or withdrawn until its active transport assignments are inactivated; when a vehicle is assigned (the schema allows it to be null), it must be active and have available capacity. Both active and inactive assignment history must use dates within the academic year. Vehicle capacity cannot be reduced below active assignments, and a route or vehicle cannot be deactivated while active assignments remain. An active vehicle's assigned driver must be active; staff cannot be deactivated or soft-deleted while active timetable entries or vehicles remain. Database triggers and Eloquent guards block deletion of transport assignment history; mark old assignments inactive instead. Transport assignment identity (enrollment, branch, year, route, vehicle, stop, and start date) is immutable after creation at both the Eloquent and database-trigger levels; change the lifecycle status/end date or create a new assignment instead.
- A physical library copy cannot have more than one active loan. New borrowed loans require an active enrollment; existing loans may still be returned after enrollment completion. Loan dates must fall within the enrollment's academic year and cannot precede enrollment. Loan writes lock the copy and synchronize its state with borrowed/returned/lost loans; lost or damaged copies cannot be borrowed. Database triggers and Eloquent guards block deletion of loan history; transition the loan to returned or lost instead.
- Active enrollments are checked against section capacity while the section row is locked; section capacity changes use the same lock and cannot be reduced below active enrollment count. Transfers also lock their source and target sections.
- Timetable writes lock the branch and teacher before checking overlaps, serializing competing writes. Only active entries with intersecting effective dates conflict.
- Timetable history may reuse a weekly slot after the earlier entry is inactive or outside its effective period.

## Rules intentionally handled by application services

Some protections are enforced in the application layer and are not expressed as ordinary foreign keys or database cross-table constraints:

- Role-scope consistency is validated by the custom Eloquent pivot and SQLite/MySQL triggers on direct `user_roles` inserts/updates. A role's scope cannot be changed if existing assignments would become invalid; the composite branch foreign key also ensures branch/institution consistency.
- Student interventions require the dedicated `interventions.view` permission to view and `interventions.manage` to create/update/manage. A parent or student having `risk.view` alone cannot view internal intervention records.
- Audit old/new JSON payloads recursively redact credentials and personal identifiers such as email, phone, national ID, address, and birth date.

These responsibilities must continue to be enforced through the approved application services whenever the corresponding write operations are exposed in the UI/API. Model hooks and custom pivots protect individual Eloquent model and pivot writes, including history deletion guards and audit-payload redaction. Direct SQL and bulk query-builder operations (such as `DB::table(...)->update()` or `Model::query()->delete()`) bypass model events and must be limited to migrations and controlled maintenance.

## Data-model decisions

- Attendance is stored against the enrollment, not a separate section column. A section-specific historical report derives the student's section from the dated transfer history.
- Behavior observations may be linked to an enrollment or recorded as general student observations. Enrollment-linked observations are date-validated against the enrollment and its academic year; the risk assessment currently uses enrollment-linked observations only.
- Soft-deleting a guardian does not physically remove guardian-student pivot history. Database triggers clear the primary flag and notification permission on those links, allowing a replacement primary guardian while preserving the historical relationship; access queries must continue to respect the guardian's active/deleted state.
- **PR #58 (pending):** `USER_DEVICE_TOKENS` stores encrypted push-provider tokens for authenticated users, with a unique SHA-256 token hash and revocation timestamp. `NOTIFICATION_DELIVERIES` records provider delivery attempts for an existing database notification/device pair. These tables provide persistence only; they do not implement API authentication, Firebase delivery, retries, or a mobile application. Delivery references to a notification, recipient, and device are independently nullable with `ON DELETE SET NULL`, so deleting a notification or device registration preserves the delivery row and does not erase the recipient identity unless the recipient account itself is deleted. `User::notifications()` explicitly uses the custom `App\\Models\\DatabaseNotification` model. `NotificationDelivery` validates that the device belongs to `recipient_user_id` and that the polymorphic notification belongs to that same user before saving. These cross-record checks are enforced both by Eloquent validation and by SQLite/MySQL triggers on delivery inserts and updates. A separate database trigger also makes device ownership immutable after registration, including direct SQL and bulk query-builder updates. The triggers allow foreign-key `ON DELETE SET NULL` actions to preserve delivery history. A user-delete trigger clears the delivery's notification, recipient, and device references before account/device cascades run, while retaining the delivery ledger row. Direct attempts to clear a live recipient are rejected. The device-token model computes the token hash on the server and does not mass-assign the hash.

## Verification

GitHub Actions verifies the schema and test suite on SQLite and MariaDB 10.4. It also performs both recent-migration rollback/reapply and a complete migration reset/reapply on both database engines.
