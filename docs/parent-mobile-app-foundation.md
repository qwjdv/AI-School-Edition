# Parent Mobile App — Database Foundation

## Scope of this change

This change prepares the existing Laravel application and database for a future parent mobile application. It does not implement the mobile application, API authentication, or Firebase Cloud Messaging transport.

## Existing capabilities verified in the repository

- `guardians.user_id` links a guardian profile to the existing `users` account.
- `guardian_student` links guardians to students and stores `relationship`, `is_primary`, and `can_receive_notifications`.
- `guardian_student.institution_id` and its composite foreign keys enforce that the guardian and student belong to the same institution.
- `notifications` is Laravel's UUID-based polymorphic database notification table.
- `StudentAlertAutomationService` already finds linked guardians, filters by `can_receive_notifications`, and sends `StudentAlertNotification` after the database transaction commits.
- `StudentAlertNotification` currently uses the database channel only.
- The repository currently has web routes only; `bootstrap/app.php` does not register an API route file.
- `composer.json` does not currently require Laravel Sanctum or an FCM package.

## Added database foundation

### user_device_tokens

Stores push-capable devices registered by an authenticated user. It is user-scoped rather than guardian-profile-scoped because one login can be associated with guardian profiles in more than one institution.

- The raw provider token is encrypted by the Eloquent model.
- `token_hash` stores a SHA-256 digest for global uniqueness without indexing the raw token.
- `revoked_at` disables a device without deleting its registration history.
- Multiple devices per user are supported.

### notification_deliveries

Tracks the delivery attempt for a database notification to a particular registered device.

- Each row references an existing Laravel database notification, its recipient user, and optionally a device registration. The `User::notifications()` relationship uses the project's custom `DatabaseNotification` model so delivery relationships are available.
- Independent foreign keys preserve the recipient reference when a device registration is deleted. The `NotificationDelivery` model validates before save that the selected device belongs to `recipient_user_id` and that the polymorphic database notification belongs to the same user. SQLite and MySQL/MariaDB triggers enforce the same ownership rules on direct inserts and updates, and prevent changing a device registration's owner outside Eloquent as well.
- A unique notification/device pair prevents duplicate delivery rows.
- The notification, recipient, and device references each use `nullOnDelete`. Deleting an inbox item or device preserves the delivery row and recipient identity. Before a recipient account is deleted, a database trigger clears its notification, recipient, and device references together; the delivery ledger itself remains intact without retaining orphaned account or inbox references. The cleanup runs before the account's cascading device deletion so the integrity triggers do not block legitimate foreign-key cleanup. Deleting a user also cascades deletion of that user's registered devices.
- Status, attempts, provider message identifier, failure code/message, and sent time are retained.
- This table is a delivery ledger; it does not send push notifications by itself.

## Security and implementation rules for the future API

1. A parent can access a student only through the authenticated user's guardian profile and the `guardian_student` relationship.
2. Every student API request must authorize the requested student; a client-supplied student ID is never sufficient.
3. Enforce institution and branch scope using the existing relationships and access services.
4. Register a device only for the authenticated user; never accept an arbitrary `user_id` from the client.
5. Compute `token_hash` server-side from the raw provider token. Never log or expose the raw token.
6. Before sending a guardian notification, require an active guardian/student relationship with `can_receive_notifications = true`.
7. Do not send student grades, behavior notes, or risk details in push payloads. Push content should be minimal and direct the parent to the authenticated app.
8. Keep the existing database notification as the in-app inbox record; push delivery is an additional transport.
9. Delivery status must be updated by a server-side provider integration. A successful provider response means accepted by the provider, not necessarily displayed to the user.

## Not included yet

- Parent API routes/controllers and Sanctum authentication.
- Flutter application.
- Firebase project configuration, credentials, and FCM transport channel.
- Notification preference UI.
- Automated delivery worker and retry policy.

These belong in a later application/API integration change after this database foundation is reviewed and tested.
