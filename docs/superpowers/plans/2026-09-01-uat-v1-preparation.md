# UAT V1 Preparation Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Prepare the V1 release candidate for UAT without changing business workflows, while enforcing privacy-safe Web Push, removing actionable React hook warnings, and documenting repeatable environment checks.

**Architecture:** Keep Laravel as the authorization/workflow boundary and React as the mobile PWA. Push notifications will carry only generic event metadata and a protected deep-link reference; the app fetches real data after authenticated device authorization. UAT setup remains deployment-oriented: PostgreSQL, private object storage, HTTPS, WebAuthn origin, VAPID secrets, owner bootstrap, and approved-device flow are documented without committing secrets.

**Tech Stack:** Laravel 13, PHPUnit, React 19, TypeScript, Vite, oxlint, PostgreSQL, Docker Compose, S3-compatible private storage, WebAuthn/Passkeys, Web Push.

**Spec:** `docs/01_PRODUCT_SPEC.md`, `docs/02_WORKFLOWS.md`, `docs/03_PERMISSIONS.md`, `docs/04_MOBILE_UX.md`, `docs/05_DATA_TECH_SECURITY.md`, `docs/06_ACCEPTANCE_TESTS.md`, `docs/RELEASE_RUNBOOK.md`

## Global Constraints

- Do not add V1 business features or change existing workflow semantics.
- Backend authorization remains mandatory; an unapproved device must not receive business data.
- Push payload/notification text must not contain customer name, phone, address, purchase price, collection price, sale amount, or sensitive money totals.
- Push contains only minimal event metadata and a deep-link reference; protected data loads after authorization.
- Preserve role/relation-based notification routing.
- Media remains private and never receives a public fixed URL.
- Do not commit `.env`, VAPID private keys, database dumps, media backups, or other secrets.
- Do not merge or push.

---

### Task 1: UAT preparation baseline and plan

**Files:**
- Create: `docs/superpowers/plans/2026-09-01-uat-v1-preparation.md`
- Read: `AGENTS.md`, all `docs/*.md`, `backend/AGENTS.md`, `backend/CLAUDE.md`

- [ ] Record current branch, clean/dirty status, and existing test/build claims.
- [ ] Confirm repository-specific instructions and existing conventions before edits.

### Task 2: Privacy-safe Web Push invariant

**Files:**
- Modify: `backend/app/Services/WebPushNotifier.php`
- Modify: `backend/app/Services/NotificationRouter.php`
- Modify: `backend/tests/Feature/NotificationTest.php`
- Modify: `frontend/public/sw.js` only if payload field handling must be adjusted

**Interfaces:**
- `NotificationRouter` continues creating in-app notifications with protected target references.
- `WebPushNotifier::send(Notification $notification): void` serializes only a minimal push DTO: generic title/body, event type, target type, target id, and notification id; no arbitrary notification `data`.

- [ ] Add a failing test that exercises notification creation with sensitive-looking in-app text/data and verifies the push serialization path excludes customer and monetary values.
- [ ] Run the focused notification test and confirm it fails for the current implementation because it forwards notification text.
- [ ] Implement the smallest privacy boundary: sanitize/replace push-facing text at the notifier boundary and keep the in-app notification unchanged for authenticated users.
- [ ] Preserve current recipient routing and deep-link target identifiers.
- [ ] Run the focused test, then the full backend suite.

### Task 3: React hook warning cleanup

**Files:**
- Modify only frontend files with reproducible lint warnings, likely `frontend/src/App.tsx`, `frontend/src/components/InventoryScreen.tsx`, `frontend/src/components/MediaThumbnail.tsx`, `frontend/src/components/ProductQuickView.tsx`, `frontend/src/components/FinancePanel.tsx`, or `frontend/src/components/NotificationPanel.tsx`

- [ ] Run the project lint command and capture exact warning locations.
- [ ] For each warning, trace stale closures/dependency identity and choose the smallest correct dependency or function-ownership fix.
- [ ] Do not disable rules, add ignores, or suppress warnings without a verified semantic reason.
- [ ] Re-run lint, typecheck, and build.

### Task 4: Production-like UAT configuration and commands

**Files:**
- Create: `docs/UAT_CHECKLIST.md`
- Create: `scripts/uat-checks.sh`
- Create: `backend/.env.uat.example`
- Modify: `docs/RELEASE_RUNBOOK.md`
- Modify: `docs/EXECUTION_STATE.md` only to record verified UAT-preparation status and remaining external blockers

- [ ] Write a short, phone-operable PASS/FAIL checklist covering auth/devices, search, media, maintenance, customers, sales, delivery, money, returns, and notifications.
- [ ] Add checks for backend tests, frontend lint/typecheck/build, composer/npm audits, `git diff --check`, fresh migration, private storage configuration, and required production-like env keys.
- [ ] Keep UAT env example secret-free and make HTTPS, WebAuthn RP/origin, VAPID, PostgreSQL, and private object storage requirements explicit.
- [ ] Document owner bootstrap, approved-device flow, Docker Desktop installation requirement or staging-server alternative, and the fact that missing Docker is an environment blocker rather than a code failure.
- [ ] Do not install system software or mutate external infrastructure.

### Task 5: Full verification and commit

**Files:** all changed files above

- [ ] Run all available local checks and record exact pass/fail output.
- [ ] Run migration fresh against PostgreSQL when available; otherwise record the Docker blocker precisely.
- [ ] Review the diff for secrets, unrelated feature changes, and business-rule changes.
- [ ] Perform a final requirement-by-requirement UAT readiness review.
- [ ] Commit the prepared changes on `v1-implementation`; do not merge or push.
