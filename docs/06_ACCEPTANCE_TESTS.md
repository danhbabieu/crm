# 06 — ACCEPTANCE TESTS V1

## Auth & Device
- User hợp lệ + device chưa duyệt → không truy cập kho.
- Chủ duyệt → truy cập được.
- Duyệt máy mới → máy cũ bị revoke và request tiếp theo bị từ chối.
- User bị khóa → mọi device bị từ chối.
- Chuẩn hóa số theo cùng một định dạng trước khi tra cứu; một số điện thoại không thể gắn với hai tài khoản.
- Số điện thoại đã gán không thể bị thay bằng số khác; gán lại chính số đó là thao tác idempotent.
- Tài khoản chỉ có một yêu cầu thiết bị chưa xử lý, kể cả khi một yêu cầu đến từ luồng đăng ký và yêu cầu kia từ phiên đăng nhập.
- Snapshot máy hoạt động đổi trước khi Chủ duyệt → trả `409`, không thay đổi máy hoặc quyền hiện tại.
- Duyệt yêu cầu không thu hồi máy cũ; chỉ sau khi passkey mới được xác minh thì máy mới hoạt động và máy cũ bị thu hồi trong cùng giao dịch.
- Thay máy lần thứ hai, thứ ba vẫn giữ lịch sử và không để lại hơn một máy hoạt động.
- Migration trên dữ liệu Chủ cũ nhiều máy hoạt động giữ máy có lần dùng gần nhất, thu hồi và ghi audit các máy còn lại.

## Giá nhập
- Kế toán điền lần đầu thành công.
- Kế toán sửa lần hai bị từ chối.
- Chủ sửa thành công và có audit.
- Seller response không chứa giá nhập.

## Giá thu
- Kế toán điền lần đầu thành công.
- Kế toán sửa lần hai bị từ chối.
- Chủ sửa thành công.
- Seller xem được.
- Order item snapshot không đổi khi product giá thu đổi.

## Search
- Exact code đứng đầu.
- Tên/thương hiệu/từ khóa tìm đúng.
- `8 con` và `8 côn` có thể map cùng alias.
- Seller A không tìm thấy SOLD product của seller B.
- Seller B, kế toán, chủ vẫn tìm được theo quyền.

## Reservation
- AVAILABLE → seller A reserve được.
- Seller B vẫn thấy RESERVED và người reserve.
- Seller B không tạo reservation hoạt động thứ hai.
- Hủy reservation → AVAILABLE.

## Bảo dưỡng
- `CHUA_SPA → DA_SPA` không ảnh mới → từ chối.
- Ảnh mới đúng event → thành công.
- Ảnh cũ không thỏa điều kiện.
- Bảo dưỡng máy không làm mất khả năng bán.
- Assignee có thể khác actor.

## Media
- HEIC/JPEG/PNG hợp lệ → JPEG detail + thumbnail.
- Detail <= 1600 cạnh dài; thumbnail <= 420.
- EXIF/GPS bị strip.
- File gốc bị xóa sau xử lý.
- Không auth hoặc không quyền entity → bị từ chối.
- Storage object không public.

## Order
- Một order có nhiều product.
- Mỗi order item snapshot giá thu.
- Seller chính lấy từ authenticated user.
- Đổi seller là action audit riêng.
- SOLD order chỉ seller chính + kế toán + chủ xem.

## Delivery
- State transitions hợp lệ chạy đúng, bất hợp lệ bị chặn.
- DELIVERED nghĩa là khách đã nhận.
- Delivery agent chỉ xem đơn được phân công.
- Thu hộ ở order/delivery, không ở product.

## Đã giao — Chưa nhập quỹ
- Seller chỉ thấy đơn của mình và tổng của mình.
- Kế toán thấy nhóm theo seller + tổng từng người + tổng toàn bộ.
- Đơn đã nhập quỹ rời danh sách.

## Owner handover
- Kế toán chọn nhiều đơn đủ điều kiện.
- Server tự tính tổng từ snapshot.
- Client không thể sửa tổng chính thức.
- Kế toán không tự xác nhận thay chủ.
- Chủ xác nhận hàng loạt thành công và phiếu vẫn lưu lịch sử.

## Return
- Đơn cũ không bị xóa.
- Product → RETURNED.
- Chỉ chủ re-list.
- Re-list → AVAILABLE và lại xuất hiện trong kho chung.

## Mobile UX
- Màn hình Kho mở ra có search luôn nhìn thấy mà không cần vào menu phụ.
- Giao diện phân loại chính chỉ có 3 nhóm: Đồng hồ treo tường / Đồng hồ vai bò / Khác.
- Search một ô duy nhất xử lý mã, tên và từ khóa.
- Card mặc định không nhồi dữ liệu: có thumbnail, mã, tên, số búa nếu áp dụng và trạng thái.
- Chạm card mở quick view trước; chi tiết đầy đủ chỉ mở khi user yêu cầu.
- Mỗi trạng thái/quyền chỉ hiện tối đa 1–2 hành động chính phù hợp; hành động phụ nằm trong `•••`.
- Bottom sheet lưu xong cập nhật list/card tại chỗ, không bắt điều hướng vòng.
- Search kết quả representative trên iPhone có cảm giác tức thời với dữ liệu kho thông thường.
