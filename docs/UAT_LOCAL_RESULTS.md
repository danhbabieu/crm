# CRM V1 — Kết quả UAT local

**Ngày chạy:** 2026-09-01

**Branch:** `v1-implementation`

**Baseline commit:** `b5f5471b2b749e042e9a395f36c83d63016d4227`

## Môi trường

- macOS; PHP 8.5.7; Composer 2.10.2; Node 26.5.0; npm 11.17.0.
- Laravel 13.29.0; frontend React/TypeScript/Vite.
- Local UAT DB: SQLite disposable trong `/private/tmp`; production architecture vẫn là PostgreSQL.
- Local media: private filesystem/fake adapter; chưa phải S3-compatible staging.
- Docker CLI/PostgreSQL client-server không có trong môi trường chạy hiện tại.
- Browser smoke: in-app browser, viewport 390 × 844.

## PASS LOCAL

- Migration fresh và `Database\Seeders\UatSeeder` chạy trên DB disposable.
- Seed có 5 user vai trò, 15 sản phẩm, 3 khách/4 địa chỉ và 4 đơn representative; seeder idempotent theo automated test.
- Màn hình đăng nhập mobile hiển thị đúng, CTA Face ID dễ chạm, không có console warning/error.
- Automated suite đạt 49 tests / 263 assertions, kiểm tra device gate, permission, search visibility, media, maintenance, customer snapshot, order, delivery, finance, returns, notification routing và Web Push payload privacy.
- Frontend lint/typecheck/build và kiểm tra định dạng chạy local.

## FAIL

- Không có lỗi code còn mở. `scripts/uat-checks.sh`: 10 pass, 0 fail, 3 skip môi trường.

## BLOCKED — REQUIRES HTTPS/IPHONE/STAGING

- WebAuthn/Face ID ceremony, approve/revoke trên iPhone thật.
- Các màn hình Kho, Quick View, Finance, Notifications và Device Approval sau đăng nhập trong browser UAT thật.
- Chụp/upload HEIC từ camera iPhone, orientation thực tế và trải nghiệm ảnh qua mạng.
- Web Push delivery/lock-screen/deep-link trên PWA đã cài.
- PostgreSQL concurrency/performance, private S3 access, Docker Compose, backup/restore và reverse proxy HTTPS.

## Local URLs và lệnh

- Frontend: `http://127.0.0.1:5173`
- Backend: `http://127.0.0.1:8000`

Start backend:

```sh
cd /Users/imac24-2125d/Developer/crm/backend
DB_CONNECTION=sqlite DB_DATABASE=/private/tmp/crm-v1-uat.XXXXXX.sqlite php artisan serve --host=127.0.0.1 --port=8000
```

Start frontend:

```sh
cd /Users/imac24-2125d/Developer/crm/frontend
npm run dev -- --host 127.0.0.1 --port 5173
```

Stop hai server đang chạy trong phiên nghiệm thu này:

```sh
kill -TERM 12374 12400
```

Tài khoản seed: `owner.uat@example.test`, `accountant.uat@example.test`, `seller-a.uat@example.test`, `seller-b.uat@example.test`, `delivery.uat@example.test`. V1 dùng passkey; seeder không tạo mật khẩu chia sẻ hoặc passkey giả.
