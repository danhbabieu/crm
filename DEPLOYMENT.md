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

Tắt cache HTML trên LiteSpeed/CDN cho hostname này và xóa HTML đã cache khi chuyển bản. Trước khi đóng cổng, Chủ đăng nhập trên thiết bị đang dùng và thử tải lại. Thiết bị cũ có fingerprint trình duyệt khớp bản ghi ACTIVE sẽ nhận cookie mới sau khi xác thực. Chủ được đăng ký bằng phiên bản cũ không lưu fingerprint cần dùng quy trình khôi phục Chủ. Sau khi đóng, kiểm tra trong trình duyệt riêng tư rằng `/` và `/index.html` đều trả 302 tới `https://nhakhoa.vn`, còn yêu cầu API chưa nhận diện trả 404 rỗng. Trên thiết bị đã nhận cookie, đăng xuất rồi tải lại để kiểm tra màn Face ID. Việc xóa cookie hoặc dùng trình duyệt khác cần tiếp nhận hoặc khôi phục lại thiết bị.

**Khôi phục máy Chủ.** Trên terminal riêng của máy chủ ứng dụng, chạy `php artisan crm:owner-recovery <email-của-Chủ>` trong thư mục backend. Liên kết trả về có hiệu lực 15 phút và chỉ dùng được một lần. Mỗi lần cấp liên kết mới sẽ hủy liên kết trước. Bàn giao trực tiếp cho Chủ, tránh lưu liên kết trong hệ thống ghi log hoặc nhóm chat. Nếu vẫn còn máy Chủ cũ, mở liên kết ngay trên máy đó và chọn **Xác nhận máy cũ bằng Face ID** để giữ nguyên passkey và thiết bị đang hoạt động. Khi mất máy, Chủ mở liên kết trên máy thay thế, tạo passkey rồi đăng nhập lại. Chỉ sau khi tạo passkey thành công, hệ thống thu hồi máy đang hoạt động, thay các passkey cũ và ghi lịch sử. Thao tác này sử dụng chính hồ sơ Chủ hiện có và dùng được khi cổng tiếp nhận đang đóng.

**Chuyển đổi thành viên.** Trong mục Quyền truy cập, Chủ bổ sung số điện thoại cho hồ sơ cũ. Khi duyệt yêu cầu có số mới, Chủ có thể liên kết với hồ sơ cũ chưa có số. Đối chiếu mã hiện trên máy người yêu cầu trước khi duyệt. Với hồ sơ mới, Chủ chọn vai trò trong Thành viên và thiết bị để cấp quyền nghiệp vụ. Thành viên cũ cần đăng nhập lại một lần để khởi tạo bộ đếm 5 phút. Giữ cổng mở cho đến khi các máy cần giữ đã đăng nhập lại thành công.
