# 05 — DATA, TECH & SECURITY V1

## Stack
React + TypeScript + PWA; Laravel; PostgreSQL; private S3-compatible object storage; Docker Compose; HTTPS bắt buộc.

## Auth
User nội bộ + Passkey/WebAuthn. Face ID do iPhone xử lý; server không nhận dữ liệu khuôn mặt.

## Approved device
Một user mặc định một device active. Device mới `PENDING`. Chỉ chủ approve. Approve máy mới phải revoke máy cũ, revoke session/token cũ và audit.

Device chưa approve không được nhận dữ liệu nghiệp vụ.

## Search
PostgreSQL; không AI/search engine riêng ở V1. Search document gồm code, name, brand/keyword, type, hammer_count, rod_count, attributes, description, aliases.

## Media private
### Cấm
- public bucket
- URL ảnh cố định không auth
- directory listing
- coi robots/noindex là bảo mật
- giữ ảnh gốc vô thời hạn

### Pipeline bắt buộc
1. Upload vào vùng tạm private.
2. Kiểm tra MIME thực.
3. Giới hạn dung lượng/pixel.
4. Normalize orientation.
5. Strip EXIF/GPS/metadata không cần thiết.
6. Convert HEIC/HEIF/PNG/JPEG về JPEG chuẩn.
7. Ảnh detail: cạnh dài tối đa 1600 px, JPEG quality mục tiêu 84, không upscale.
8. Thumbnail: cạnh dài tối đa 420 px.
9. Lưu 2 bản vào private object storage.
10. Ghi metadata DB.
11. Xóa bản gốc/vùng tạm sau thành công.
12. Lỗi xử lý thì không tạo media record hoàn chỉnh.

## Đọc ảnh
Ưu tiên V1: `GET /api/media/{mediaId}` → backend kiểm tra user + approved device + quyền entity → stream/proxy ảnh. Không trả public storage URL.

Có thể đổi sang signed URL cực ngắn sau này nhưng private storage là invariant.

## Public flag
`product.public = true` không làm media private thành public. Nếu sau này cần website, tạo publication/export flow riêng và public derivative riêng.

## Audit bắt buộc
Giá nhập, giá thu, seller, trạng thái bán, spa/máy, giao hàng, nhập quỹ, bàn giao chủ, hàng hoàn, approve/revoke device, thay đổi quyền.

## Bảo mật khác
Dùng cơ chế framework cho CSRF/XSS/SQL injection. Rate limit auth/search. Không log secrets. Backup DB và media. Không đưa dữ liệu private vào analytics/crawler ngoài hệ thống.
