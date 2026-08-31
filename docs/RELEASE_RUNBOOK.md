# CRM V1 nội bộ — release và khôi phục

Tài liệu này dành cho môi trường nội bộ có Docker Compose. Không commit file `.env`, VAPID private key, database dump hoặc media backup.

## Điều kiện UAT bắt buộc

- PostgreSQL thật, không dùng SQLite cho UAT.
- Object storage S3-compatible private; bucket không public và không bật directory listing.
- HTTPS thật trên một domain ổn định, không dùng HTTP LAN cho WebAuthn/Web Push.
- `APP_URL` phải khớp origin người dùng mở trên iPhone. `config/passkeys.php` lấy RP ID từ host của `APP_URL` và allowed origin từ chính URL đó.
- Cấp `PASSKEYS_USER_HANDLE_SECRET` ổn định qua secret manager; không đổi giữa các lần deploy.
- Chỉ bật `WEB_PUSH_ENABLED=true` sau khi đã cấp đúng cặp VAPID và test trên PWA đã cài.
- Dùng `backend/.env.uat.example` làm danh sách biến; copy thành file env được bảo vệ ngoài Git và điền secret bằng secret manager.
- Bootstrap Chủ bằng `OWNER_BOOTSTRAP_NAME`/`OWNER_BOOTSTRAP_EMAIL`, chạy `DatabaseSeeder`, sau đó đăng ký passkey trên domain HTTPS và duyệt device theo checklist.

Chỉ trên database UAT riêng, seed bộ dữ liệu giả representative bằng:

```sh
docker compose run --rm backend php artisan db:seed --class=Database\\Seeders\\UatSeeder --force
```

Seeder này tạo 5 vai trò thử nghiệm, 15 sản phẩm, khách/địa chỉ giả và các đơn ở trạng thái giao/tiền khác nhau. Không chạy `UatSeeder` trên production.

## Docker chưa có trên máy phát triển

Docker CLI không có là blocker của môi trường, không phải lỗi code. Cài Docker Desktop bằng quyền quản trị theo chính sách máy, hoặc dùng staging server đã có Docker/PostgreSQL/private object storage/HTTPS. Không cài phần mềm hệ thống tự động từ repository.

Kiểm tra trước khi chạy:

```sh
cd /Users/imac24-2125d/Developer/crm
scripts/uat-checks.sh
```

Chạy migration fresh chỉ trên database UAT disposable và phải xác nhận rõ:

```sh
cd /Users/imac24-2125d/Developer/crm
ALLOW_DESTRUCTIVE_UAT=1 scripts/uat-checks.sh --fresh
```

## Triển khai

```sh
cd /Users/imac24-2125d/Developer/crm
cp backend/.env.example backend/.env
```

Điền secret production vào secret manager hoặc file môi trường được bảo vệ: `APP_KEY`, thông tin PostgreSQL, `PASSKEYS_USER_HANDLE_SECRET`, và cặp `WEB_PUSH_PUBLIC_KEY`/`WEB_PUSH_PRIVATE_KEY`. Chỉ bật `WEB_PUSH_ENABLED=true` sau khi ứng dụng chạy HTTPS và đã kiểm tra origin trên iPhone.

```sh
docker compose build
docker compose up -d postgres
docker compose run --rm backend php artisan migrate --force
docker compose run --rm backend php artisan db:seed --class=DatabaseSeeder --force
docker compose up -d backend frontend
```

Các lệnh Compose hiện tại là dev smoke HTTP (`localhost:8000`/`localhost:5173`), không phải endpoint UAT công khai. Khi chạy UAT, đặt reverse proxy/TLS trên staging server để phục vụ frontend và proxy `/api` về backend cùng một HTTPS origin; không expose trực tiếp port nội bộ ra Internet. Chỉ thay `APP_URL`, database, storage và VAPID trong env staging, không sửa nghiệp vụ để né yêu cầu origin.

Kiểm tra log và các endpoint authenticated bằng iPhone đã được duyệt trước khi bàn giao.

## Backup PostgreSQL

Tạo thư mục backup riêng ngoài Git, rồi xuất dump dạng custom để có thể kiểm tra và khôi phục chọn lọc:

```sh
mkdir -p backups
docker compose exec -T postgres pg_dump -U "$DB_USERNAME" -d "$DB_DATABASE" -Fc > backups/crm-$(date +%Y%m%d-%H%M%S).dump
```

Xác nhận file dump không rỗng và lưu bản sao mã hóa ở nơi riêng với máy chạy ứng dụng.

## Backup media private

Media chỉ nằm trong `backend/storage/app/private`; không dùng `public/storage` và không tạo public bucket:

```sh
tar -czf backups/crm-media-$(date +%Y%m%d-%H%M%S).tar.gz -C backend/storage/app private
```

## Restore đã kiểm soát

Đặt ứng dụng ở maintenance mode, dừng worker ghi dữ liệu và dùng bản backup đã xác minh. Lệnh `dropdb`/`createdb` có thể làm mất dữ liệu nên phải được phê duyệt riêng trước khi chạy.

```sh
docker compose exec backend php artisan down
cat backups/crm-YYYYMMDD-HHMMSS.dump | docker compose exec -T postgres pg_restore -U "$DB_USERNAME" -d "$DB_DATABASE" --clean --if-exists --no-owner
tar -xzf backups/crm-media-YYYYMMDD-HHMMSS.tar.gz -C backend/storage/app
docker compose exec backend php artisan up
```

Kiểm tra số lượng user/product/order, mở một media qua endpoint authenticated, kiểm tra device gate và chạy toàn bộ acceptance suite trước khi mở lại cho nhân viên. Nếu restore thất bại, giữ nguyên backup và log lỗi để xử lý; không tự ý xóa database hiện tại.

## Checklist release

- HTTPS đang hoạt động và origin khớp cấu hình Passkey.
- PostgreSQL và private media backup đã được tạo, kiểm tra và lưu giữ.
- `composer audit`, backend test, Pint, frontend lint/typecheck/build đều xanh.
- Chủ đã thử duyệt/revoke iPhone; seller khác không xem được order SOLD hoặc giá nhập.
- Web Push chỉ bật khi VAPID key được cấp qua secret manager.
