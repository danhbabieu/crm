# Nội dung thông báo đẩy kho — Thiết kế

**Mục tiêu:** Khi sản phẩm được tạm chốt, nhả tạm chốt hoặc chốt đơn, người nhận Push biết ai thao tác và sản phẩm nào thay đổi.

**Cách làm:** Giữ hệ thống notification, Web Push, người nhận và deep link hiện tại. Router tạo nội dung Push riêng cho ba sự kiện kho; WebPushNotifier dùng nội dung này nếu có. Push các sự kiện khác vẫn hiển thị thông báo chung để không lộ dữ liệu tài chính riêng tư trên màn hình khóa.

**Nội dung:** “Trường vừa tạm chốt” / “Trường vừa nhả tạm chốt” / “Trường vừa chốt sản phẩm” làm tiêu đề; mã và tên sản phẩm làm phần mô tả. Đơn nhiều sản phẩm nêu số lượng và tối đa ba tên/mã đầu tiên, ghi thêm số còn lại. Người nhận giữ nguyên như hiện tại.

**Ràng buộc:** Không thêm bảng/cột, không đổi phân quyền/đối tượng nhận, không gửi giá hoặc số tiền trên push. Gửi push vẫn phụ thuộc VAPID production và thiết bị đã bật thông báo.

**Phương án:** A truyền nội dung qua metadata notification hiện hữu, không migration; B thêm trường template/cột cho push. Chọn A vì nội dung chỉ áp dụng một nhóm sự kiện, sử dụng JSON data hiện có và ít rủi ro triển khai.
