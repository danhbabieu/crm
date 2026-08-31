# 07 — IMPLEMENTATION ROADMAP V1

Mỗi phase phải có migration/model/service/API/UI cần thiết, test invariant, chạy test xanh và cập nhật `EXECUTION_STATE.md`.

## P0 — Nền móng
Laravel, React/TypeScript, Docker Compose, PostgreSQL, CI, User, Role/permission, Passkey/WebAuthn, ApprovedDevice, Audit base.

## P1 — Media
Private storage, upload, HEIC/JPEG/PNG normalize, resize 1600, thumbnail 420, strip EXIF, media endpoint có quyền.

## P2 — Lô + Sản phẩm + Search
Lots, products, pricing permission, search chuẩn hóa, mobile inventory list, product detail/bottom sheet.

## P3 — Bảo dưỡng
Body status, movement status, assignee, maintenance event, ảnh sau spa bắt buộc, history.

## P4 — Khách hàng
Phone normalization, chống trùng, nhiều địa chỉ, tạo/search khách ngay trong order flow, snapshot vào đơn.

## P5 — Bán hàng
Reservation, confirmed order, multi-item, giá thu snapshot, seller ownership, SOLD visibility.

## P6 — Giao hàng
Packing, internal delivery/carrier, state machine, thu hộ, delivery agent, return initiation.

## P7 — Tiền
Seller money pending, accountant receive, fund entry, delivered-not-funded view, totals, owner handover, bulk owner approval.

## P8 — Thông báo
Event-driven notification, in-app center, unread, deep-link, Web Push, routing theo role/relation.

## P9 — Hardening + phát hành nội bộ
Full acceptance suite, security review, permission bypass tests, media privacy, performance iPhone, PWA install, backup/restore, production deploy guide.
