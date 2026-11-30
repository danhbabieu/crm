# EXECUTION STATE

CURRENT_PHASE: P9
STATUS: READY_FOR_STAGING_UAT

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
- Lot and product schemas/models/factories added with optional source seller, independent sales/body/movement state fields and unique normalized product codes
- Pricing permission matrix added; accountant may enter purchase/collection price once, owner may edit afterward, and API responses omit purchase price for sellers
- PostgreSQL-oriented normalized search document and backend visibility filtering added; exact code is ranked first and sellers cannot see another seller's SOLD products
- Mobile warehouse screen added with one-box debounced search, three primary product groups, minimal cards, skeleton loading, private thumbnails and quick-view bottom sheet
- Maintenance event schema/service added with separate BODY_SPA and MOVEMENT tracks, actor/assignee/time/history fields and audit records
- `CHUA_SPA -> DA_SPA` is server-enforced only after a newly processed media record is attached to that maintenance event; prior product media cannot satisfy it
- Movement maintenance is independent and preserves product sales status; mobile quick view includes an iPhone capture/upload bottom-sheet action for spa evidence
- P3 PHPUnit coverage added for required new media, event attachment, actor/assignee separation, independent movement state and audit path
- Customer and address schemas/models/services added with internal IDs, normalized unique phone numbers and multiple addresses
- Customer API supports phone search and idempotent create-in-order-flow behavior; Google Contacts remains outside the V1 boundary
- P4 PHPUnit coverage added for Vietnamese phone normalization, duplicate prevention, multiple addresses and phone lookup
- Reservation and order schemas/services added with row locking and a database partial unique index for one active reservation per product
- Order creation captures authenticated seller, supports multiple products, snapshots customer/address and collection price, and maintains product/order history
- SOLD order visibility is filtered server-side; seller transfer is explicit, owner-only and audited
- Mobile quick view now exposes contextual Tạm chốt / Chốt đơn actions and a customer/order bottom sheet
- P5 PHPUnit coverage added for reservation concurrency, seller capture, multi-item orders, immutable collection snapshots, seller visibility and transfer audit
- Delivery schema/service/controller added with internal/carrier paths, COD at delivery level, assigned-agent visibility and server-side legal transition map
- DELIVERED marks order/products SOLD; return flow preserves the original order, records return events, sets products RETURNED and exposes owner-only re-list
- P6 PHPUnit coverage added for illegal transitions, COD placement, delivery-agent scoping, delivery-to-SOLD and return/re-list history
- MoneyReceipt, FundEntry and OwnerHandover schemas/services added; seller pending-money scope is server-filtered and accountant view is grouped by seller with global totals
- Fund intake ignores client-supplied amounts and calculates from order-item collection-price snapshots; funded orders leave the pending list
- Bulk owner handover calculates its official total on the server, prevents duplicate/ineligible entries, rejects accountant approval and preserves owner receipt history
- Finance permission split added: seller view only, accountant manage, owner approval; mobile task panel shows scoped totals and accountant fund actions
- P7 PHPUnit coverage added for role-scoped pending totals, server-calculated fund entry and owner handover approval
- In-app notification model/API added with per-user read state and server-side ownership checks
- Web Push subscription registration is private, replaceable per endpoint and opt-in through VAPID configuration; push payloads contain only notification metadata needed by the service worker
- Notification router is wired to reservation, order confirmation, delivery, fund, owner handover, return, maintenance and device approval/revocation workflows
- PWA notification tab, user-triggered push permission flow, authenticated subscription registration and service-worker deep links added
- Product notification deep links now load the protected product endpoint and open its mobile quick-view sheet after marking the notification read
- P8 PHPUnit coverage added for notification recipient scoping, read ownership, subscription rotation and reservation routing
- P9 permission/device bypass and public media exposure checks added to the acceptance suite
- PWA install metadata completed with Vietnamese document language, standalone manifest icons, Apple touch icon and push-capable service worker
- CI now runs backend dependency audit, Pint check, frontend lint, typecheck and production build
- Release runbook added for HTTPS deployment, private media handling, PostgreSQL backup/restore and controlled recovery
- Full backend acceptance suite is green: 49 tests and 263 assertions; frontend lint/typecheck/production build are green; dependency audits report no known vulnerabilities
- Dedicated idempotent `UatSeeder` adds five test users, 15 representative products, fake customers/addresses and delivery/finance order scenarios without changing production bootstrap seed
- Disposable SQLite migration/seed and 390 × 844 unauthenticated mobile browser smoke completed locally; authenticated iPhone screens remain staging UAT work because no auth bypass was added
- Local results, staging checklist and non-developer iPhone UAT guide added

IN_PROGRESS:
- None

BLOCKERS:
- Docker CLI chưa có trên máy phát triển nên chưa chạy được `docker compose config/up` cục bộ; Compose/CI files đã được tạo và CI khai báo PostgreSQL service.
- WebAuthn ceremony thực tế cần HTTPS/origin hợp lệ và thiết bị iPhone để nghiệm thu UAT; package server/client đã được tích hợp.
- Web Push production delivery requires HTTPS and deployment-provided VAPID keys; local `.env.example` keeps delivery disabled by default.
- UAT preparation adds a privacy-safe Web Push boundary, owner bootstrap configuration, an iPhone-operable checklist and `scripts/uat-checks.sh`; actual PostgreSQL/private S3/HTTPS/WebAuthn/Web Push still require staging infrastructure.

NEXT:
1. Cấp staging HTTPS/PostgreSQL/private S3/VAPID/WebAuthn configuration, rồi chạy `docs/IPHONE_UAT.md` trên iPhone thật.

RULE:
Không chuyển phase nếu test hiện tại chưa xanh.

### 2026-12-01 — Đăng nhập và tiếp nhận máy nội bộ

Bản local giữ mã thành viên, vai trò, passkey và lịch sử cũ. Cổng tiếp nhận mặc định mở. Chủ quản lý số điện thoại, khóa/mở thành viên, cấp lại quyền cho từng máy và đóng/mở cổng trong mục Quyền truy cập. Mỗi thành viên có một máy hoạt động. Máy được thay chỉ mất quyền khi việc cấp máy mới hoàn tất. Phiên hết hạn sau 5 phút kể từ thao tác cuối. Quy trình khôi phục máy Chủ và cấu hình webroot nằm trong DEPLOYMENT.md.

Đã kiểm tra 70 bài backend trên MySQL/InnoDB tạm và 3 bài hành vi trình duyệt cho phiên nhàn rỗi. Chrome headless với hai hồ sơ độc lập và trình xác thực WebAuthn ảo đã thực hiện khôi phục Chủ, tiêu thụ liên kết một lần, xác nhận lại máy Chủ cũ bằng chính passkey và mã thiết bị cũ khi đang đóng cổng, đăng ký thành viên theo số điện thoại, duyệt máy, tạo passkey, đăng nhập khi cổng đóng, thu hồi và cấp lại quyền. Frontend lint, typecheck và build đã đạt. Cần nghiệm thu Safari, PWA và Face ID trên iPhone thật trước khi đóng tiếp nhận trên hosting.
