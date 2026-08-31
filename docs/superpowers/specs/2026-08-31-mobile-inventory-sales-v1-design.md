# Mobile Inventory & Sales System V1 — Design Spec

**Date:** 2026-08-31

## Goal
Build a private, mobile-first PWA for iPhone that manages inventory, maintenance, sales, delivery, money settlement, notifications, and device-restricted access for a small internal team.

## Architecture
React + TypeScript provides the mobile PWA. Laravel owns business rules, authorization, audit, media access, workflow transitions and money invariants. PostgreSQL stores transactional data. Media is stored only in private S3-compatible storage.

## Core invariants
- Mobile-first.
- One approved iPhone per employee by default.
- Passkey/WebAuthn + Face ID for daily login.
- Backend authorization on every protected operation.
- Seller cannot see another seller's sold orders.
- Accountant sees sold orders required for accounting.
- Purchase price hidden from sellers.
- Collection price can be entered once by accountant; only owner edits afterward.
- Collection price snapshots into order items.
- One order may contain multiple products.
- Products remain sellable regardless of maintenance completion.
- Spa completion requires new media for that event.
- Delivered-but-not-funded totals are scoped by role.
- Owner can approve multiple handover items; server calculates the official total.
- Returned goods preserve history; only owner can re-list.
- Media is private, resized, metadata-stripped, and original uploads are discarded after successful processing.
- Notifications are event-, role-, and relation-based.
- V1 is intentionally narrow and is not a generic table builder or full ERP.

## UX
Maximum five bottom navigation destinations. Frequent actions use bottom sheets. Search is always easy to reach and accepts code, name, brand/keywords, rod count, hammer count, attributes and description.

## Security
Device approval is enforced server-side. Media is never publicly addressable. Product visibility does not imply media publication. Sensitive fields are omitted at API/query policy level, not merely hidden in UI.

## Delivery
Implementation follows P0–P9 and requires acceptance tests before each phase transition.
