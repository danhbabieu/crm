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
- Media upload pipeline validates real MIME, enforces upload/pixel limits, decodes HEIC/HEIF through libheif, normalizes JPEG/PNG/HEIC to JPEG at a maximum 960 px long edge, strips metadata and removes temporary/original input
- Media records keep one private processed JPEG and dimensions; thumbnail and full-size display use that same file, and protected stream endpoint checks authenticated user, active device and inventory permission
- iPhone-oriented `MediaUpload` and authenticated `MediaThumbnail` components added
- P1 PHPUnit coverage added for JPEG/PNG/HEIC normalization, dimensions, metadata stripping, temporary cleanup, private stream access and authorization denial
- Lot and product schemas/models/factories added with optional source seller, independent sales/body/movement state fields and unique normalized product codes
- Owners and accountants may edit product prices and view their private audit history. A listing-price decrease notifies eligible sellers; increases and internal cost changes send no price notification.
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

### 2026-12-01 — Chuông thông báo trạng thái kho

Mở rộng router thông báo hiện hữu: mọi tài khoản đang hoạt động đã có vai trò nhận thông báo khi sản phẩm được tạm chốt, được nhả lại trạng thái đang bán hoặc đơn được chốt. Danh sách thông báo vẫn phân tách theo user; unread count được đếm toàn bộ thay vì chỉ 50 dòng hiển thị. PWA có chuông trên thanh đầu trang, badge số chưa đọc được làm mới mỗi 20 giây/khi cửa sổ được focus, và chấm báo ở thanh điều hướng. Chi tiết phát hành ở `DEPLOYMENT.md`.

### 2026-12-01 — Kế toán sửa thông tin cơ bản sản phẩm

Quyền sửa sản phẩm chuyển sang ma trận vai trò × trường, lưu bằng permissions/role_permission. Chủ và Kế toán được cấp cùng các trường cơ bản ban đầu; Chủ cấu hình từng vai trò trong mục Quyền truy cập. API trả `editable_fields` để giao diện hiển thị đúng và tự kiểm tra từng trường khi PATCH. Ma trận không thay chính sách giá hay luồng trạng thái; thao tác ma trận được ghi audit. Seeder giữ nguyên các cấp quyền product.field đã cấu hình.

### 2026-12-01 — Gọn màn hình chi tiết sản phẩm và chọn ảnh

Quick view giữ dạng bottom sheet nhưng dùng header gọn, trạng thái/nhãn tiếng Việt, thông tin và giá chỉ từ payload đã lọc quyền, cùng tối đa hai hành động đặt ngang hàng. Sheet giới hạn chiều cao, cuộn độc lập và tính safe area iPhone. Thao tác ảnh sản phẩm và ảnh spa có hai nút riêng: chụp bằng camera hoặc chọn từ thư viện; input thư viện không đặt `capture`. Backend media pipeline và quyền không đổi. Frontend lint, typecheck và production build đạt; chưa có UAT tương tác camera/thư viện trên Safari iPhone trong lượt này.

Bản frontend được phát hành lên `kho.nhakho.vn`: JS `index-Bd0m_xsb.js`, CSS `index-B7ZhmPHe.css`. HTTPS trả 200 cho trang và cả hai asset; HTML trỏ đúng hash mới, JS chứa nút chọn thư viện/giá, `X-Robots-Tag` vẫn `noindex, nofollow, noarchive`. Không có migration hay thay dữ liệu. Bản đầy đủ trước phát hành được lưu tại `/home/erourxcg/nhk-crm-staging/deploy-backup-product-quick-view-20261201-141448`; bản ngay trước khi kích hoạt build cuối tại `/home/erourxcg/nhk-crm-staging/deploy-backup-product-quick-view-final-20261201-141705`.

### 2026-12-01 — Bổ sung xem ảnh và tên người giữ/chốt

Ảnh trong danh sách và chi tiết mở modal dùng chung, lấy ảnh đầy đủ qua API riêng tư; modal tải ảnh và cho thay ảnh theo quyền trường. Chi tiết xếp ảnh lớn cạnh thông số. Một nút máy ảnh dùng bộ chọn ảnh của thiết bị, không ép mở camera. API serializer thêm `status_by` từ seller đã có để hiển thị tên người giữ/chốt. Nhãn UI của SELLER là “Kinh doanh”, không tạo vai trò mới. Tài khoản Nụ đã mở khóa; thiết bị/passkey vẫn cần Nụ đăng ký và Chủ duyệt. Không có migration.

**Phát hành:** JS `index-Bx3-477Z.js`, CSS `index-VJqqk_NV.css`; trang/asset HTTPS 200, API không đăng nhập 401, `X-Robots-Tag` và `robots.txt` đều noindex. Backup cuối `/home/erourxcg/nhk-crm-staging/deploy-backup-product-ui-final-20261201-145529`. Không có migration.

Chưa nghiệm thu trực quan picker native trên iPhone/Safari trong phiên này.

### 2026-12-01 — Tinh gọn thông tin khi xem sản phẩm

Thông số chuyển khỏi các ô card sang danh sách icon/nhãn/giá trị không viền, tăng cỡ chữ nhẹ. Sản phẩm chưa có ảnh có placeholder phân cấp rõ và gợi ý thêm ảnh. Frontend-only; chưa nghiệm thu trực quan trên iPhone.

Phát hành `index-SuexAEjV.js` và `index-h8AwdRtb.css`; trang/assets HTTPS 200, API chưa đăng nhập 401, noindex còn hiệu lực. Backup `/home/erourxcg/nhk-crm-staging/deploy-backup-product-specs-20261201-151537`.

Theo ảnh phản hồi, tăng cột ảnh lên 46% (tối đa 220px), bỏ icon thông số, hiển thị nhãn và giá trị cùng dòng. Phát hành `index-B6WQsoSh.js` / `index-B7RkG8-s.css`; trang/assets HTTPS 200, API 401 khi chưa đăng nhập, noindex còn. Backup `/home/erourxcg/nhk-crm-staging/deploy-backup-product-specs-inline-20261201-182209`.

Giá đăng chuyển xuống ngay dưới ảnh và chỉ hiện số tiền; giá thu còn nhãn riêng nếu được cấp quyền xem.

Phát hành `index-DxlOaSx9.js` / `index-C6_JaXym.css`; trang/assets HTTPS 200, API chưa đăng nhập 401, noindex còn. Backup `/home/erourxcg/nhk-crm-staging/deploy-backup-product-price-under-image-20261201-182830`.

### 2026-12-01 — Push kèm tên người và sản phẩm

Tạm chốt/nhả/chốt đơn có push title/body theo actor và tên/mã hàng; sự kiện khác giữ nội dung generic để tránh lộ tài chính ngoài màn hình. Web Push production trước đó tắt, thiếu VAPID và có 0 subscription. Đã tạo VAPID trên host, bật cấu hình, `.env` giữ mode 600; không lộ khóa và không migration. Hiện cấu hình đã sẵn sàng nhưng mỗi thiết bị phải bấm “Bật thông báo trên máy này” để đăng ký. Backup cấu hình trước thay đổi: `/home/erourxcg/nhk-crm-staging/deploy-backup-push-actor-20261201-180838`.
### 2026-12-01 — Định danh cố định bằng số điện thoại

Số đã chuẩn hóa được gán duy nhất một lần cho tài khoản; API không cho đổi số đã gắn. Passkey xác thực tài khoản, còn thiết bị là quyền của từng trình duyệt. Một tài khoản tối đa một máy `ACTIVE`, một yêu cầu máy chờ; đổi máy lặp lại được. Chủ duyệt theo snapshot máy cũ, sau khi passkey máy mới được xác minh thì giao dịch mới kích hoạt máy mới, thu hồi máy trước, xóa session cũ và ghi audit. Thất bại tạo passkey không khóa máy đang hoạt động. Máy cũ được giữ `REVOKED` để tra cứu lịch sử. Cổng duyệt có cập nhật trạng thái tự động; API từ chối snapshot cũ bằng 409.

Đã thêm migration để bỏ `owner_parallel` và giữ một máy Chủ hoạt động như các tài khoản khác. Production đã backup database và source/assets trước khi thay. Migration MariaDB phải thêm index hỗ trợ foreign key trước khi thay unique index; lần thử đầu dừng an toàn do engine từ chối xóa index đang được khóa ngoại dùng. Đã sửa thứ tự, xác nhận dịch vụ ra khỏi maintenance và chạy lại thành công.

Sau chuẩn hóa, Chủ chỉ còn thiết bị gần đây nhất ID 17 active; ID 1, 2, 3, 4, 5, 18 được thu hồi. Yêu cầu cũ ID 20 chuyển lịch sử; ID 21 mới hơn còn chờ duyệt. User ID 3 giữ máy 19 active. Mỗi tài khoản có tối đa 1 máy hoạt động; toàn bộ 9 số đã gán vẫn duy nhất. Audit ghi 7 lần thu hồi. Không đụng DNS hay website khác.

Build production là `index-BG77uLKI.js` / `index-C6_JaXym.css`. Đã sửa đúng cả Laravel SPA entry `/home/erourxcg/nhk-crm-staging/frontend/dist/index.html` và HTML webroot; asset nằm ở webroot. HTTPS/asset 200, API không đăng nhập 401, `X-Robots-Tag` vẫn noindex. Host phân giải `kho.nhakho.vn` về `45.252.248.23` và truy cập bình thường; resolver trong môi trường thực thi không phân giải được nên xác minh thêm bằng cách ép hostname vào IP hosting, không thay bản ghi DNS. Backup tại `/home/erourxcg/nhk-crm-staging/deployment-backups/identity-20261201-133242`; gzip và 35 bảng kiểm tra đạt, chưa chạy restore vào schema cách ly. Backend 78 test: 76 đạt, 2 bỏ qua; frontend lint, typecheck, build đạt. Nghiệm thu Face ID cần trên thiết bị thật; sau khi passkey được tạo, app quay lại màn đăng nhập để người dùng bấm đăng nhập bằng Face ID.

01/12/2026 — Đã phát hành chọn thanh toán theo lượt bảo dưỡng và hiển thị hai dòng bảo dưỡng, sửa pha trong kho. Backend 80 test đạt, 2 bỏ qua. Lint, typecheck, build đạt. Đã xác minh HTML và JS qua HTTPS.

01/12/2026 — Đã đổi nhãn Spa ở danh sách, chi tiết và ô sửa sản phẩm. Lint, typecheck, build đạt. Đã xác minh bản phát hành qua HTTPS.

01/12/2026 — Đã phát hành chốt đơn với bốn trường tùy chọn, tra khách theo tiền tố điện thoại và ghi hoạt động chốt vào lịch sử sản phẩm. Bộ test 81 đạt, 2 bỏ qua. Lint, typecheck, build đạt. Đã kiểm tra HTML và asset qua HTTPS.

02/12/2026 — Đã phát hành lọc trình duyệt cho lượt mở trang CRM. 82 bài kiểm thử đạt, 2 bỏ qua.

02/12/2026 — Đã phát hành tab Đơn, Sổ quỹ, giới hạn quyền thao tác từng tài khoản và sắp xếp danh sách. MySQL dùng riêng cho kiểm thử: 89/89 đạt, gồm xung đột hai kết nối và kết toán một đơn qua hai quỹ. SQLite: 86 đạt, 3 bài chỉ dành cho InnoDB bỏ qua. Frontend lint, typecheck và build đạt. Kiểm tra giao diện tại chiều rộng 390 px với ba vai trò bằng dữ liệu giả lập. Production xác minh HTML/assets, API chưa đăng nhập trả 401, đúng bốn bộ quyền, hai quỹ chưa mở. Không tạo đơn hoặc phiếu tiền thử trên production.

02/12/2026 — Đã phát hành thông báo và lịch sử theo đơn, giao diện ghi chú và tab Tôi. MySQL 90/90 test đạt, 647 assertions. Không phát thông báo thử trên production.

Đã phát hành giao diện điện thoại Kho, Đơn và Thông báo, kiểm tra với ba vai trò và ba chiều rộng.

02/12/2026 · Đã triển khai bàn giao tiền ghi thay, đối soát nhận thiếu, lịch sử Spa/bảo dưỡng và bộ biểu tượng Tăng tốc lên AZDIGI. Máy chủ trả đúng ba ảnh qua HTTPS. Kiểm tra vật lý trên màn hình chính iPhone và nhận push thực tế trên thiết bị vẫn cần người dùng thực hiện.

02/12/2026 · Đợt quyết toán đầu tiên đã lên AZDIGI. Xem DEPLOYMENT.md mục Quyết toán, cọc và chốt thay. Mốc vận hành tiếp theo là xác nhận số dư đầu kỳ và đối chiếu đơn cũ trước giao dịch thật.

### 03/12/2026 · Quản lý đơn, sổ quỹ và kho

Đã phát hành bản 20261203-B3_t0zNt lên hosting Nhà Kho. Đơn hỗ trợ thông tin giao, nhận lại từng chiếc, ghi chú chuyến, giảm trừ và hoàn tiền. Sổ quỹ có đối chiếu số thực, bàn giao Chủ và phiếu chi công cho từng thợ. Các màn hình có phạm vi theo vai trò và người phụ trách. Đã kiểm tra đọc dữ liệu trên hosting và bộ kiểm thử MariaDB 99/99. Xem thông tin bản sao và dữ liệu còn thiếu trong DEPLOYMENT.md.

- 03/12/2026 · Production 20261203-Do9mYTEX. Cập nhật vùng chạm và safe area trên iPhone, giao diện chờ phiên, phục hồi tab lỗi và lưu một ảnh qua bảng chia sẻ. Đã kiểm tra 15 tổ hợp tab/kích thước với dữ liệu mô phỏng và xác minh JS/CSS trên hosting. Chi tiết quay lui trong DEPLOYMENT.md.

- 03/12/2026 · Đã phát hành 20261203-B20KPsp2. Xử lý kế toán cập nhật thay, ghi người bán khi chốt và giới hạn người nhận sự kiện sản phẩm theo lịch sử liên quan. 101/101 test MariaDB đạt.
