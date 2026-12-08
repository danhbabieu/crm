# 05 — DATA, TECH & SECURITY V1

## Stack
React + TypeScript + PWA; Laravel; PostgreSQL; private S3-compatible object storage; Docker Compose; HTTPS bắt buộc.

## Auth
User nội bộ + Passkey/WebAuthn. Face ID do iPhone xử lý; server không nhận dữ liệu khuôn mặt.

## Approved device
Số điện thoại sau chuẩn hóa là định danh cố định và duy nhất của tài khoản thành viên. Số chỉ được gán một lần; sau đó không đổi qua giao diện/API. Ràng buộc UNIQUE ở database là lớp bảo vệ cuối cùng khi có hai thao tác gán đồng thời. Tài khoản cũ chưa có số phải được Chủ liên kết trước khi đăng ký thiết bị.

Passkey xác thực tài khoản; thiết bị là quyền truy cập riêng của một trình duyệt/hồ sơ trên máy. Thành viên có thể đổi máy nhiều lần nhưng tại một thời điểm chỉ có một thiết bị `ACTIVE`. Máy mới phải được Chủ duyệt và hoàn tất tạo passkey trước khi máy cũ bị thu hồi. Khi chuyển máy thành công, cùng một giao dịch sẽ kích hoạt máy mới, thu hồi máy cũ, tăng `session_version`, xóa phiên cũ, kết thúc yêu cầu cạnh tranh và ghi audit; lịch sử thiết bị cũ được giữ lại. Nếu đăng ký passkey thất bại, máy cũ vẫn hoạt động.

Mỗi tài khoản chỉ có tối đa một yêu cầu thiết bị chưa xử lý, tính chung giữa đăng ký bằng số điện thoại và yêu cầu máy trong phiên đã đăng nhập. Duyệt ghi nhận ID máy đang hoạt động mà Chủ nhìn thấy; nếu trạng thái thay đổi trước lúc duyệt, server trả `409` để tránh quyết định dựa trên danh sách cũ. Duyệt chỉ có nghĩa là cho phép bước tạo passkey, không tự đăng nhập hoặc kích hoạt khi chưa xác minh passkey. Sau khi hoàn tất đăng ký, thành viên đăng nhập bằng passkey trên máy vừa được duyệt.

Thiết bị Chủ cũng tuân theo một máy hoạt động. Khi nâng cấp dữ liệu cũ có nhiều máy Chủ `ACTIVE`, migration giữ máy có `last_seen_at` mới nhất (tiếp theo là `approved_at`, rồi ID), thu hồi các máy còn lại và ghi nhật ký. Trước khi chạy migration trên production phải sao lưu database; không xóa bản ghi passkey/thiết bị đã thu hồi.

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
