# Rà soát trải nghiệm CRM trên iPhone

Điều hướng dùng quyền của phiên đăng nhập. Kho là điểm vào mặc định cho người có quyền xem kho. Tài khoản vận chuyển có thể bắt đầu tại Đơn. Tài khoản đang chờ cấp vai trò xem trạng thái tại Tôi. Giữ tối đa năm mục trên thanh điều hướng. Mỗi màn hình có một tiêu đề, thao tác tải lại và khu vực nội dung. Đăng xuất đặt trong Tôi.

| Luồng | Quan sát từ mã nguồn | Thiết kế đề xuất và điều kiện nghiệm thu |
|---|---|---|
| Cấp máy và đăng nhập | Có phê duyệt thiết bị, mời QR một lần, Passkey và phục hồi tài khoản quản trị. Safari thường bị chuyển hướng tại trang vào. | Trang QR hướng dẫn từng bước theo trạng thái. Kiểm tra QR hợp lệ, hết hạn, đã dùng, chờ duyệt, thay máy và khôi phục trên iPhone thật. |
| Kho và hình ảnh | Tìm nhanh, lọc nâng cao, tải thêm khi cuộn và xem ảnh riêng. Ảnh xuất có lớp chữ tùy chọn. | Ưu tiên ảnh, mã, tên, Giá thu theo quyền và vị trí. Chi tiết giữ thông số và ghi chú. Kiểm tra ảnh đại diện, ảnh thiếu và lưu ảnh đã chọn. |
| Tạm chốt và chốt | Có chọn thời hạn, nhả giữ, chốt ngay và chốt thay cho kinh doanh. | Chỉ hiện thao tác phù hợp ở mỗi trạng thái, giữ người chốt và người cập nhật trong lịch sử. Kiểm tra hết hạn, giữ cạnh tranh và chốt thay. |
| Đơn và giao hàng | Có bốn hình thức giao, một người phụ trách, chi tiết đơn riêng và đơn quá 20 ngày. | Hiện cảnh báo, tab trạng thái và đơn trước thống kê. Trong chi tiết ưu tiên bước hiện tại, tách hoàn hàng và đối soát khỏi thao tác thường xuyên. Kiểm tra liên kết từ thông báo và khoản thu. |
| Tiền | Sổ quỹ có thu ngoài đơn, phiếu chi, chuyển quỹ, bàn giao và đối chiếu. Luồng xác nhận Giá thu có chi phí theo dòng. | Tách các việc Ghi thu, Ghi chi, Bàn giao và Đối chiếu thành điểm vào rõ. Mỗi xác nhận tiền hiển thị quỹ, số tiền và người nhận. Kiểm tra ghi một lần, số dư và quyền xác nhận bằng dữ liệu thử riêng. |
| Bảo dưỡng và lô | Bảo dưỡng và vị trí nằm trong hồ sơ sản phẩm. Công thợ và kết quả lô có trong Sổ quỹ. | Đặt quản lý lô trong Kho và chi trả công thợ trong Sổ quỹ. Kiểm tra lô được ẩn khỏi kinh doanh ở cả giao diện và API. |
| Thông báo | Có danh sách, trạng thái chưa đọc và cài đặt đẩy trên máy. Trước đây có nút chuông ở hai vị trí. | Dùng một mục Thông báo trong thanh dưới. Kiểm tra đường dẫn tới đơn, sản phẩm, phiếu, thiết bị và việc đánh dấu đã đọc. |
| Tài khoản và quyền | Màn hình Tôi có quản trị thành viên, máy, quyền trường dữ liệu và tình trạng vận hành. | Gom theo Thành viên, Thiết bị, Quyền và Vận hành. Kiểm tra riêng quyền đọc, sửa, phê duyệt và khóa. API là nơi quyết định quyền. |

Phần giao diện đã thực hiện gồm khung điều hướng theo quyền, tiêu đề gọn, chuyển đăng xuất vào Tôi và đưa thống kê đơn xuống sau danh sách. Các luồng nghiệp vụ trong bảng là phạm vi thiết kế và nghiệm thu tiếp theo. Cần phiên iPhone của từng vai trò để xác minh thao tác thực tế, nhất là Face ID, QR, tải ảnh và push.
