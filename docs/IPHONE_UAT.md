# CRM V1 — Hướng dẫn UAT trên iPhone

1. Mở URL HTTPS staging bằng Safari.
2. Bấm Chia sẻ → **Thêm vào Màn hình chính**, rồi mở biểu tượng CRM.
3. Chọn **Đăng nhập bằng Face ID** và hoàn tất Face ID/passkey.
4. Nếu là máy mới, đăng ký máy và chờ tài khoản Chủ duyệt; xác nhận chưa duyệt thì không thấy dữ liệu kho.
5. Vào **Kho**, tìm exact code `UAT-WC-008`, rồi thử `8 con`, `8 côn`, `đồng bạch` và `dong bach`.
6. Chạm một card; xác nhận Quick View mở trước và chỉ có hành động phù hợp trạng thái.
7. Chụp/upload ảnh cho một sản phẩm chưa spa; xác nhận có thumbnail và ảnh chi tiết.
8. Dùng Seller A tạm chốt một sản phẩm AVAILABLE; Seller B không được chốt chồng.
9. Tạo khách/địa chỉ test, tạo đơn một sản phẩm rồi đơn nhiều sản phẩm.
10. Cập nhật giao hàng qua các trạng thái hợp lệ đến khi khách đã nhận; thử thêm một ca giao thất bại/hàng hoàn.
11. Mở **Thông báo**, đánh dấu đã đọc và kiểm tra deep-link đúng đối tượng; màn hình khóa không được lộ khách/địa chỉ/giá/tiền.
12. Dùng Seller xem tiền chưa nhập quỹ; dùng Kế toán nhập quỹ và tạo bàn giao; dùng Chủ xác nhận đã nhận.
13. Ghi `PASS`, `FAIL` hoặc `BLOCKED` cho từng dòng trong `docs/UAT_CHECKLIST.md`.

Chỉ dùng dữ liệu UAT giả. Không nhập tên, số điện thoại, địa chỉ hoặc ảnh của khách thật.
