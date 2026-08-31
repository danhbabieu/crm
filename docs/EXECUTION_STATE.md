# EXECUTION STATE

CURRENT_PHASE: P1
STATUS: P1_COMPLETE_TESTS_GREEN

COMPLETED:
- Product requirements consolidated
- Workflow spec written
- Permission matrix written
- Mobile UX spec written
- Security/media spec written
- Acceptance tests written
- Roadmap written
- Mobile UX product-first/search-first rules consolidated
- Three-group warehouse classification locked
- Contextual action and quick-view rules locked
- Repository foundation created: Laravel 13 backend, React + TypeScript PWA frontend, Docker Compose and GitHub Actions CI
- PostgreSQL connection and local container configuration added without committed secrets
- User identity model with role/permission tables and seeded default roles
- Official Laravel Passkeys/WebAuthn server and JavaScript client integrated
- Approved device workflow with PENDING/ACTIVE/REVOKED states, one-active-device invariant and session invalidation
- Server-side device gate and permission middleware added to protected API routes
- Append-only audit log model/service added; role/device actions are audited
- P0 PHPUnit coverage added for inactive users, pending/revoked devices, owner approval rotation, server-side permission checks and audit immutability
- Mobile-first PWA shell added with Passkey login, pending-device state and owner device approval UI
- Private media disk configured for local/S3-compatible storage without public serving
- Media upload pipeline validates real MIME, enforces upload/pixel limits, decodes HEIC/HEIF through libheif, normalizes JPEG/PNG/HEIC to JPEG, resizes detail/thumbnail, strips metadata and removes temporary/original input
- Media records store processed variants and dimensions; protected stream endpoint checks authenticated user, active device and inventory permission
- iPhone-oriented `MediaUpload` and authenticated `MediaThumbnail` components added
- P1 PHPUnit coverage added for JPEG/PNG/HEIC normalization, dimensions, metadata stripping, temporary cleanup, private stream access and authorization denial

IN_PROGRESS:
- None

BLOCKERS:
- Docker CLI chưa có trên máy phát triển nên chưa chạy được `docker compose config/up` cục bộ; Compose/CI files đã được tạo và CI khai báo PostgreSQL service.
- WebAuthn ceremony thực tế cần HTTPS/origin hợp lệ và thiết bị iPhone để nghiệm thu UAT; package server/client đã được tích hợp.

NEXT:
1. P2 — lô, sản phẩm, pricing permission và search-first inventory UI.
2. Chạy UAT WebAuthn trên origin HTTPS và iPhone đã đăng ký.
3. Khi Docker khả dụng, chạy Compose smoke test với PostgreSQL.

RULE:
Không chuyển phase nếu test hiện tại chưa xanh.
