# Push Actor and Product Implementation Plan

> **For agentic workers:** Native implementation in this session; steps use checkboxes for tracking.

**Goal:** Put the actor and product code/name in push notifications for reserve, release, and order-confirmed events.

**Architecture:** NotificationRouter keeps existing recipients and stores event-specific push title/body in the existing notification JSON data. WebPushNotifier uses those fields when present and falls back to its generic privacy-safe message for other event types.

**Tech Stack:** Laravel, existing Web Push package, existing notification JSON column.

**Spec:** `docs/superpowers/specs/2026-12-01-push-actor-product-design.md`

## Constraints
- No database migration or recipient/permission changes.
- No prices or finance details in push payloads.
- Existing device subscription and VAPID requirements remain unchanged.

## Review Focus
- Release actor can differ from the original reservation holder; use the actual request actor.
- Multi-item orders must keep push copy short and include a useful product name/code.
- Non-product event pushes must remain generic to protect lock-screen privacy.

## Implementation
- [x] Add `data.push.title/body` only to reserve, release, and confirmed-order notifications.
- [x] Pass the releasing actor into the notification router.
- [x] Build concise confirmed-order copy from existing item snapshots.
- [x] Use specific push copy only when metadata is present; preserve generic fallback.
- [x] Run PHP syntax validation and inspect the resulting diff. No test suite added or run per workspace instruction.
- [x] Back up production backend and `.env`, deploy, configure VAPID privately, clear Laravel config cache, and verify configuration booleans without exposing key values.
- [x] Smoke-check the serialized push payload in memory; confirm the actor and product title/body appear.
- [x] Record the VAPID setup and per-device opt-in requirement in `DEPLOYMENT.md`.
