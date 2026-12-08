# Triển khai CRM Nhà Kho

**Cập nhật 30/11/2026.** Bản thử đã được cài ngoài webroot trên chính gói AZ Pro 2, dùng MariaDB riêng. Xem kết quả và bảng quyết định bên dưới. Các bước chuyển lưu lượng vẫn chờ nghiệm thu.

## Khảo sát ban đầu trên nhánh production-readiness

Mục tiêu là https://kho.nhakho.vn. Chưa chuyển lưu lượng, cấp chứng chỉ hoặc đưa dữ liệu thật vào hệ thống. Repo ứng dụng là danhbabieu/crm, nhánh v1-implementation. Commit nguồn 8bf3674 khớp với Git remote khi khảo sát. Thư mục Documents/ChatGPT/CRM chứa bộ đặc tả gốc.

## Hạ tầng đã kiểm tra

| Hạng mục | Kết quả |
|---|---|
| Dịch vụ đang hoạt động | AZ Pro Hosting V2, AZ Pro 2, domain chính nhakho.vn |
| Quota cPanel | Addon domain 1/1, subdomain 1/không giới hạn, database MySQL 2/không giới hạn |
| Tài nguyên dùng chung | Đĩa 2,69/6 GB, CPU 200%, RAM 2 GB, 50 entry processes, 100 processes, I/O 50 MB/s, 3.000 IOPS |
| Công cụ | SSH đã kết nối được. Có Terminal, Git, Cron Jobs, SSL/TLS, JetBackup 5 và quản lý PHP/Node trong cPanel |
| Runtime SSH | PHP CLI 8.4.28 có GD và pdo_pgsql, có Composer. Không tìm thấy docker, podman, pg_ctl, psql, supervisord hay heif-convert trong PATH. Quyền chạy worker thường trực chưa xác nhận |
| Database | cPanel UAPI Postgresql list_databases trả về máy chủ không hỗ trợ chức năng. Extension PHP chỉ cung cấp khả năng kết nối đến dịch vụ PostgreSQL |
| DNS | Resolver trả A 103.199.79.14 TTL 60 cho kho.nhakho.vn. IP dùng chung trong cPanel là 45.252.248.23. NS của nhakho.vn thuộc TENTEN.CLOUD. Kết nối HTTPS từ máy khảo sát hết thời gian chờ |
| Stack | React 19, TypeScript, Vite 8, PWA; Laravel 13, PHP, PostgreSQL 17, private S3, passkeys/WebAuthn, Web Push tùy cấu hình. Compose hiện dùng cho phát triển |

### Quyết định

Phương án A đủ hạn mức tên miền phụ nhưng gói hiện tại thiếu PostgreSQL cục bộ và chưa có môi trường Compose được xác minh. Chỉ đánh giá tiếp cách dùng tài nguyên miễn phí khi xác định được hạ tầng sẵn có, đường kết nối an toàn, xử lý HEIC và vận hành worker. Phương án B không giải quyết các phụ thuộc này. Chưa thực hiện bất kỳ bước thay thế demo nào.

Phương án C ưu tiên máy Linux sẵn có có Docker Compose, volume bền vững và kho backup ngoài máy. Một lựa chọn trả phí để so sánh là AZDIGI Pro VPS 2 (2 vCPU, RAM 2 GB, SSD 30 GB), 645.000 đồng/3 tháng trước VAT theo bảng giá công khai. Chi phí object storage/backup độc lập cần tính riêng. Cần người phụ trách xác nhận máy đích hoặc duyệt tổng chi phí trước khi đặt dịch vụ.

[Bảng giá VPS AZDIGI](https://azdigi.com/pro-vps)

## Phát hành và rollback sau khi có máy đích

1. Phát triển trên branch riêng. Tạo bản phát hành từ SHA đã review. Chạy CI backend và frontend, dependency audit, test với database PostgreSQL dùng riêng cho test. Ghi SHA, kết quả test và phiên bản schema. Dùng release thủ công sau UAT.
2. Build frontend bằng npm ci và npm run build. Phục vụ dist cùng origin với Laravel. Chỉ public file tĩnh đã build và front controller của Laravel. Dùng PHP-FPM hoặc runtime PHP production, đóng cổng database với Internet. Compose hiện tại mở cổng DB, chạy Vite dev và artisan serve bằng mặc định local. Phải có cấu hình production riêng trước khi dùng.
3. Dùng env và volume riêng cho từng môi trường. APP_ENV=production, APP_DEBUG=false, APP_URL=https://kho.nhakho.vn. Giữ APP_KEY, passkey handle secret và VAPID bền vững qua các lần phát hành. Cấp user DB và bucket private riêng. Lưu bí mật ngoài webroot và Git. Bảo vệ session cookie bằng HTTPS, bật noindex qua X-Robots-Tag và robots.txt. Xác thực và middleware phân quyền bảo vệ API/media.
4. Dựng staging trước, gồm TLS, PostgreSQL và S3 thật. Kiểm tra đường đăng ký passkey đầu tiên và duyệt thiết bị Chủ từ trạng thái chưa có phiên đăng nhập. Giao diện hiện thấy nút verify passkey, chưa xác nhận được luồng enrollment ban đầu và đăng xuất. Kiểm tra HEIC thật, quyền media và quyền theo từng vai trò. Chỉ chạy UatSeeder trên database staging độc lập.
5. Trước migration, tạo pg_dump dạng custom, snapshot/version bucket, lưu khóa khôi phục riêng và ghi thời điểm nhất quán giữa DB và media. Phục hồi vào DB và bucket cách ly, so số bản ghi, tổng tiền, hash ảnh và quyền đọc ảnh. Lệnh tar thư mục local trong runbook cũ chỉ bao phủ media trên đĩa. Cấu hình lịch sao lưu ngoài máy, theo dõi lần chạy cuối và cảnh báo lỗi.
6. Đưa artifact đã kiểm thử vào thư mục hoặc image có phiên bản. Duy trì DB, media và secret độc lập với release. Chạy migrate --force một lần sau khi xem SQL và kiểm tra tương thích ngược. Bootstrap role/Chủ theo DatabaseSeeder trên lần cài đầu. Kiểm tra health, log xoay vòng, lịch tác vụ và worker nếu dùng. Chỉ đổi bản ghi kho sau khi xác định chủ sở hữu đích cũ, xác minh chứng chỉ và kiểm thử origin mới.
7. Ghi bản ghi DNS cũ và SHA/image cũ. Khi lỗi ứng dụng, ngừng chuyển traffic, quay về artifact trước nếu schema tương thích. Nếu rollback có nguy cơ mất giao dịch, tạm dừng ghi, giữ snapshot hiện tại, đối chiếu dữ liệu phát sinh và xin xác nhận trước khi phục hồi. Kiểm thử restart, rollback rồi cập nhật lại trên staging.
8. Nghiệm thu bằng iPhone thật theo docs/IPHONE_UAT.md và docs/UAT_CHECKLIST.md. Bao gồm đăng nhập/đăng xuất, duyệt và thu hồi thiết bị, cách ly seller, tìm sản phẩm, ảnh, bảo dưỡng, đơn, giao hàng, hoàn, thu tiền và thông báo. Đo độ trễ tìm kiếm với dữ liệu đại diện, thử lại sau restart, kiểm tra dữ liệu tồn tại. Ghi kết quả và người nghiệm thu trước khi mở cho nhân viên.

## Bằng chứng trên bản gốc

Tại SHA 8bf3674, bộ test SQLite bộ nhớ đạt 49 test và 263 assertion, Pint, frontend lint, TypeScript và Vite build đạt. Composer audit báo 77 advisory trên 14 package, npm audit báo hai package mức cao. Lockfile gốc thiếu adapter Flysystem S3. Chưa có kết quả nghiệm thu PostgreSQL, S3, iPhone, tải thực, rollback và restore production.

Bản chuẩn bị phát hành thêm adapter S3 và cập nhật dependency trong giới hạn manifest. Audit Composer và npm sau cập nhật đều sạch tại thời điểm kiểm tra. Backend đạt lại 49 test/263 assertion và Pint. Frontend đạt lint/typecheck/build. Các kết quả này dùng dữ liệu thử local. CI và staging cần dựng lại từ lockfile trước phát hành.

## Kết luận thử nghiệm AZ Pro 2 ngày 30/11/2026

Người quản lý xác nhận chỉ có hosting đang chạy demo.1945.vn và chọn cài CRM trên đó. Đã cài staging riêng trong ~/nhk-crm-staging, ngoài webroot, thư mục 0700, .env 0600. Backend Laravel 13.44.1 cài từ composer.lock với --no-dev, frontend ở frontend/dist. PHP CLI 8.4.28 đạt composer check-platform-reqs. cPanel xác nhận MariaDB 10.11.20 cùng máy. Đã cấp database và user riêng hậu tố _crmtrial với quyền chỉ trên schema thử. Đã áp dụng 27 migration, seed 4 vai trò, 0 người dùng. Laravel kernel trả 401 cho GET /api/me với Accept application/json. Ba mươi lần SELECT 1 trên kết nối đã mở cho p50 0,071 ms, p95 0,124 ms. Phép đo chạy qua CLI. DNS, TLS, document root và dịch vụ web của demo đều giữ nguyên. Staging dùng private local để thử, Web Push tắt.

### Mức phụ thuộc của ứng dụng

| Thành phần khảo sát | Bằng chứng và ảnh hưởng |
|---|---|
| Stack dự án | AGENTS.md, thiết kế V1, Docker Compose, CI, UAT và release runbook chọn PostgreSQL. scripts/uat-checks.sh còn yêu cầu DB_CONNECTION=pgsql. Đó là cam kết kiến trúc phải được duyệt nếu đổi chính thức. |
| SQL và model | 27 migration. UUID sinh bằng Str::uuid(), liên kết qua Schema Builder. Dữ liệu có cấu trúc dùng json và model casts. Trong đường nghiệp vụ đã rà không có JSONB, GIN, ILIKE, tsvector/tsquery, advisory lock hoặc thủ tục PostgreSQL. Giá tiền dùng decimal và snapshot của đơn. Khóa ngoại, unique, cascade/restrict phải bật trên InnoDB. |
| Tìm kiếm | ProductSearch chuẩn hóa tiếng Việt trong PHP, ghép điều kiện LIKE có wildcard đầu và cuối cho từng từ, ưu tiên code bằng CASE, lọc quyền trước LIMIT 50. MySQL nguyên bản dừng tại lỗi 1170 khi tạo index trên toàn bộ TEXT search_document. Nhánh thử giữ nguyên truy vấn và bỏ B-tree toàn văn bản trên InnoDB. |
| Chỉ một bản ghi ACTIVE | Hai partial unique index trên PostgreSQL/SQLite. Migration thiết bị vốn bỏ qua MySQL, migration giữ chỗ sinh cú pháp WHERE không tương thích. Trên InnoDB dùng unique ghép user_id hoặc product_id với cột ảo trả 1 khi active, NULL cho lịch sử. Hai writer độc lập đã kiểm chứng khóa chờ 1205, rollback giải phóng khóa, duplicate sau commit bị từ chối với 1062. |
| Push và passkeys | URL endpoint dài tối đa 2.000 ký tự. Nhánh thử giữ TEXT, thêm unique SHA-256 theo toàn URL, dùng collation nhị phân để tra endpoint và credential ID phân biệt hoa thường. Test API dùng hai URL cùng 1.500 ký tự đầu chỉ khác hoa thường ở cuối. WebAuthn trên thiết bị thật còn cần UAT. |
| Giao dịch | ReservationService, OrderService, DeviceApprovalService và FinanceService dùng transaction và lockForUpdate. InnoDB hỗ trợ khóa hàng. SQLite không thực thi SELECT FOR UPDATE như hai engine này. Deadlock khi các giao dịch giữ nhiều khóa khác thứ tự và retry của tác vụ có side effect cần UAT tải thực. Riêng receiveHandover đọc trạng thái trước transaction, cần kiểm tra hai yêu cầu duyệt đồng thời trên một phiếu trước khi nhận dữ liệu tiền thật. |
| Môi trường hiện hữu | Năm migration được chỉnh cho schema tạo mới trên nhánh thử. Các lần cài PostgreSQL/SQLite vẫn dùng đường cũ. Nếu có schema MySQL cũ hoặc lần migrate lỗi dở, phải kiểm kê và viết migration tiến tới tương ứng trước khi tái sử dụng. |

### Kiểm thử và tái lập

Nguồn bắt đầu e8fd145, nhánh codex/azdigi-db-trial. Hai server thật cục bộ chạy bằng Unix socket riêng, tắt mạng. Trên MySQL 9.7.1 và MariaDB 10.11.19, toàn bộ 52 test đạt, 278 assertion mỗi engine, bao gồm hai test tranh chấp InnoDB. Trên SQLite bộ nhớ, 50 đạt, 266 assertion và hai test chuyên biệt InnoDB skip. Pint, lint, typecheck và build PWA đạt. Chưa chạy lại PostgreSQL trên nhánh thử. Trên hosting thật đã chạy migration, kiểm tra env và API; bộ test phá/tạo schema chỉ chạy cục bộ.

Để lặp lại, dùng bản checkout thử và database trống dùng một lần với user chỉ có quyền trên database đó. Từ backend, đặt APP_ENV=testing, APP_KEY thử riêng, DB_CONNECTION=mariadb hoặc mysql, DB_DATABASE, DB_USERNAME, DB_PASSWORD và DB_SOCKET hoặc host/port của database thử. Chạy php artisan migrate rồi php artisan test. PHPUnit dùng RefreshDatabase/DatabaseMigrations có thể tạo lại schema; không trỏ vào staging dùng chung hay DB đang hoạt động. Trên frontend chạy npm ci, npm run lint và npm run build.

Đã seed UatSeeder trên MariaDB cục bộ, xuất mariadb-dump --single-transaction, nhập vào schema trống khác. Cả hai có 15 sản phẩm và tổng collection_price_snapshot 5.500.000,00. Đây là phục hồi SQL với dữ liệu giả. Production cần sao lưu/restore thêm ảnh, khóa, đối chiếu quan hệ và thử trên máy độc lập. Với MariaDB, dùng mariadb-dump thay pg_dump trong quy trình sao lưu.

Trên bản restore cục bộ, thêm tạm 10.000 sản phẩm giả cùng 15 sản phẩm seed, chạy 40 lần truy vấn hai từ với CASE/ORDER BY/LIMIT, 50 dòng trả về. MariaDB EXPLAIN báo ALL và filesort, p50 3,39 ms, p95 3,70 ms. Đã rollback dữ liệu đo. Đây là chi phí SQL khi cache ấm, chưa gồm phân quyền đầy đủ, eager loading, HTTP, tải đồng thời và độ trễ iPhone.

### Bảng quyết định cho 3–5 năm

Chi phí dưới đây là **phần tăng thêm trên gói hosting đã có**, chưa VAT, backup ngoài máy, ảnh và công vận hành. Phí gia hạn gói hiện tại vẫn áp dụng. Giá theo điều kiện công bố khi khảo sát.

| Mô hình | Tháng / năm | Thay đổi cần thiết | Đồng thời, rủi ro và triển vọng |
|---|---|---|---|
| Laravel + MariaDB trên AZ Pro 2 | 0 đồng / 0 đồng trong quota hiện có | 5 migration trên nhánh thử, cập nhật gate UAT/CI và runbook sau phê duyệt | DB cùng máy, có InnoDB và backup logic. PHP và DB dùng chung giới hạn tài khoản và cùng miền sự cố với demo. Ưu tiên thử vận hành. Theo dõi CPU, I/O, dung lượng, thời gian chờ khóa, p95 tìm kiếm và thời gian khôi phục theo quý. Chuyển máy khi không đáp ứng tải hoặc yêu cầu cách ly. |
| Laravel + PostgreSQL ngoài | Neon/Supabase Free 0 USD / 0 USD trong quota. Neon Launch ví dụ 19,78 USD / 237,36 USD; Supabase Pro 25 USD / 300 USD | Giữ schema gốc, cấu hình CA và verify-full, chọn pooler/region và kiểm tra worker | Hai miền sự cố, độ trễ mạng trên từng lượt SQL. DB có thể nâng cấp riêng khỏi tài khoản hosting. Free có giới hạn lưu trữ, tạm ngủ hoặc khôi phục. Gói trả phí và bản sao độc lập phù hợp hơn khi dữ liệu thật tăng. |
| Laravel + SQLite trên AZ Pro 2 | 0 đồng / 0 đồng trong quota | Đặt file DB và WAL ngoài webroot, thêm chiến lược khóa/retry và test tranh chấp trước khi cân nhắc | Đọc đồng thời được, một writer tại một thời điểm. WAL cần filesystem phù hợp và backup qua SQLite backup API hoặc snapshot nhất quán. Ảnh, log, DB cạnh tranh cùng 6 GB. Rủi ro khi nhiều nhân viên cùng giữ chỗ, duyệt máy, nhận tiền. Chỉ chọn cho dev hoặc thử cá nhân. |
| Laravel + PostgreSQL trên VPS VN | AZ Pro VPS 2 Standard 179.000 đồng/tháng tương đương 2.148.000 đồng/năm theo kỳ 12 tháng; kỳ 3 tháng là 645.000 đồng | Giữ schema và Compose, tạo cấu hình production riêng, proxy/TLS, giám sát worker và backup ngoài VPS | Chủ động phiên bản PostgreSQL, HEIC, tài nguyên, khôi phục và tăng dung lượng. DB cùng máy nên tránh RTT quốc tế, vẫn cần vá OS, trực vận hành, thử restore. Phương án dự phòng khi hosting thiếu chức năng hoặc chạm quota. |

**Đề xuất** dùng MariaDB tại gói hiện có cho staging, giữ ảnh private ngoài webroot. Chỉ chọn làm DB chính sau khi chấp thuận thay đổi stack, xác nhận bootstrap passkey, logout và duyệt thiết bị thật, HEIC, kiểm thử đồng thời luồng tiền, backup độc lập và tải ở giờ cao điểm. Cần cân nhắc việc các site cùng chạy dưới một Unix account: thư mục private ngăn truy cập HTTP trực tiếp nhưng không cô lập khi một site khác bị chiếm quyền thực thi. Muốn cách ly theo tài khoản/OS cần tài nguyên độc lập.

Với release MariaDB đã được duyệt, dùng bản build và vendor theo SHA, triển khai ngoài webroot, chuyển riêng virtual host kho sau khi backup. Lần nâng cấp sau dùng migration tiến tới, không migrate:fresh/seed UAT. Rollback ứng dụng về release trước nếu schema tương thích. Thử dump/restore vào DB mới trước khi thay đổi đích ghi. Bộ gate PostgreSQL hiện hành tiếp tục áp dụng cho nhánh production-readiness.

## PostgreSQL cho CRM trên AZDIGI

Đối chiếu ngày 30/11/2026. Chi phí dưới đây chỉ gồm phần dịch vụ được mô tả. Hai phương án managed có vùng Singapore. Nếu PHP vẫn chạy tại Việt Nam, mỗi lần ứng dụng phải chờ truy vấn kế tiếp sẽ phát sinh thêm độ trễ qua mạng. [Neon](https://neon.com/demos/regional-latency) · [Supabase](https://supabase.com/docs/guides/platform/regions)

| Phương án | Chi phí, hạn mức và khôi phục |
|---|---|
| Neon Free cho UAT gián đoạn | 1 GB PostgreSQL, 100 CU-giờ và 5 GB truyền ra mỗi tháng cho một dự án. Compute ngủ sau 5 phút nhàn rỗi. Cạn compute hoặc egress thì compute tạm dừng đến kỳ sau. Lịch sử khôi phục tối đa 6 giờ hoặc 1 GB dữ liệu thay đổi, tùy ngưỡng đến trước. Một worker truy vấn hàng đợi liên tục có thể giữ compute thức. Ở 0,25 CU, 30 ngày liên tục tiêu tốn 180 CU-giờ. [Bảng giá Neon](https://neon.com/pricing) |
| Neon Launch cho production dùng theo tải | 0,106 USD/CU-giờ, 0,35 USD/GB-tháng dữ liệu và 0,20 USD/GB-tháng WAL giữ lại. Cấu hình lịch sử tối đa 7 ngày, mặc định 1 ngày. Ví dụ 0,25 CU chạy 720 giờ cùng 2 GB dữ liệu có giá 19,78 USD/tháng, trước WAL và các phí phát sinh. [Bảng giá Neon](https://neon.com/pricing) |
| Supabase Free cho UAT | Tối đa 2 dự án hoạt động, 500 MB DB/dự án, 5 GB egress thông thường. Dự án có thể tạm dừng sau 1 tuần không hoạt động. Tự xuất bản sao định kỳ sang nơi khác và phục hồi thử. [Bảng giá](https://supabase.com/pricing) · [Khôi phục](https://supabase.com/docs/guides/platform/backups) |
| Supabase Pro cho production ngân sách cố định ban đầu | 25 USD/tháng cho tổ chức có một Micro chạy cả tháng, nhờ 10 USD credit compute. Micro có RAM 1 GB, 60 kết nối trực tiếp và 200 kết nối qua pooler. Gồm 8 GB đĩa/dự án và 250 GB egress thông thường. Backup hằng ngày giữ 7 ngày, có thể mất gần 24 giờ thay đổi giữa hai bản. PITR là add-on từ 100 USD/tháng. [Bảng giá](https://supabase.com/pricing) · [Backup](https://supabase.com/docs/guides/platform/backups) |
| AZDIGI VPS tự quản | Pro VPS Platinum 2 gồm 2 vCPU, RAM 2 GB, SSD 20 GB. Giá niêm yết kỳ 12 tháng 199.000 đồng/tháng, giá khuyến mại hiển thị 159.200 đồng/tháng, trả trước 1.910.400 đồng, chưa VAT. Cần kiểm tra báo giá/gia hạn khi mua. Có thể đặt ứng dụng và PostgreSQL cùng máy để bỏ đường mạng quốc tế. AZDIGI backup hệ thống theo tuần. Chủ hệ thống phụ trách cập nhật, theo dõi dung lượng, cảnh báo, bản sao độc lập và diễn tập khôi phục. [Bảng giá và phạm vi quản trị](https://azdigi.com/pro-vps) |

### Đường kết nối từ máy demo

Từ SSH vào demo.1945.vn, ngày 30/11/2026, mở 5 kết nối TCP mới cho mỗi host sau một lần kiểm tra ban đầu. Phép đo tính cả DNS, không dùng tài khoản DB, không gửi SQL. Số liệu chỉ mô tả tuyến tại thời điểm thử.

| Đích công khai, cổng 5432 | Kết quả |
|---|---|
| Supabase shared pooler Singapore, aws-0-ap-southeast-1.pooler.supabase.com | 5/5 thành công, 28–30 ms, trung vị 29 ms. Server chấp nhận yêu cầu chuyển sang TLS của PostgreSQL. Máy demo báo lỗi xác minh chứng chỉ với trust store mặc định của Python. Dùng hostname của dự án ở mục Connect, tải CA theo hướng dẫn, đặt sslmode=verify-full và kiểm tra lại bằng chính PHP/libpq. Session pooler cổng 5432 hỗ trợ IPv4 cho backend và giữ ngữ nghĩa phiên. [Kiểu kết nối](https://supabase.com/docs/guides/database/connecting-to-postgres) · [Cấu hình TLS](https://supabase.com/docs/guides/platform/ssl-enforcement) |
| Neon gateway công khai, pg.neon.tech | 5/5 thành công, 246–259 ms, trung vị 250 ms. Xác minh TLS 1.3 thành công với hostname và CA hệ thống của Python. Gateway này là điểm vào công khai chung; muốn đánh giá Neon Singapore phải đo endpoint dự án Singapore. Neon bắt buộc TLS 1.2 trở lên. [Gateway Neon](https://neon.com/blog/neon-serverless-postgres-is-live) · [TLS](https://neon.com/security) |

Bản azdigi-trial/backend/config/database.php hiện mặc định DB_SSLMODE=prefer. Với DB ngoài, cấu hình verify-full, cung cấp CA phù hợp cho libpq và kiểm tra từ cả PHP chạy web lẫn CLI. Trước khi chuyển người dùng thật, cần đo p50/p95 trên đăng nhập, mở phiếu và lưu giao dịch với dữ liệu thử đại diện, đo lần gọi sau khoảng nhàn rỗi, kiểm tra migration và thử phục hồi bản sao vào DB riêng. Các phép đo TCP trên chưa xác minh DB login, quyền, độ trễ truy vấn, thời gian khôi phục hay hiệu năng nghiệp vụ. Tệp ảnh/chứng từ trên hosting cần bản sao riêng bên cạnh bản sao PostgreSQL.
## Lưu ảnh riêng và chi phí năm

CRM tạo đúng hai JPEG cạnh dài tối đa 1.600 và 420 pixel, chất lượng 84. Mỗi lần tải dùng một đối tượng tạm cho ảnh gốc rồi xóa sau xử lý. Dùng thư mục tạm đủ dung lượng cho HEIC giải mã. Số byte thực có ở hai cột detail_size_bytes và thumbnail_size_bytes của bảng media. Đĩa mặc định trên máy phát triển là local. Stack V1 quy định S3 private cho production.

Đo trên PHP GD bằng chính ImageNormalizer và cấu hình media của CRM. Tổng detail + thumbnail là 189.550 byte cho đồng hồ Delaunoy (171.928 + 17.622), 207.806 byte cho đồng hồ treo tường Buzot (190.990 + 16.816) và 260.026 byte cho đồng hồ quả lắc Schöner (236.825 + 23.201). Trung bình ba ảnh là 219.127 byte. Ảnh bảo tàng có nền đơn giản. Khi lập ngân sách cho ảnh chụp kho, giả định 0,5 MB/ảnh (cả hai bản), thử độ nhạy ở 1 MB/ảnh, rồi thay bằng số đo lô iPhone đầu tiên. Theo giả định 0,5 MB/ảnh, 1.000 sản phẩm × 5 ảnh = 2,5 GB, 5.000 × 5 = 12,5 GB, 10.000 × 5 = 25 GB. Thêm ảnh bảo dưỡng/giao hàng và các bản lưu giữ trước khi tính tiền. [Delaunoy](https://www.metmuseum.org/art/collection/search/209245) · [Buzot](https://www.metmuseum.org/art/collection/search/207542) · [Schöner](https://www.metmuseum.org/art/collection/search/188495)

| Dung lượng trung bình duy trì trọn 12 tháng | R2 Standard, ảnh chính | B2, bản sao độc lập có dung lượng tương đương | Tổng USD/năm |
|---|---:|---:|---:|
| 5 GB mỗi nơi | 0 | 0 | 0 |
| 25 GB mỗi nơi | 2,70 | 1,25 | 3,95 |
| 100 GB mỗi nơi | 16,20 | 7,51 | 23,71 |

Giả định mỗi tài khoản còn nguyên hạn mức miễn phí, lượng request trong hạn, chưa thuế hoặc phí thanh toán. R2 Standard cho 10 GB-tháng đầu, 1 triệu thao tác nhóm A, 10 triệu nhóm B mỗi tháng. Vượt mức, 0,015 USD/GB-tháng, 4,50 và 0,36 USD/triệu thao tác, miễn phí băng thông ra trực tiếp. B2 cấp 10 GB đầu, 6,95 USD/TB mỗi tháng (30 ngày), tải ra miễn phí tối đa ba lần dung lượng trung bình tháng, sau đó 0,01 USD/GB. Bảng xấp xỉ theo 12 kỳ, chưa cộng DB dump, các phiên bản cũ và chi phí máy. Ở mức 25 GB, nếu tính bảo thủ không trừ 10 GB miễn phí bên B2 thì tổng 4,79 USD/năm. [Giá R2](https://developers.cloudflare.com/r2/pricing/) · [Giá B2](https://www.backblaze.com/cloud-storage/pricing?trk=public_post_comment-text)

Giữ bucket private, tắt public URL và chỉ cấp quyền cho ứng dụng trên đúng bucket. Chạy kiểm thử staging qua đường upload Laravel, tạo hai ảnh, dọn tệp tạm, mở qua API có quyền và kiểm tra truy cập ẩn danh bị từ chối. MediaPipeline truyền visibility private cho mỗi lần ghi, trong khi R2 không công bố hỗ trợ ACL đối tượng của S3. Cần xác minh adapter trong dự án với endpoint thật trước khi chốt. [Tương thích API S3 của R2](https://developers.cloudflare.com/r2/api/s3/api/)

Một bản sao độc lập nên lưu ảnh hoàn chỉnh tăng dần theo UUID, kèm manifest kích thước và SHA256 của từng JPEG, bản pg_dump -Fc mã hóa theo ngày, phiên bản ứng dụng và khóa giải mã giữ riêng. Loại media/.tmp khỏi bản sao. Cột sha256 hiện lưu hash ảnh gốc nên phải tính riêng hash hai tệp đầu ra khi backup. Dùng thông tin xác thực backup riêng, lưu nhiều mốc và kiểm thử restore vào DB/bucket cách ly. Ví dụ lưu 7 bản dump ngày + 4 tuần, bảo vệ khỏi ghi đè/xóa trong cửa sổ đã chọn và thử khôi phục hằng tháng. Chi phí DB bổ sung = dung lượng trung bình của các bản được giữ × đơn giá sau miễn phí. Chỉ áp dụng lock cho vùng backup, tránh giữ ảnh gốc tạm trái yêu cầu. [R2 bucket locks](https://developers.cloudflare.com/r2/buckets/bucket-locks/) · [B2 Object Lock](https://www.backblaze.com/docs/cloud-storage-object-lock)

Đĩa local tốn 0 đồng tiền dịch vụ bổ sung trong quota sẵn có, nhưng dùng chung dung lượng với database, log và website. cPanel đã dùng 2,69/6 GB, còn khoảng 3,31 GB ở thời điểm khảo sát. Mất máy hoặc xóa nhầm ảnh hưởng cả ứng dụng và dữ liệu, bản tar trên cùng máy không giúp phục hồi khi mất máy. Local chỉ phù hợp môi trường thử hoặc phương án tạm có ngoại lệ kiến trúc, bản sao ngoài máy và dư địa theo dõi được. Muốn giữ giao thức S3 trên máy sẵn có cần dịch vụ object storage riêng, đĩa bền vững, giám sát và sao lưu ngoài máy.

## Danh mục dịch vụ và DNS ngày 30/11/2026

Trang khách hàng AZDIGI đã đăng nhập hiện tổng 1 dịch vụ, danh sách hoạt động chỉ có AZ Pro Hosting V2 – AZ Pro 2 cho nhakho.vn. Không thấy VPS trong tài khoản này. IP dùng chung cPanel đã ghi nhận là 45.252.248.23. [Bảng điều khiển AZDIGI](https://my.azdigi.com/clientarea.php)

Resolver mặc định trả A 103.199.79.14 TTL 60 cho kho.nhakho.vn. Google Public DNS cả UDP và DoH trả NXDOMAIN, SOA ns1.matbao.vn. Cloudflare DNS trả NS1/2/3.TENTEN.CLOUD cho nhakho.vn, truy vấn trực tiếp ns1.tenten.cloud nhận REFUSED. Tra cứu PTR qua Cloudflare trả SERVFAIL. APNIC ghi dải 103.199.76.0–103.199.79.255 là MOBIFONECNTT-VN, VN. Dữ liệu hạ tầng mạng không xác định được người thuê IP, máy chạy dịch vụ gì hay ai có quyền vận hành. Cần đối chiếu delegation tại nhà đăng ký và zone có thẩm quyền, cùng hợp đồng/panel thể hiện IP trước khi dùng cho CRM. [RDAP APNIC](https://rdap.apnic.net/ip/103.199.79.14) · [Bản ghi A qua Google DNS](https://dns.google/resolve?name=kho.nhakho.vn&type=A)

### Cấu hình tên miền đã áp dụng ngày 30/11/2026

Theo lựa chọn dùng gói AZ Pro 2 hiện có, đã tạo subdomain kho.nhakho.vn trong cPanel với document root riêng ~/nhk-crm-web. Sau thao tác, DomainInfo xác nhận main_domain là nhakho.vn, addon_domains gồm demo.1945.vn và sub_domains gồm kho.nhakho.vn. Webroot mới chỉ có cấu hình chặn truy cập; mã staging và .env vẫn ở ngoài webroot. Chưa chuyển bản ghi DNS tại nhà cung cấp DNS. Resolver trên máy vận hành còn trả 103.199.79.14. Khi ép hostname về IP hosting 45.252.248.23, HTTP trả trang mặc định cPanel, HTTPS chưa có chứng chỉ khớp hostname. Cần xác minh virtual host đã phục vụ đúng thư mục trước khi chuyển DNS, sau đó xác minh TLS và hoàn tất UAT trên thiết bị thật.

Đã tạo bản ghi A kho tại Mắt Bão, giá trị 45.252.248.23, TTL 3600 ngày 30/11/2026. ns1.matbao.vn, ns2.matbao.vn, Google Public DNS và Cloudflare DNS đều trả đúng IP sau khi lưu.

### Mở trang đăng nhập CRM qua HTTPS

Virtual host kho.nhakho.vn đã dùng chứng chỉ Let's Encrypt. Riêng ~/nhk-crm-web phục vụ dist, robots.txt chặn index, X-Robots-Tag và một index.php chuyển cho Laravel ngoài webroot. HTTP chuyển về HTTPS, ngoại trừ đường xác minh chứng chỉ. Các route api, passkeys và user/passkeys đi vào Laravel. .env, php.ini và đường dẫn ẩn bị chặn. Bản .htaccess trước khi mở nằm trong ~/nhk-crm-staging/webroot-before-crm-access; khôi phục tệp đó sẽ đóng lại truy cập. Khi deploy dist, asset và thư mục public cần đọc được bởi LiteSpeed (tệp 0644, thư mục 0755); bí mật vẫn nằm ngoài webroot.

Đã cấp tài khoản Chủ do người vận hành xác nhận. Đăng ký passkey đầu tiên dùng lời mời 256 bit sinh ngẫu nhiên, chỉ lưu hash và user ID vào Laravel cache trong một giờ; bản QR chỉ được bàn giao trên máy người quản lý. URL dùng fragment để token không vào log HTTP. Server kiểm tra token, quyền Chủ, trạng thái active và chưa có passkey/thiết bị. Chỉ sau khi thư viện WebAuthn xác minh credential, giao dịch mới lưu passkey và duyệt thiết bị. Đăng nhập sau đó qua route passkey chuẩn. Muốn hủy lời mời trước hạn hãy xóa cache key first-owner-invite. Khi tài khoản đã có passkey hoặc thiết bị, luồng này đóng. Giữ QR ngoài Git, không ghi token vào nhật ký.

Bản công khai hiện nối với DB của môi trường staging như đã cài. Nghiệm thu đăng nhập bằng iPhone thật và nghiệm thu nghiệp vụ, sao lưu độc lập, khôi phục ảnh trước khi nhập dữ liệu chính thức.

### Cổng tiếp nhận thiết bị trên kho.nhakho.vn

Chạy migration của bản phát hành trước khi chuyển mã. Cổng mới mặc định mở. Giữ bản build nguyên vẹn tại `frontend/dist` ngoài webroot, cùng cấp thư mục với `backend`. Nếu dùng đường dẫn khác, đặt `CRM_SPA_ENTRY` bằng đường dẫn tuyệt đối tới `index.html` của bản build và làm mới cache cấu hình. Chỉ chép tài nguyên tĩnh (assets, icons, manifest, sw.js) vào webroot. Laravel đọc HTML bên ngoài webroot và trả trạng thái cổng cùng tài liệu với `Cache-Control: private, no-store`.

Trong `.htaccess` riêng của `~/nhk-crm-web`, giữ chính sách HTTPS, ngoại lệ ACME, chặn file ẩn và header noindex hiện có. Thay các quy tắc fallback về HTML bằng các quy tắc sau, sau các kiểm tra bảo mật và trước mọi ngoại lệ file/thư mục tồn tại. Front controller `index.php` của webroot tiếp tục nạp Laravel ngoài webroot.

```apache
RewriteEngine On
RewriteRule ^(?:index\.html)?$ index.php [L]
RewriteRule ^(?:api|passkeys|user/passkeys|enrollment|restore-owner)(?:/|$) index.php [L]
RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_FILENAME} !-d
RewriteRule ^ index.php [L]
```

Tắt cache HTML trên LiteSpeed/CDN cho hostname này và xóa HTML đã cache khi chuyển bản. Trước khi đóng cổng, Chủ đăng nhập trên thiết bị đang dùng và thử tải lại. Thiết bị cũ có fingerprint trình duyệt khớp bản ghi ACTIVE sẽ nhận cookie mới sau khi xác thực. Chủ được đăng ký bằng phiên bản cũ không lưu fingerprint cần dùng quy trình khôi phục Chủ. Sau khi đóng, kiểm tra trong trình duyệt riêng tư rằng `/` và `/index.html` đều trả 302 tới `https://nhakho.vn`, còn yêu cầu API chưa nhận diện trả 404 rỗng. Trên thiết bị đã nhận cookie, đăng xuất rồi tải lại để kiểm tra màn Face ID. Việc xóa cookie hoặc dùng trình duyệt khác cần tiếp nhận hoặc khôi phục lại thiết bị.

**Khôi phục máy Chủ.** Trên terminal riêng của máy chủ ứng dụng, chạy `php artisan crm:owner-recovery <email-của-Chủ>` trong thư mục backend. Liên kết trả về có hiệu lực 15 phút và chỉ dùng được một lần. Mỗi lần cấp liên kết mới sẽ hủy liên kết trước. Bàn giao trực tiếp cho Chủ, tránh lưu liên kết trong hệ thống ghi log hoặc nhóm chat. Nếu vẫn còn máy Chủ cũ, mở liên kết ngay trên máy đó và chọn **Xác nhận máy cũ bằng Face ID** để giữ nguyên passkey và thiết bị đang hoạt động. Khi mất máy, Chủ mở liên kết trên máy thay thế, tạo passkey rồi đăng nhập lại. Chỉ sau khi tạo passkey thành công, hệ thống thu hồi máy đang hoạt động, thay các passkey cũ và ghi lịch sử. Thao tác này sử dụng chính hồ sơ Chủ hiện có và dùng được khi cổng tiếp nhận đang đóng.

**Chuyển đổi thành viên.** Trong mục Quyền truy cập, Chủ bổ sung số điện thoại cho hồ sơ cũ. Khi duyệt yêu cầu có số mới, Chủ có thể liên kết với hồ sơ cũ chưa có số. Đối chiếu mã hiện trên máy người yêu cầu trước khi duyệt. Với hồ sơ mới, Chủ chọn vai trò trong Thành viên và thiết bị để cấp quyền nghiệp vụ. Thành viên cũ cần đăng nhập lại một lần để khởi tạo bộ đếm 5 phút. Giữ cổng mở cho đến khi các máy cần giữ đã đăng nhập lại thành công.

### Thông báo trạng thái sản phẩm

Thông báo nghiệp vụ được ghi riêng theo từng thành viên trong bảng `notifications`; chỉ tài khoản đang hoạt động và đã được gán vai trò mới nhận thông báo kho. Khi sản phẩm được tạm chốt, được nhả về đang bán, hoặc đơn được chốt, mọi thành viên đủ điều kiện đều nhận bản ghi thông báo, gồm cả người thực hiện. Backend vẫn giữ quyền đọc theo tài khoản và chỉ trả danh sách của người đang đăng nhập. API `/api/notifications` trả `unread_count` độc lập với giới hạn 50 bản ghi hiển thị để badge không bị thiếu số. Frontend cập nhật chuông khi mở ứng dụng, mỗi 20 giây, khi quay lại tab và ngay sau khi đánh dấu đã đọc. Web Push tiếp tục là tùy chọn riêng; thông báo trong ứng dụng không phụ thuộc quyền Push của trình duyệt.

Để phát hành thay đổi này trên AZDIGI: sao lưu các tệp backend sẽ thay, tải bản mới lên đúng thư mục Laravel ngoài webroot, chạy `php artisan optimize:clear`, build frontend tại thư mục nguồn rồi đồng bộ `index.html` và các asset có hash vào cả thư mục build riêng và webroot `assets`. Kiểm tra URL asset trong HTML và mã trạng thái HTTP trước khi kết thúc. Không chạy migration hoặc sửa dữ liệu CRM cho thay đổi thông báo này.

### Kích thước ảnh sản phẩm

Mọi ảnh mới tải lên được kiểm tra MIME, giải mã JPEG/PNG/HEIC/HEIF, xoay theo EXIF nếu cần, resize để cạnh dài không vượt quá 960 px, mã hóa lại JPEG chất lượng 84 để loại metadata, rồi mới lưu một tệp duy nhất trên private media disk. Ảnh nhỏ không bị phóng lớn. API dùng cùng tệp đã xử lý cho cả chế độ thumbnail và xem/tải ảnh đầy đủ. Tệp upload tạm bị xóa sau xử lý; ảnh đã lưu trước khi đổi giới hạn không tự resize hồi tố.

### Ma trận quyền sửa trường sản phẩm

`ProductFieldAccess` là danh mục trung tâm cho trường có thể chỉnh sửa theo vai trò. Migration `2026_12_01_130000_add_product_field_permissions` tạo permission key và cấp mặc định cho Chủ/Kế toán; không sửa hàng hóa. PATCH sản phẩm kiểm tra riêng mọi trường, còn giá giữ policy riêng và trạng thái/mã/người phụ trách giữ luồng riêng. API `GET /api/product-field-permissions` và `PUT /api/roles/{role}/product-field-permissions` chỉ dành cho Chủ; mỗi thay đổi có audit log. Quick view dùng `editable_fields` từ API để dựng form. Seeder đồng bộ quyền lõi nhưng giữ lại các permission `product.field.*`, vì vậy chạy seeder sau này không hoàn tác ma trận.

Khi thêm trường mới: cập nhật `ProductFieldAccess::definitions()`, thêm key tương ứng trong migration tiến tới, thêm validation/kiểu frontend và dùng `editable_fields` để trình bày. Nếu trường có invariant (giá, trạng thái bán, phân công), bổ sung policy nghiệp vụ bắt buộc; không cho phép ma trận bỏ qua policy đó.

### Quick view sản phẩm và chọn ảnh

Quick view vẫn là bottom sheet, giới hạn chiều cao 92svh, cuộn nội bộ và chừa safe area iPhone. Giá đăng/giá thu chỉ hiển thị khi API đã trả các trường tương ứng theo quyền. Hành động sản phẩm đặt ngang hàng, cao tối thiểu 44px; các trạng thái không có hành động thì không render thanh trống. Ảnh sản phẩm và ảnh spa dùng một nút chọn ảnh nhỏ với input file không ép camera, để trình duyệt thiết bị cung cấp lựa chọn nguồn. Ảnh chỉ nhận JPEG/PNG/HEIC/HEIF một ảnh mỗi lần và tiếp tục đi qua private media pipeline hiện tại. Phát hành frontend bằng quy trình đồng bộ `frontend/dist` được mô tả phía trên; không cần migration hoặc thay đổi schema.

**Phát hành 01/12/2026:** `frontend/dist/index.html` tham chiếu JS `assets/index-Bd0m_xsb.js` và CSS `assets/index-B7ZhmPHe.css`; cả hai trả 200 qua HTTPS. Header noindex vẫn có hiệu lực. Bản frontend đầy đủ trước phát hành ở `/home/erourxcg/nhk-crm-staging/deploy-backup-product-quick-view-20261201-141448`; bản ngay trước lần kích hoạt cuối ở `/home/erourxcg/nhk-crm-staging/deploy-backup-product-quick-view-final-20261201-141705`. Có thể rollback nhanh bằng cách khôi phục index và asset JS tương ứng từ thư mục backup; asset cũ không bị xóa.

### 2026-12-01 — Cập nhật ảnh, trạng thái và tài khoản thành viên

Vai trò `SELLER` vẫn là một vai trò duy nhất; nhãn trong trang quản trị hiển thị “Kinh doanh”. Tài khoản Nụ đã được Chủ mở khóa. Để đăng nhập, Nụ vẫn cần đăng ký thiết bị và chờ Chủ duyệt trước khi tạo passkey.

Ảnh trong danh sách và chi tiết mở trình xem lớn. Trình xem tải ảnh riêng tư qua API xác thực, cho tải JPEG đã chuẩn hóa và chỉ hiện thao tác thay ảnh nếu API trả quyền `cover_media_id`. Trong chi tiết, ảnh lớn đứng cạnh thông số; nút ảnh gọn cạnh ảnh mở bộ chọn của thiết bị. Tiện ích chung dùng biểu tượng có nhãn trợ năng; thao tác nghiệp vụ giữ chữ.

API sản phẩm trả `status_by` từ quan hệ người giữ/chốt hiện có. Danh sách hiển thị tên cùng trạng thái như “Liên tạm chốt” hoặc “Liên đã chốt”. Phạm vi lộ thông tin không rộng hơn quyền xem sản phẩm hiện tại. Không có migration hay thay đổi schema. Khi phát hành, sao lưu controller ProductController.php, webroot `index.html` và assets; chép asset có hash mới trước rồi thay index. Xác minh HTTP 200, API vẫn cần xác thực và `X-Robots-Tag` vẫn chặn lập chỉ mục; rollback bằng index/controller/assets từ bản sao lưu tương ứng.

**Bản production cuối:** JS `index-Bx3-477Z.js`, CSS `index-VJqqk_NV.css`. HTTPS trang và cả hai asset trả 200; GET `/api/products` không đăng nhập trả 401; `X-Robots-Tag: noindex, nofollow, noarchive` và `robots.txt` chặn thu thập. Không chạy migration. Backup ngay trước build cuối: `/home/erourxcg/nhk-crm-staging/deploy-backup-product-ui-final-20261201-145529`; backup trước phát hành đầu: `/home/erourxcg/nhk-crm-staging/deploy-backup-product-ui-20261201-145231`.

Thiết bị iPhone/Safari chưa được điều khiển trong phiên này, nên giao diện native của bộ chọn ảnh và thao tác Face ID chưa được xác nhận trực tiếp trên iPhone.

### 2026-12-01 — Tối giản thông số trong quick view

Quick view bỏ các thẻ ô riêng cho từng thông số. Giá, nhóm/thể loại, kích thước, số côn/búa và tình trạng dùng icon cùng nhãn/giá trị chữ lớn hơn trong một danh sách không viền. Khi chưa có ảnh, ô ảnh dùng nền nhẹ, khung nét đứt, icon máy ảnh và chữ “Chưa có ảnh”; quyền thêm ảnh giữ nguyên. Chỉ đổi frontend/CSS, không đổi API, database hay quyền. Khi phát hành, sao lưu webroot index/assets, chép asset mới trước và index sau cùng; kiểm tra trang/asset HTTPS trả 200, API 401 khi chưa đăng nhập, và giữ nguyên header noindex. Chưa nghiệm thu trực quan trên iPhone trong phiên này.

**Phát hành 01/12/2026:** JS `index-SuexAEjV.js`, CSS `index-h8AwdRtb.css`; trang và asset HTTPS 200, API chưa đăng nhập 401, noindex còn hiệu lực. Bản sao lưu ngay trước phát hành: `/home/erourxcg/nhk-crm-staging/deploy-backup-product-specs-20261201-151537`.

**Điều chỉnh theo ảnh phản hồi:** Ảnh chi tiết chiếm gần 46% chiều rộng nội dung (tối đa 220px); bỏ icon thông số; các nhãn và giá trị nằm liền dòng, ví dụ “Kích thước: —”. Phát hành frontend `index-B6WQsoSh.js` / `index-B7RkG8-s.css`; trang/assets HTTP 200, API 401 khi chưa đăng nhập, header noindex vẫn có. Backup trước phát hành: `/home/erourxcg/nhk-crm-staging/deploy-backup-product-specs-inline-20261201-182209`.

**Bố trí giá:** Giá hiển thị ngay dưới ảnh. Giá đăng chỉ hiện số tiền, bỏ tiền tố “Giá đăng”; giá thu (nếu API trả theo quyền) vẫn có nhãn để phân biệt. Quyền xem giá không đổi.

**Phát hành 01/12/2026:** JS `index-DxlOaSx9.js`, CSS `index-C6_JaXym.css`; trang/assets HTTPS 200, API chưa đăng nhập 401, noindex còn. Backup `/home/erourxcg/nhk-crm-staging/deploy-backup-product-price-under-image-20261201-182830`.

### 2026-12-01 — Web Push nêu người thao tác và sản phẩm

Các sự kiện tạm chốt, nhả tạm chốt và chốt đơn đặt nội dung Push riêng trong `notifications.data.push`. Tiêu đề ghi tên người thao tác; nội dung ghi mã và tên sản phẩm. Đơn nhiều hàng liệt kê tối đa ba sản phẩm và số lượng còn lại. WebPushNotifier giữ nội dung chung cho các loại thông báo khác để không đưa dữ liệu tài chính lên màn hình khóa. Người nhận không đổi.

Trước cập nhật, production có Web Push tắt, không có VAPID keys và không có subscriptions. Đã sinh cặp VAPID trên hosting, bật `WEB_PUSH_ENABLED`, đặt `.env` về mode 600 và xóa config cache. Giá trị khóa không ghi vào tài liệu hoặc Git. Backup chứa `.env` trước khi thêm khóa ở `/home/erourxcg/nhk-crm-staging/deploy-backup-push-actor-20261201-180838`. Không migration. Sau triển khai, cấu hình bật và hai khóa có mặt; chưa có device subscription. Mỗi thành viên cần mở mục Thông báo và bấm “Bật thông báo trên máy này” trên từng trình duyệt/thiết bị, rồi cho phép thông báo trong iOS/Chrome. Web Push không gửi tới thiết bị chưa đăng ký.
### 2026-12-01 — Định danh số điện thoại và vòng đời thiết bị

Số điện thoại sau chuẩn hóa là định danh tài khoản cố định, duy nhất. Chỉ được gán khi hồ sơ chưa có số; không cho sửa số đã gắn. Chỉ mục UNIQUE trên `users.phone` tiếp tục là chốt cuối để chống hai yêu cầu đồng thời. Passkey thuộc về tài khoản; thiết bị được duyệt là một trình duyệt/hồ sơ. Mỗi tài khoản có tối đa một thiết bị `ACTIVE` và một yêu cầu máy chưa xử lý tính chung giữa hai luồng đăng ký bằng số điện thoại và yêu cầu từ phiên đăng nhập. Chủ phải duyệt đúng snapshot máy đang hoạt động; nếu snapshot cũ, API trả `409` và không thay đổi trạng thái.

Quy trình thay máy: thành viên xác nhận số đã gắn → yêu cầu trên trình duyệt mới → Chủ xác nhận tài khoản và máy cũ → duyệt yêu cầu → trình duyệt mới tạo passkey hợp lệ → cùng giao dịch kích hoạt máy mới, thu hồi máy cũ, kết thúc yêu cầu cạnh tranh, tăng phiên bản bảo mật, xóa session cũ và ghi audit. Nếu xác minh passkey thất bại, máy cũ vẫn dùng được. Thiết bị `REVOKED` và passkey cũ được lưu làm lịch sử, không xóa cứng. Sau khi tạo passkey thành công, trình duyệt chuyển về màn đăng nhập để thành viên dùng Face ID/passkey trên thiết bị vừa duyệt. Các máy Chủ cũng tuân theo quy tắc một máy hoạt động.

Migration `2026_12_01_190000_enforce_single_active_device_and_identity_snapshot` bỏ ngoại lệ `owner_parallel`, tạo ràng buộc duy nhất một máy hoạt động và lưu snapshot máy trong yêu cầu đăng ký. Trên MariaDB, migration giữ thêm index `approved_devices_user_id_index` để foreign key tiếp tục được hỗ trợ khi thay generated unique index. Khi xử lý dữ liệu cũ, migration chọn máy `ACTIVE` có `last_seen_at` mới nhất (sau đó `approved_at`, ID), giữ yêu cầu chờ mới nhất và ghi audit cho các yêu cầu/thiết bị cũ bị thu hồi. Không đổi số điện thoại, passkey hay thông tin nghiệp vụ.

**Phát hành production:** Bản backup riêng, ngoài webroot, tại `/home/erourxcg/nhk-crm-staging/deployment-backups/identity-20261201-133242`. `database.sql.gz` là mysqldump MariaDB nhất quán (35 bảng; `gzip -t` đạt); `release-files.tar.gz` chứa mã và HTML/assets cũ. Hai file có quyền truy cập riêng 0600, thư mục 0700. Chưa thử nạp dump vào schema độc lập, do đó backup đã kiểm tra nén/nội dung nhưng chưa kiểm chứng phục hồi đầu-cuối.

Migration đã chạy thành công. Chủ chỉ còn thiết bị ID 17 (lần hoạt động gần nhất); các thiết bị 1, 2, 3, 4, 5, 18 được thu hồi và lưu lịch sử. Thiết bị Chủ 20 cũ hơn được thu hồi; yêu cầu 21 mới hơn vẫn chờ xử lý. Thành viên user ID 3 vẫn có đúng một máy hoạt động ID 19. Hệ thống còn 9/9 số đã gán và duy nhất. Bảy sự kiện thu hồi trong đợt chuẩn hóa có audit. Không chỉnh DNS, `.env`, domain chính hoặc website `demo.1945.vn`.

Frontend phát hành `index-BG77uLKI.js` và `index-C6_JaXym.css`. Laravel dùng `config('app.spa_entry')` tại `/home/erourxcg/nhk-crm-staging/frontend/dist/index.html`; asset URL được phục vụ từ `/home/erourxcg/nhk-crm-web/assets`. Khi cập nhật phải thay asset trước rồi thay HTML ở cả thư mục build lẫn webroot. HTTPS trả 200, asset mới trả 200, `/api/products` không đăng nhập trả 401, trang và `robots.txt` có `X-Robots-Tag: noindex, nofollow, noarchive`. Resolver trên host phân giải `kho.nhakho.vn` về `45.252.248.23` và truy cập HTTPS thường trả 200. Resolver của môi trường triển khai cục bộ không phân giải được nên kiểm tra thêm với SNI ép vào IP hosting; không thay bản ghi DNS.

Rollback mã: khôi phục các tệp backend, `frontend/dist/index.html`, webroot `index.html` và asset cũ từ `release-files.tar.gz`, rồi `php artisan optimize:clear`. Nếu cần đảo schema, chỉ rollback migration này sau khi kiểm tra tương thích; bản rollback không khôi phục các máy đã bị thu hồi. Phục hồi toàn bộ DB từ dump sẽ đưa dữ liệu về thời điểm backup và có thể làm mất các ghi nhận phát sinh sau đó, nên phải dừng ghi và đối soát trước khi làm.

### Kho hàng ngày 01/12/2026

Migration 2026_12_02_000001_inventory_interactions thêm lịch sử ghi chú, thời hạn giữ và bộ đếm mã khởi tạo từ mã số lớn nhất. Yêu cầu tạm chốt cũ không có thời hạn. Cron của tài khoản hosting chạy php artisan crm:expire-holds mỗi phút. Bản sao các tệp trước phát hành và crontab trước thay đổi nằm ngoài webroot tại ~/nhk-crm-staging/stock-release.gt6ZCx. Giao diện dùng index-C-urNQ6z.js và index-CKqIWZul.css. Khi quay lại giao diện cũ, giữ bảng ghi chú và mã đã cấp để bảo toàn dữ liệu.

### Nhập hàng theo lô và thời hạn tạm chốt

Bản index-DkAOHFxs.js dùng quan hệ products.lot_id hiện có. Mỗi lần nhập tạo một dòng lots có mã riêng, ngày nhập và tên chủ hàng ở display_name. Giao diện chọn lại lô theo ID khi nhập nhiều sản phẩm. Kho lưu trong attributes.warehouse. API tạo sản phẩm xử lý ảnh qua MediaPipeline trong giao dịch tạo hàng. Notification trong app và Web Push dùng số ngày do ReservationService đã lưu. Bản sao mã và HTML trước phát hành ở ~/nhk-crm-staging/lot-release.aMQyUJ/before.tgz. Không cần migration.

### Hiển thị thời hạn tạm chốt và lịch sử ghi chú

Bản index-BEkc9WBq.js và index-CHqfE_fw.css lấy thời điểm hết hạn UTC từ lượt giữ đang hoạt động. Số ngày còn lại làm tròn lên theo khoảng 24 giờ. Lượt giữ cũ chưa có hạn chỉ hiện người giữ. Ghi chú đọc lại khi mở chi tiết và khi cửa sổ nhận focus. Bản sao trước phát hành nằm tại ~/nhk-crm-staging/hold-notes.XRjXDM/before.tgz. Bản này không cần migration.

### Chi tiết sản phẩm và ảnh sau spa

Bản index-PVwg3722.js / index-TLjXPKIP.css hiển thị lịch sử ghi chú trong chi tiết dưới các thao tác đơn hàng. Khung lịch sử cao tối đa 32dvh hoặc 16rem, phần nhập nằm ngoài vùng cuộn. Thao tác spa vỏ dùng quyền maintenance.manage trong chế độ sửa. Ảnh cuối chi tiết lấy từ sự kiện BODY_SPA gần nhất có media_id. Bản sao trước phát hành nằm tại ~/nhk-crm-staging/detail-spa.6BFU5W/before.tgz. Không cần migration.

### Thông báo hoạt động sản phẩm
Chuông và Web Push loại tài khoản thao tác trước khi tạo thông báo. Ghi chú mới báo tên người viết, sản phẩm và trích đoạn cho thành viên có quyền xem sản phẩm. Thay đổi giá báo cho người được xem loại giá đã sửa. Các cập nhật thông tin cơ bản không gửi thông báo chung. Push chỉ gửi sau khi giao dịch hoàn tất. Bản sao trước phát hành nằm tại ~/nhk-crm-staging/product-notices.Sfx7o4/before.tgz.

### Làm vỏ và bảo dưỡng trong phần sửa sản phẩm

Bản giao diện `index-apk4AjuO.js` đã được xác minh qua HTTPS tại kho.nhakho.vn. Phần sửa dùng một ảnh sản phẩm và ô chọn Đã làm vỏ. API cập nhật sản phẩm ghi thay đổi làm vỏ và người bảo dưỡng trong cùng giao dịch với thông tin sản phẩm. Lịch sử bảo dưỡng lưu người thực hiện bảo dưỡng, người cập nhật và thời điểm ghi nhận. Bản phát hành dùng bảng lịch sử hiện có, không cần migration. Khi rollback cần khôi phục đồng bộ backend và frontend từ bản sao trước phát hành trong `~/nhk-crm-staging/case-person.*`.

### Thanh toán bảo dưỡng
Bản index-_SBY0qjw.js hiển thị người bảo dưỡng và trạng thái sửa pha ở thẻ kho và chi tiết. Migration 2026_12_02_000002_add_maintenance_payment bổ sung cờ paid trên từng sự kiện bảo dưỡng, mặc định chưa thanh toán. Thay người tạo lượt mới. Thay trạng thái thanh toán yêu cầu quyền maintenance.manage, kiểm tra đúng lượt và ghi audit log. Bản sao mã và HTML trước khi triển khai ở ~/nhk-crm-staging/maintenance-payment.EJTz44/before.tgz. Khi quay lại bản trước, giữ cột paid để bảo toàn các cập nhật.

### Nhãn Spa
Bản giao diện index-DkoTU8Pw.js hiển thị Đã Spa hoặc Chưa Spa. Bản sao HTML trước phát hành ở ~/nhk-crm-staging/spa-label.PyZeoZ/before.tgz.

### Chốt đơn với thông tin tùy chọn và lịch sử sản phẩm
Bản index-s2HiVbkb.js và migration 2026_12_02_000003_optional_order_details đã phát hành trên AZDIGI. Thông tin liên hệ lưu theo từng đơn. Tiền thu hộ ở orders.cod_amount là số nguyên đồng hoặc null và là mặc định khi tạo giao hàng. Giá bán thực tế có thể để trống. Tạo đơn, tạm chốt, bỏ giữ và hết hạn ghi lịch sử trong cùng giao dịch với trạng thái sản phẩm. Cron hết hạn hiện có tiếp tục chạy. Chỉ ghi sự kiện mới kể từ phát hành.

Bản sao trước triển khai gồm before.tgz và db.sql.gz trong ~/nhk-crm-staging/order-contact.J7ryxH ngoài webroot. Đã kiểm tra gzip. Khi rollback mã, khôi phục các file theo đúng thư mục và giữ schema hiện tại để bảo toàn đơn đã chốt thiếu thông tin.

### Lối vào CRM ngày 02/12/2026
Middleware EnforceDeviceAdmission lọc lượt mở trang HTML trên host kho.nhakho.vn trước bước duyệt máy. Cho phép nhận diện Safari iOS và Web Clip iOS, trả 302 đến https://nhakho.vn/ cho Chrome và trình duyệt máy tính. Đây là quy tắc điều hướng theo User-Agent. Quyền truy cập dữ liệu vẫn dựa vào phiên và máy đã duyệt. Bản sao middleware trước phát hành ở ~/nhk-crm-staging/browser-navigation.jkPcq6/before.php. Kiểm tra HTTPS với các chuỗi nhận diện tương ứng cho kết quả 302, 302, 200, 200 và API chưa đăng nhập trả 401.

### Giao nhận, quyền từng tài khoản và sổ quỹ ngày 02/12/2026

Migration 2026_12_02_000004_order_settlement bổ sung trạng thái xử lý cho đơn, quyền hạn chế theo tài khoản, hai quỹ, báo nộp và nhật ký thu–chi. Bản frontend dùng index-Dq0HfSti.js và index-Brq16RbC.css. Danh sách Đơn dùng ngày chốt hoặc ngày bán (thời điểm giao khách). Kho sắp giá đăng, số côn, số búa và ngày nhập của lô trên máy chủ trước khi phân trang. Trường trống xếp sau.

Bốn vai trò có quyền xem bảng đơn. Người bán phụ trách và người giao được phân công thấy liên hệ, thu hộ, được báo nộp và xác nhận giao. Chủ và Kế toán xử lý đối soát và quỹ. Chủ có thể hạn chế quyền chốt, thao tác giao/báo nộp, quản lý quỹ theo từng tài khoản trong phạm vi vai trò. API xác minh quyền và quan hệ với đơn ở máy chủ. Quyền mới có hiệu lực cho yêu cầu tiếp theo. Mở lại CRM để cập nhật tab.

Khởi động sổ bằng số tiền thực tế của từng quỹ tại cùng một thời điểm chốt. Nhập cả số dư bằng 0 nếu quỹ thực sự bằng 0. Trước khi mở, giao và báo nộp vẫn dùng được. Chỉ nhận tiền sau khi đã ghi số dư đầu kỳ. Không ghi thêm khoản đã tính vào số dư đầu kỳ. Đơn trước ngày phát hành nằm trong Đối soát đơn cũ nếu đã chốt hoặc đã bán và chưa có phiếu nhập quỹ cũ. Đối chiếu chứng từ trước khi chuyển đơn sang luồng mới. Tại thời điểm kiểm tra có một đơn như vậy, hai quỹ chưa mở và không có dòng nhật ký tiền.

Báo nộp gắn người nộp. Phiếu nhận gắn người nhận, đơn và quỹ. Một đơn có thể thu nhiều lần qua nhiều quỹ. Phiếu chuyển quỹ tác động đồng thời hai số dư. Phiếu đảo liên kết phiếu gốc. Hàng hoàn và hoàn tiền là hai thao tác riêng biệt. Khóa theo đơn, khóa quỹ và ràng buộc duy nhất bảo vệ việc nhận lại cùng báo nộp. API nhập quỹ/đánh dấu bán theo quy trình cũ từ chối đơn đã chuyển sang quy trình mới.

Đã đối chiếu SHA-256 các file trước khi cập nhật. Backup riêng ngoài webroot tại ~/nhk-crm-staging/order-settlement.id89AZ gồm before.tgz, previous-web.html, db.sql.gz và manifest. Đã kiểm tra nén bản dump. Khi rollback mã cần tạm dừng ghi, khôi phục before.tgz vào nhk-crm-staging và previous-web.html vào webroot, xóa cache Laravel. Giữ schema, phiếu tiền và báo nộp. Nếu đã phát sinh giao dịch mới, khóa các thao tác nhập quỹ cũ đến khi đối soát vì mã cũ không hiểu trạng thái mới. Không khôi phục đè DB chỉ để quay lại giao diện cũ.

### Thông báo, lịch sử đơn và menu 02/12/2026
Bản index-CAjRTm9G.js / index-C7iXD-x9.css. Chuông và push dùng cùng tập người nhận theo đơn, loại người thao tác. Push gửi sau commit, gồm tên người thao tác, sản phẩm và mã đơn. Chứng từ tài chính nội bộ có thông báo riêng cho người có quyền sổ quỹ. Nhật ký trên đơn đọc các audit hiện có theo quyền; các cập nhật mới cũng lưu ghi chú cho từng sản phẩm thuộc đơn. Notification mở theo ID qua bộ lọc máy chủ; lịch sử sản phẩm hiển thị mới nhất trước. Menu Tôi chứa quản lý truy cập của Chủ. Không cần migration hoặc chạy lại sự kiện cũ.
Đối chiếu SHA-256 trước cập nhật; bản sao mã và frontend riêng ở ~/nhk-crm-staging/order-activity.9uTTuX/before.tgz và web-before.tgz. Khôi phục tương ứng vào nhk-crm-staging và nhk-crm-web, xóa cache Laravel. Đã kiểm tra trang với tham số order, asset, service worker và phản hồi 401 của API không có phiên đăng nhập.

### Thiết kế giao diện điện thoại
Bản index-CWhxzcxP.js và index-Dkuth0kE.css thay đổi bố cục Đơn, Kho và Thông báo cùng các điều khiển dùng chung. Build, typecheck, lint và kiểm tra trình duyệt với dữ liệu mẫu ở 320, 390, 430 px đạt. Đã đối chiếu các asset qua HTTPS. Để rollback, khôi phục before-private.html và before-web.html ở ~/nhk-crm-staging/mobile-design.ANbOMU về frontend/dist/index.html và ~/nhk-crm-web/index.html tương ứng.

### Bàn giao tiền, bảo dưỡng và biểu tượng iPhone · 02/12/2026

Bản phát hành dùng bundle index-gEiXE-wf.js và migration 2026_12_02_000005_handoff_people. Báo nộp lưu người nhập, người giao và người nhận. Nếu người nhập là người nhận có quyền quỹ, xác nhận bàn giao ghi thu trong cùng giao dịch. Nếu ghi cho người nhận khác, khoản tiền chờ người đó xác nhận. Khi nhận thiếu phải ghi lý do, phần còn lại thành báo nộp đối soát liên kết với báo ban đầu. Phiếu cũ chưa chỉ định người nhận giữ quy trình kế toán hiện có. Thay đổi Spa, bảo dưỡng và thanh toán bảo dưỡng được ghi vào ghi chú sản phẩm. Đánh dấu đã thanh toán bảo dưỡng chỉ cập nhật tình trạng, kế toán lập phiếu chi khi cần hạch toán.

Tên màn hình chính dùng Tăng tốc trong HTML và manifest. Biểu tượng nằm ở frontend/public/app-icons/tang-toc-runner-{180,192,512}.png. Khi đổi hình tiếp, dùng tên tệp mới và cập nhật HTML, manifest và sw.js cùng lúc. Kiểm tra HTML qua DeviceAdmission::shell() trên hosting và đối chiếu từng ảnh qua HTTPS. Khi đóng đăng ký, truy cập từ thiết bị lạ sẽ chuyển hướng ở trang chủ.

Bộ kiểm thử MySQL đạt 91/91. Frontend lint, typecheck và build đạt. Lần triển khai đầu tự phục hồi code do kiểm tra trang chủ từ thiết bị chưa được duyệt. Bản sao DB trước migration ở ~/nhk-crm-staging/handoff-icon.jXC6Nm/db.sql.gz. Lần triển khai thành công lưu bản trước ở ~/nhk-crm-staging/handoff-icon.n1Na2U. Khi quay lui ứng dụng, phục hồi before.tgz ở thư mục staging, đồng bộ index.html, manifest.webmanifest và sw.js sang webroot, xóa cache Laravel và giữ schema bổ sung để bảo toàn các giao dịch mới.

### Quản lý máy trong trang Cấp máy · 02/12/2026

Chủ chọn thành viên, mở “Quản lý máy của thành viên” rồi chọn dọn máy đã thu hồi hoặc xóa tất cả máy để cấp mới. Đặt lại toàn bộ sẽ xóa đăng ký thiết bị, passkey phía CRM, đăng ký push và phiên của thành viên, đồng thời hủy lời mời chưa dùng và yêu cầu đang chờ. Thao tác giữ tài khoản và lịch sử nghiệp vụ, lưu audit trong cùng giao dịch, chặn chọn tài khoản Chủ. Không thể xóa bản sao passkey trên điện thoại từ máy chủ. Bản sao mã nguồn trước phát hành lưu trong thư mục staging riêng member-device-cleanup.18jzbV.

### Cấp máy bằng QR · 02/12/2026

Trang Cấp máy của Chủ hiển thị mã QR cho liên kết mời dùng một lần. Mã được vẽ trên thiết bị của Chủ bằng tệp enrollment-static/qr-v1.js cùng tên miền. Camera trên máy mới mở liên kết để gửi yêu cầu như trước. Nút Chia sẻ lời mời phục vụ cấp máy từ xa. Thời hạn, ràng buộc thành viên và bước duyệt giữ theo quy trình cấp máy. Bản sao controller trước cập nhật nằm trong thư mục staging invite-qr.m6rN2g.

### Quyết toán, cọc và chốt thay ngày 02/12/2026

Đã triển khai bundle index-4mh7Jvad.js với migration bổ sung orders.agreed_total nullable. Đơn cũ chưa xác nhận tổng tiếp tục dùng quy trình hiện tại. Kế toán chọn đơn, xác nhận tổng tiền khách phải trả trước khi ghi khoản trả trước; hệ thống giảm COD và liên kết phiếu vào quỹ đã mở. Đảo phiếu cọc tính lại COD và điều kiện hoàn tất. Hủy trước giao giải phóng sản phẩm, còn số đã nhận thì xử lý hoàn tiền ở đơn đã hủy. Tab Đơn giới hạn lịch sử ngoài danh sách chờ giao theo người tham gia. Kế toán hoặc Chủ có thể chọn người bán khi chốt. Xác nhận thanh toán bảo dưỡng yêu cầu quyền tài chính của Chủ/kế toán.
 
Bản sao trước phát hành trên hosting nằm ở nhk-crm-staging/finance-round.44KON0, gồm before.tgz và db.sql.gz. Quay lui ứng dụng bằng mã/HTML trước phát hành và giữ schema bổ sung. Nếu đã có phiếu DEPOSIT, ngưng ghi quỹ khi quay lui cho đến khi phiên bản đang phục vụ hiểu nghiệp vụ cọc. Đã xác minh 95 bài test/707 xác nhận trên MySQL thử, lint, typecheck, build, migration và bundle HTTPS. Số dư đầu kỳ và tình trạng đơn cũ cần người giữ quỹ đối chiếu trực tiếp.

## Bản vận hành ngày 03/12/2026

Bản production mang mã `20261203-B3_t0zNt`, dùng bốn migration bổ sung 000007–000010. Các tệp được ghép trên phiên bản đang phục vụ và kiểm tra SHA-256 trước khi thay. Bản sao mã trước cập nhật, cơ sở dữ liệu trước migration và danh sách tệp nằm trong thư mục riêng `~/nhk-crm-staging/workflow-release.3SW3Z5h4`. Bản sao của lần cập nhật giao diện và phân quyền kế tiếp nằm ở `~/nhk-crm-staging/workflow-final.eevSzWpi/rollback.tgz`. Để quay lại lần cập nhật cuối, bật bảo trì, khôi phục gói mã này tại thư mục ứng dụng, đồng bộ frontend/dist/index.html sang webroot, xóa cache và mở lại. Giữ dữ liệu nghiệp vụ và các bảng bổ sung khi quay lại mã. Việc phục hồi toàn bộ database cần đối chiếu mọi giao dịch phát sinh sau thời điểm sao lưu.

MariaDB thử nghiệm đạt 99 bài và 774 xác nhận. Kiểm thử frontend gồm lint, TypeScript và build Vite. Đã đọc được bảng đơn, sổ quỹ, công thợ và báo cáo lô bằng controller trên hosting. Kiểm tra trên iPhone thật với từng vai trò vẫn cần phiên đăng nhập của người dùng.

Đã ghép 246 sản phẩm vào 5 lô từ CSV theo mã và tên. Có 62 dòng nguồn trống lô. Khi chạy lại, dùng `php artisan crm:match-source-lots /duong-dan-rieng/nguon.csv` để đối chiếu, thêm `--apply` để ghi các mã khớp đang trống lô. Phiên bản cron ghi lần nhả giữ thành công vào workflow_job_runs mỗi phút. Kế toán nhập số dư mở quỹ thực tế và xác minh đơn cũ trước khi ghi nhận thu chi.

Sau lần nhập ảnh, production có 300/308 sản phẩm có ảnh. Trong 300 file ứng viên, bộ nhập gắn 293 ảnh, bỏ qua 5 mã đã có ảnh và 2 tên không khớp. Bảy ảnh có trước được giữ nguyên. Kiểm tra cả 300 file private thành công, tổng 43.558.072 byte và cạnh dài nhất không vượt 960 px. Tám mã còn thiếu ảnh là 643, 656, 1323, 1357, 1372, 1399, 1418, 1422. Các liên kết nguồn tương ứng trong bản CSV toàn kho cũ trả HTTP 410.

## 03/12/2026 · Lô hàng, vị trí và push

Phiên bản `20261203-Bb9PSNAQ`. Trong **Kho → Lô hàng**, kế toán và Chủ có thể lập lô theo ngày nhập và chủ hàng. Khi tạo sản phẩm qua giao diện phải chọn lô, chọn vị trí và có thể nhập ghi chú nơi cất. Trong phiếu sửa sản phẩm, chọn lô từ danh sách có ngày. Nơi cất được chỉnh trong chi tiết sản phẩm. Thay đổi vị trí lưu lịch sử và kiểm tra phiên bản để tránh hai người ghi đè. Khi đơn chuyển sang đang giao, hệ thống chuyển chiếc đi giao sang vị trí vận chuyển. Khi giao xong hoặc nhận hoàn, hệ thống ghi rõ sự kiện trong vị trí Khác. Đơn khách lấy tại kho giữ vị trí hiện tại cho đến khi giao xong.

Dữ liệu lúc phát hành gồm 5 lô, 62 sản phẩm thiếu thông tin lô nguồn và 308 sản phẩm chưa xác nhận vị trí. Push gắn với máy đã duyệt, dọn đăng ký nhận phản hồi 404/410 và giữ đăng ký khi gặp lỗi mạng tạm thời. Một đăng ký cũ chờ ứng dụng mở lại để xác nhận liên kết. Bộ test MariaDB đạt 100 bài với 783 xác nhận; lint, typecheck và build đạt. Đã kiểm tra mã phiên bản, quyền kế toán và cấu hình bật push trên hosting. Chưa nghiệm thu việc iOS hiển thị thông báo thật sau lần phát hành này.

Gói mã trước phiên bản và bản sao DB trước migration nằm trong `~/nhk-crm-staging/locations.sXJIl1GX`, ngoài webroot. Quay lại mã bằng before.tgz trong thư mục này, đồng bộ index.html ra webroot rồi xóa cache và mở lại Laravel. Giữ các cột bổ sung khi rollback mã.

### 03/12/2026 · Giao diện iPhone

Bản `20261203-Do9mYTEX` cập nhật HTML, JavaScript và CSS. Đã đối chiếu cả hai bản index trước khi phát hành, kiểm tra HTML qua DeviceAdmission và so sánh từng tệp JS/CSS qua HTTPS. Bản trước là `20261203-Bb9PSNAQ`. Thư mục riêng trên hosting `~/crm-iphone-ui.Q5JM8d` chứa previous.html và previous.id. Để quay lui, thay nguyên tử cả frontend/dist/index.html và ~/nhk-crm-web/index.html bằng previous.html, sau đó khôi phục backend/RELEASE_ID từ previous.id. Giữ cả hai bộ assets để các phiên đang mở tiếp tục hoạt động.

Đã chạy typecheck, build, lint và kiểm tra 5 tab với dữ liệu mô phỏng ở chiều rộng 320/390/430 px. Nút lưu dùng ảnh riêng tư đã tải trong trình xem, gửi một File qua Web Share. Việc lưu cuối cùng vào thư viện do người dùng xác nhận trên iPhone. Bước chọn Lưu hình ảnh trong iOS chưa được kiểm thử trên máy thật.

### 03/12/2026 · Người thực hiện và người cập nhật

Bản 20261203-B20KPsp2 bổ sung tạm chốt thay, xác nhận đơn của người đang giữ và ghi tên kế toán cập nhật. Danh sách nhận sự kiện sản phẩm dựa trên tài khoản có hoạt động hoặc được giao việc liên quan, sau đó áp dụng quyền xem của sự kiện. Phiếu quỹ độc lập và duyệt thiết bị dùng tuyến thông báo riêng. Báo nộp đã chỉ định người nhận vẫn cần chính người nhận xác nhận. Các ghi chú mới phân biệt người thao tác thực tế với người nhập thay. Lịch sử cũ dùng chứng từ đã lưu.

Đã chạy 101 test MariaDB với 792 khẳng định, typecheck, build và lint. Kiểm tra trên hosting gồm so sánh checksum trước khi ghi, truy vấn đọc thử qua ProductParticipants, kiểm tra HTML ứng dụng và nội dung asset qua HTTPS. Bản trước là 20261203-Do9mYTEX. Bản sao riêng tại ~/crm-participants.IMEiJj gồm previous-backend.tgz, previous.html và previous.id. Khi quay lui, đưa ứng dụng vào bảo trì, giải nén bản PHP trước vào thư mục staging, khôi phục HTML tại hai thư mục đang phục vụ và RELEASE_ID rồi chạy artisan up. Bản này không có migration.

### 03/12/2026 · Thông báo hàng tự do và tạo chốt

Đã phát hành 20261203-team-alerts. Thành viên đang hoạt động có quyền thông báo nhận cập nhật hàng tự do, tạm chốt, chốt mới và nhả giữ. Loại người bấm cập nhật. Thông báo chung về sản phẩm chỉ ghi mã và tên khi thành viên không có quyền xem chi tiết tương ứng. Sau khi chốt, các sự kiện đơn hàng dùng quy tắc người liên quan. MariaDB thử nghiệm đạt 102/102 test, 798 khẳng định. Bản sao để quay lui trên hosting nằm tại ~/crm-team-alerts.biPatc gồm previous.tgz và previous.id. Khôi phục hai tệp trong chế độ bảo trì từ thư mục staging rồi chạy artisan up.

### 03/12/2026 · Trang Kho trên iPhone

Bản 20261203-BTzRwuj5 gom tìm kiếm, nhóm đồng hồ, phạm vi hiển thị và sắp xếp vào một cụm. Chiều rộng ảnh danh sách nhân 1,2 bằng CSS. Đã kiểm tra build, lint, kích thước ảnh ở 320/390/430 px và tệp phát hành qua HTTPS. Bản trước 20261203-team-alerts. Bản sao index và RELEASE_ID nằm trong ~/crm-stock-layout.L6FEe5 để quay lui theo quy trình giao diện.

- 03/12/2026 · Bản 20261203-BBIuIvhv tăng thêm 20% chiều rộng hiển thị ảnh trên thẻ danh sách Kho. Đã đo ở 320, 390 và 430 px, chạy build và lint, đối chiếu asset trên HTTPS. Bản quay lui 20261203-BTzRwuj5 nằm tại ~/crm-stock-width.g45wmr.

### 03/12/2026 · Ảnh xem trước cho danh sách

Đã chuẩn bị mã tạo tệp riêng thumbnail.jpg tối đa 420px và lệnh `php artisan media:product-previews` để bổ sung ảnh bìa cũ đang dùng chung tệp, cùng tải ảnh danh sách theo vùng nhìn thấy. Ảnh chi tiết vẫn là detail.jpg 960px. Build, lint và 102 test SQLite đã qua (99 đạt, 3 bỏ qua). Cập nhật file backend/frontend ở local đã sẵn sàng nhưng lần chạy triển khai hosting bị auto-review chặn do giới hạn sử dụng. Vì vậy chưa chạy lệnh backfill, chưa tạo thumbnail cho 300 ảnh production và chưa cập nhật giao diện đang chạy. Cần tiếp tục sau khi quyền chạy lệnh hosting khả dụng.

03/12/2026 · Đã phát hành 20261203-BWgouzCu và chạy media:product-previews trên hosting. Đã kiểm tra 302/302 ảnh sản phẩm có JPEG riêng tối đa 420 px và tệp chính tồn tại. Tổng dung lượng thumbnail 9.309.212 byte, ảnh chính 43.741.377 byte. Đã đối chiếu JS qua HTTPS. Bản sao metadata và phiên bản trước nằm ở ~/crm-preview-final.i6vRuC/previous. Bước sao lưu phải chạy từ ~/nhk-crm-staging/backend để Laravel nạp được vendor/autoload.php.

### Quy trình đơn và sổ quỹ ngày 03/12/2026

Bản production `20261203-vD3S-RO0` cập nhật bảng đơn đang theo dõi, biểu mẫu tạo sản phẩm và lô, cùng hai cách bàn giao tiền. Khi người nhận được chỉ định là Chủ và Chủ xác nhận trong đơn, giao dịch ghi thu theo đơn và ghi chi bàn giao cùng số tiền trong một transaction. Khi giao tiền từ quỹ theo đợt, kế toán chọn quỹ và số tiền để lập phiếu chi. Hệ thống kiểm tra số dư và khóa quỹ trước khi ghi. Các đợt chờ nhận từ phiên bản cũ vẫn xử lý được.

Đã chạy 103 kiểm thử trên MariaDB riêng, typecheck, lint và build. Bản phát hành không cần migration. Máy chủ đã kiểm tra checksum của bản trước, sao lưu bốn tệp PHP, trang khởi động và mã bản phát hành trong `~/nhk-order-flow.TkZeVz`. Để quay lại đúng bản trước, đưa ứng dụng vào bảo trì, giải nén `previous.tgz` của thư mục này vào `~/nhk-crm-staging`, sao chép `frontend/dist/index.html` sang `~/nhk-crm-web/index.html`, khôi phục `previous.id` vào `backend/RELEASE_ID` rồi chạy `php artisan up` trong backend. Các phiếu tiền đã ghi vẫn là dữ liệu nghiệp vụ.

### Chủ xác nhận bàn giao ngày 03/12/2026

Production `20261203-4vLwfuGz` dùng phiếu PENDING khi gửi bàn giao theo số tiền. Chủ nhận thông báo trong ứng dụng và qua Web Push trên thiết bị đã bật. Chủ mở thông báo vào Sổ quỹ, xác nhận nhận tiền để ghi OWNER_PAYMENT và giảm số dư trong cùng transaction. Khóa phiếu chống nhận hai lần, request_key duy nhất chống tạo lặp khi thử lại. Phiếu chờ tính vào kiểm tra số dư khả dụng khi tạo thêm phiếu. Khi xác nhận, kiểm tra lại số dư thực tế. Kế toán có thể hủy phiếu chờ kèm lý do.

Đã đạt 103 kiểm thử với 827 assertions trên MariaDB riêng, build, typecheck và lint. Migration thêm request_key nullable unique vào owner_handovers. Đã xác minh checksum mã nguồn trước triển khai, nội dung shell và tài nguyên HTTPS sau triển khai. Bản sao trước nằm tại `~/nhk-owner-ack.ofgZQJ/previous.tgz`. Khôi phục mã theo quy trình bản trước, giữ cột request_key để bảo toàn dữ liệu. Việc nhận Web Push trên iPhone thật cần thiết bị đã cấp quyền thông báo.

### Bốn hình thức giao hàng
Bản production `20261203-DzNmedz0` bổ sung SHIP, PICKUP, BUS và POST. Người phụ trách chọn trong thành viên đang hoạt động. Gửi xe mặc định tìm Nụ theo số điện thoại 0332479759, nếu tài khoản không còn hoạt động thì phải chọn người thay thế. Bưu điện mặc định BANK, cho chọn POST_COD. Lựa chọn thu tiền lưu cùng snapshot địa chỉ, người phụ trách lưu tại delivery.assigned_to_id. Các đơn cũ dùng mặc định tương thích. Chọn hình thức và lưu thông tin không tự xác nhận tiền đã về.

Bảng đơn hiển thị Chờ xác nhận bàn giao khi đã giao khách và có báo nộp chờ nhận. Đơn đóng theo đối soát tiền hiện có. Đạt toàn bộ 103 kiểm thử hiện có và 11 kiểm thử OrderSettlementTest sau bổ sung ca bốn hình thức, build, typecheck, lint. Triển khai đã kiểm tra checksum và tài nguyên HTTPS. Bản khôi phục tại `~/nhk-shipping.TkIybZ`, theo quy trình giải nén previous.tgz và khôi phục previous.id. Không cần migration.

### Hiệu chỉnh Giá thu ngày 04/12/2026
Theo xác nhận người dùng, 305 giá đang lưu ở listing_price thực chất là collection_price. Production không có collection_price hiện hữu. Bản 20261204-OhhMO_gZ chuyển 305 giá sang collection_price, đặt listing_price về null, bổ sung 6 collection_price_snapshot còn thiếu. Dữ liệu được khóa và cập nhật trong transaction. Bản sao JSON sản phẩm, đơn, dòng đơn, sổ tiền có quyền 0600 trong thư mục riêng ~/nhk-price-correction.Ao5ooE/data-before.json. Code cũ nằm trong code-before.tgz cùng thư mục.

Danh sách và tạo sản phẩm dùng Giá thu, sắp xếp có collection_price, chi tiết ghi rõ nhãn mỗi loại giá. Giá đăng là giá tham khảo báo khách và được nhập riêng về sau. Đã xác minh sau chuyển đổi có 305 Giá thu, 0 Giá đăng, cả 6 dòng đơn có snapshot Giá thu. Có 3 bút toán sổ quỹ hiện hữu. Kiểm thử OrderSettlementTest đạt 14 bài, 231 assertions, build và lint đạt.
