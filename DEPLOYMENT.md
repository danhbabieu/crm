# Triển khai CRM Nhà Kho

## Trạng thái ngày 30/11/2026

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

## Bằng chứng trước phát hành

Tại SHA 8bf3674, bộ test SQLite bộ nhớ đạt 49 test và 263 assertion, Pint, frontend lint, TypeScript và Vite build đạt. Composer audit báo 77 advisory trên 14 package, npm audit báo hai package mức cao. Lockfile gốc thiếu adapter Flysystem S3. Chưa có kết quả nghiệm thu PostgreSQL, S3, iPhone, tải thực, rollback và restore production.

Bản chuẩn bị phát hành thêm adapter S3 và cập nhật dependency trong giới hạn manifest. Audit Composer và npm sau cập nhật đều sạch tại thời điểm kiểm tra. Backend đạt lại 49 test/263 assertion và Pint. Frontend đạt lint/typecheck/build. Các kết quả này dùng dữ liệu thử local. CI và staging cần dựng lại từ lockfile trước phát hành.
