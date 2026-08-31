# Mobile Inventory & Sales V1 Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Build the V1 private mobile inventory, sales, maintenance, delivery, finance, notification, and approved-device system.

**Architecture:** React + TypeScript provides an iPhone-first PWA. Laravel owns workflow transitions, authorization, audit, media access and finance invariants. PostgreSQL stores transactions; private S3-compatible storage stores processed media.

**Tech Stack:** Laravel, React, TypeScript, PostgreSQL, Docker Compose, private S3-compatible storage, WebAuthn/Passkeys, PWA Web Push.

**Spec:** `docs/superpowers/specs/2026-08-31-mobile-inventory-sales-v1-design.md`

## Global Constraints
- Mobile-first.
- Backend authorization mandatory.
- One approved iPhone per employee by default.
- Media private, no permanent public URL.
- Detail long edge <= 1600 px; thumbnail <= 420 px; JPEG target quality 84.
- Original upload deleted after successful processing.
- Spa completion requires new media.
- Seller cannot see another seller's sold order.
- Accountant enters purchase/collection price once; only owner edits afterward.
- Collection price snapshots into order items.
- Owner handover total is server-calculated.
- No phase transition until tests pass and execution state is updated.

---

### Task 1: Repository foundation and CI
**Files:** create `docker-compose.yml`, `backend/`, `frontend/`, `.github/workflows/ci.yml`; modify `docs/EXECUTION_STATE.md`.

- [ ] Create Laravel backend and React TypeScript frontend.
- [ ] Add Docker Compose for app services and PostgreSQL.
- [ ] Add env templates without secrets.
- [ ] Add backend test command and frontend test/lint/typecheck commands.
- [ ] Add CI for backend tests, frontend tests, typecheck, lint and formatting.
- [ ] Run baseline pipeline and verify green.
- [ ] Commit.
- [ ] Update execution state.

### Task 2: Identity, roles, permissions and approved devices
- [ ] Write failing tests for inactive user, unapproved device, owner approval, old-device revoke and permission enforcement.
- [ ] Implement user/role/device schema.
- [ ] Integrate maintained WebAuthn/passkey library; do not implement cryptography manually.
- [ ] Implement `PENDING`, `ACTIVE`, `REVOKED` device states.
- [ ] Enforce one active device per user.
- [ ] Implement owner approve/revoke and session invalidation.
- [ ] Build mobile login, pending-device and owner approval UI.
- [ ] Run targeted and full tests.
- [ ] Commit and update execution state.

### Task 3: Audit infrastructure
- [ ] Write failing tests for append-only audit records with actor/time/action/entity.
- [ ] Implement audit service.
- [ ] Prevent normal update/delete routes for audit records.
- [ ] Attach audit to device and role actions.
- [ ] Run tests and commit.

### Task 4: Private media pipeline
- [ ] Write failing tests for MIME validation, HEIC/JPEG/PNG acceptance, unauthorized read denial, max dimensions, metadata stripping and original deletion.
- [ ] Implement private storage adapter and temporary upload ingestion.
- [ ] Normalize orientation and convert to JPEG.
- [ ] Resize detail to <=1600 and thumbnail <=420; quality target 84; no upscale.
- [ ] Strip EXIF/GPS.
- [ ] Delete original/temp after success.
- [ ] Implement entity-aware media authorization endpoint.
- [ ] Build iPhone upload and thumbnail components.
- [ ] Run tests, commit, update execution state.

### Task 5: Lots and products
- [ ] Write tests for unique code, lot lookup, optional source seller and price-field visibility.
- [ ] Implement lot schema.
- [ ] Implement product schema with independent body/movement statuses.
- [ ] Implement owner/accountant/seller pricing policies.
- [ ] Implement accountant one-time price entry and owner-only edit-after-set.
- [ ] Build mobile product creation/edit sheets and minimal inventory cards: thumbnail, code, name, hammer count when applicable, status.
- [ ] Add the three primary warehouse groups: Đồng hồ treo tường / Đồng hồ vai bò / Khác.
- [ ] Make card tap open quick view first; full detail is a secondary action.
- [ ] Run tests and commit.

### Task 6: Fast search
- [ ] Test exact code priority, accent/case-insensitive matching, keyword/alias matching and SOLD visibility.
- [ ] Implement normalized search document and configurable aliases.
- [ ] Apply authorization before returning results.
- [ ] Build one-box mobile search with short debounce, thumbnails only and exact-code priority.
- [ ] Add contextual actions so quick view exposes only the 1–2 most relevant actions for current state and permission.
- [ ] Measure representative latency.
- [ ] Run tests, commit, mark P2 complete.

### Task 7: Maintenance
- [ ] Test `CHUA_SPA -> DA_SPA` fails without new event media.
- [ ] Test old product media does not satisfy the rule.
- [ ] Test assignee can differ from actor.
- [ ] Implement maintenance event transaction.
- [ ] Implement movement maintenance independently.
- [ ] Build maintenance bottom sheet.
- [ ] Run tests, commit, mark P3 complete.

### Task 8: Customers and addresses
- [ ] Test phone normalization and duplicate prevention.
- [ ] Implement internal customer ID, normalized primary phone and multiple addresses.
- [ ] Build search-by-phone and create-customer inside order flow.
- [ ] Add optional future contacts import boundary without two-way sync dependency.
- [ ] Run tests, commit, mark P4 complete.

### Task 9: Reservation and multi-product orders
- [ ] Test prevention of two active reservations for one product.
- [ ] Test seller captured from authenticated user.
- [ ] Test multiple products per order.
- [ ] Test collection-price snapshot stays unchanged after product edit.
- [ ] Implement reservation concurrency protection.
- [ ] Implement order/order-item schema and customer snapshot.
- [ ] Implement explicit audited seller transfer.
- [ ] Implement SOLD visibility policy.
- [ ] Build reserve/confirm mobile sheets.
- [ ] Run tests, commit, mark P5 complete.

### Task 10: Delivery and COD
- [ ] Test legal and illegal delivery transitions.
- [ ] Implement packing, internal delivery, external carrier, delivered, failed, returning and returned.
- [ ] Store COD at order/delivery level.
- [ ] Restrict delivery agent to assigned orders.
- [ ] Build minimal delivery task list/update sheet.
- [ ] Run tests, commit, mark P6 complete.

### Task 11: Fund intake and seller totals
- [ ] Test seller sees only own delivered-not-funded orders.
- [ ] Test accountant sees per-seller and global totals.
- [ ] Ensure totals use collection-price snapshots.
- [ ] Implement accountant receipt/fund-entry flow.
- [ ] Remove funded orders from pending list.
- [ ] Build one-screen grouped accountant view and seller own-summary.
- [ ] Run tests and commit.

### Task 12: Owner handover and bulk approval
- [ ] Test client cannot supply/override official total.
- [ ] Test only eligible fund entries can be added.
- [ ] Test accountant cannot approve owner receipt.
- [ ] Implement handover creation and server-side total.
- [ ] Implement bulk owner approval transaction.
- [ ] Preserve handover history.
- [ ] Build mobile multi-select owner approval screen.
- [ ] Run tests, commit, mark P7 complete.

### Task 13: Returns and re-listing
- [ ] Test old order is preserved.
- [ ] Test owner-only re-list.
- [ ] Implement return event and `RETURNED -> AVAILABLE` owner action.
- [ ] Verify product becomes visible to warehouse users again.
- [ ] Audit transitions.
- [ ] Run tests and commit.

### Task 14: Notifications and Web Push
- [ ] Test routing for reservation, confirmation, delivery, fund, handover, return, maintenance and device approval.
- [ ] Implement event-driven notification service, unread/read and deep-link targets.
- [ ] Build notification center.
- [ ] Add installed-PWA Web Push subscription and server send integration.
- [ ] Ensure unrelated users are not notified.
- [ ] Run tests, commit, mark P8 complete.

### Task 15: PWA polish, security hardening and release
- [ ] Test install-to-home-screen on iPhone.
- [ ] Test passkey + Face ID on approved device and revoked-device denial.
- [ ] Run permission-bypass suite.
- [ ] Verify private media is unreachable publicly and crawler-visible routes expose no private data.
- [ ] Test search performance and typical iPhone image upload/storage size.
- [ ] Perform DB backup/restore and media backup/restore verification.
- [ ] Run complete acceptance suite.
- [ ] Update execution state to `READY_FOR_UAT`.
- [ ] Commit release candidate.
