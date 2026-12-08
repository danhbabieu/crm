# Phone and Device Identity Implementation Plan

> **For agentic workers:** Use the existing worktree and apply tasks in order; no branch switch or commit is requested.

**Goal:** Make phone identity permanent and unique, make device replacement repeatable but single-active, and ensure enrollment approval can complete into a usable passkey login.

**Architecture:** Preserve the current Laravel + React + passkey design. Align frontend/API contracts, serialize pending requests, enforce phone immutability, consolidate device activation in `DeviceApprovalService`, and migrate live duplicate devices without deleting history.

**Tech Stack:** Laravel 13, MariaDB production, React/TypeScript, WebAuthn/passkeys, PHPUnit.

**Spec:** `docs/superpowers/specs/2026-12-01-phone-device-identity.md`

## Global Constraints

- One canonical normalized phone identifies at most one account and cannot be changed after assignment.
- Every account has zero or one `ACTIVE` approved device; revoked device/passkey history remains.
- Owner approval does not revoke the prior device until a new enrollment passkey succeeds.
- No database credentials, passkey material, or raw phone values are written to Git or logs.
- Preserve unrelated changes in the shared working tree and production-specific app/data.

## Review Focus

- Phone normalization aliases — equal phone forms resolve to the same account and the unique DB key rejects races.
- Phone reassignment — an assigned identity cannot be changed or transferred through the ordinary phone edit endpoint.
- Two concurrent/unrelated browser requests for one phone/account — only one stays actionable.
- Active-device change during approval — stale expected device IDs conflict without revoking the current device.
- Multiple replacement cycles including Owner — exactly one active device remains and history/audit is retained.
- Failed/expired passkey ceremony — old active device stays usable; enrollment is retryable in the originating browser.

### Task 1: Phone identity and request uniqueness

**Files:** `backend/app/Http/Controllers/Api/UserController.php`, `backend/app/Http/Controllers/MemberEnrollmentController.php`, feature tests for member access/enrollment.

- [ ] Add tests for one-time phone assignment, normalized same-number idempotence, refusal to change a set number, and a second browser's duplicate active enrollment.
- [ ] Run the focused tests and confirm the new cases fail before code changes.
- [ ] Make phone assignment one-time, expose clear conflicts, and reject a second unexpired pending/approved enrollment for the same normalized phone while holding the admission mutex.
- [ ] Run focused tests; verify uniqueness remains database-enforced.

### Task 2: Device replacement and login flow

**Files:** `DeviceApprovalService`, `DeviceController`, `MemberEnrollmentController`, `MemberEnrollment` model, `OwnerAccessPanel.tsx`, `MemberEnrollment.tsx`, device/enrollment feature tests.

- [ ] Add tests for expected-device snapshots, stale replacement conflicts, repeated replacements, a single pending device request, and preserving the old device through failed registration.
- [ ] Run the focused tests and confirm the new cases fail before code changes.
- [ ] Implement one shared row-locked check/activation path; pass `expected_device_id` from both frontend approval buttons; cancel competing requests after successful activation.
- [ ] Add automatic status polling while an enrollment is pending, keep passkey creation behind the user's click, and surface API conflict/error messages.
- [ ] Run focused tests, frontend typecheck/lint/build, and the full backend suite required by the project.

### Task 3: Strict database invariant and live-data migration

**Files:** new Laravel migration, auth/device documentation and `docs/EXECUTION_STATE.md`.

- [ ] Add a migration that preserves the most recently used active device per account, audits prior device revocations, removes `owner_parallel`, captures `expected_device_id`, and restores the strict unique active-device index.
- [ ] Verify the migration on disposable MariaDB and SQLite test databases.
- [ ] Create and verify a protected production database backup before migration.
- [ ] Run the migration, then verify one active device per user, unique canonical phones, preserved latest Owner device and inactive access on the revoked history rows.

### Task 4: Deploy and verify

**Files:** narrowly scoped production PHP files, migration, frontend build assets, `DEPLOYMENT.md`.

- [ ] Back up current production source/assets and DB; deploy only the auth/device files and built assets from the verified working tree.
- [ ] Run migrations, Laravel cache refresh and production build activation without touching unrelated websites or DNS.
- [ ] Verify HTTPS, enrollment request/approval/status/passkey flow, single-active-device constraint, repeated replacement, logout/session invalidation, and rollback artifacts.
- [ ] Record the rule, migration outcome, retained device ID, deployment hashes, test results, and rollback procedure in `DEPLOYMENT.md` and `docs/EXECUTION_STATE.md`.
