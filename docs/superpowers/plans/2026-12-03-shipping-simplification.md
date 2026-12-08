# Bốn hình thức giao hàng
Thiết kế đã được người dùng chấp thuận. Giữ các trạng thái lưu trữ tương thích, hiển thị bước tiếp theo theo giao hàng và tiền.
1. OrderBoardController lưu phương thức SHIP/PICKUP/BUS/POST, người phụ trách đang hoạt động và lựa chọn thu tiền BANK/CASH/POST_COD trong dữ liệu địa chỉ snapshot. Không cần migration.
2. Một biểu mẫu chọn hình thức, người phụ trách, thông tin khách và cách thu tiền. Gửi xe mặc định Nụ theo số điện thoại cố định. Mở phân công cho thành viên đang hoạt động.
3. Giữ kiểm soát giao dịch tiền và xác nhận người nhận. Hiển thị bước chờ bàn giao khi có báo nộp.
4. Kiểm thử trên database riêng, build/lint và triển khai có bản khôi phục.
