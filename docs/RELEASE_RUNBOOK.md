# CRM V1 nội bộ — release và khôi phục

Tài liệu này dành cho môi trường nội bộ có Docker Compose. Không commit file `.env`, VAPID private key, database dump hoặc media backup.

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
docker compose run --rm backend php artisan db:seed --class=RolePermissionSeeder --force
docker compose up -d backend frontend
```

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
