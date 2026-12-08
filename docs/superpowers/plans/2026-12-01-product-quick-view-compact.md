# Product Quick View Compact Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Compact the product detail, add a private full-size image viewer, and show who reserved or confirmed products.

**Architecture:** Reuse the React product sheet, private media endpoint, existing upload/authorization flows, and maintenance endpoint. Add one shared image viewer, small icon controls, and a `status_by` serializer field derived from the current seller relation.

**Tech Stack:** React, TypeScript, CSS, Laravel API (unchanged).

**Spec:** `docs/superpowers/specs/2026-12-01-product-quick-view-compact-design.md`

## Global Constraints

- Keep product media private and use the existing authenticated upload and resize pipeline.
- Preserve field permissions, price visibility, status transitions, reservation, order, and maintenance business rules.
- Keep the mobile-first quick-view bottom sheet; do not introduce a new page or dependency.
- Choose one photo per action; do not change image persistence or conversion.

## Review Focus

- A role without photo permission must not receive image controls.
- A role must see only price values already present in the API product payload.
- A single image input must omit `capture`, allowing mobile browsers to offer camera and library sources.
- Image viewer fetch and download must use the authenticated media endpoint; replacement must patch the product's cover ID.
- RESERVED and CONFIRMED cards must show the actor name without widening product visibility.
- A short viewport must be able to scroll the complete sheet and reach all actions.
- Current product status and permission combinations must retain the same available actions.

---

### Task 1: Compact product quick view and photo source controls

**Files:**
- Modify: `frontend/src/components/ProductQuickView.tsx`
- Modify: `frontend/src/components/MediaUpload.tsx`
- Modify: `frontend/src/App.css`
- Modify: `frontend/src/types.ts` only if a currently returned, role-filtered price field needs a type declaration.

**Interfaces:**
- Consumes the current `Product` payload, `editable_fields`, `MediaUpload` callback, product PATCH API, and maintenance body API.
- Produces the same product updates and uploads, with explicit camera/library selectors and a compact responsive sheet.

- [x] Show a compact product identity header with a close control; present localized status and category labels, details, and only the price values supplied by the API.
- [x] Lay out contextual product actions in a compact horizontal row, preserving existing status/role conditions; keep touch targets at least 44px high.
- [x] Limit the sheet height on short viewports, enable internal scrolling, and account for the iPhone safe-area inset.
- [x] Provide separate camera and library file inputs for product image replacement and maintenance evidence; the library input has no `capture` attribute.
- [x] Keep upload progress, errors, permissions, and backend media processing behavior intact.
- [x] Run the frontend lint and production build; inspect the resulting diff for changes outside this task.

### Task 2: Shared image viewer, actor display, compact icon actions

- [x] Add a reusable private full-size viewer for list and detail, with permission-gated replacement and authenticated download.
- [x] Place the large cover image beside compact product specs and reduce image controls to one icon button.
- [x] Serialize `status_by` from the existing seller relation and render “Tên tạm chốt/đã chốt”.
- [x] Map SELLER to “Kinh doanh” in the owner UI without adding or changing a role key.
- [x] Deploy with a backup and verify HTTPS, assets, auth gate, and noindex response.
- [x] Increase the detail photo, remove specification icons/cards, and keep each label/value inline after its colon per the user's visual feedback.
