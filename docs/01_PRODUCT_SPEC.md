# 01 — PRODUCT SPEC V1

## Mục tiêu
Luồng cốt lõi: Lô hàng → Sản phẩm → Bảo dưỡng → Chốt/bán → Đơn hàng → Giao hàng → Thu tiền → Nhập quỹ → Bàn giao chủ → Hoàn tất.

Ưu tiên: nhanh, nhẹ, dễ dùng trên iPhone, tìm nhanh, thông báo đúng người, phân quyền chặt, giữ lịch sử đầy đủ.

## Vai trò
### Chủ
Toàn quyền; sửa dữ liệu nhạy cảm; duyệt thiết bị; xác nhận nhận tiền; cho hàng hoàn quay lại bán; quản lý user/quyền.

### Kế toán / quản lý nhập liệu
Tạo lô; nhập sản phẩm; nhập giá theo quyền; lên đơn; xem tất cả đơn cần tài chính; nhận tiền từ nhân viên; nhập quỹ; tạo đợt bàn giao chủ.

### Nhân viên bán hàng
Xem kho chung ở trạng thái phù hợp; tìm kiếm; tạm chốt/chốt; nhập khách; tạo đơn; cập nhật bảo dưỡng theo quyền; xem đơn đã bán của chính mình; xem các đơn của mình đã giao nhưng chưa nhập quỹ.

### Nhân viên giao hàng
Có thể bật sau; chỉ xem đơn được phân công; xem thông tin giao; cập nhật giao hàng; mặc định không xem giá nhập/giá thu.

## Đối tượng dữ liệu
User, ApprovedDevice, Lot, Product, ProductImage, MaintenanceEvent, Customer, CustomerAddress, Order, OrderItem, Delivery, MoneyReceipt, FundEntry, OwnerHandover, Notification, AuditLog.

## Sản phẩm
Trường tối thiểu:
- code duy nhất
- tên
- nhóm sản phẩm
- kiểu sản phẩm
- thương hiệu/từ khóa nhận diện
- số côn
- số búa
- kích thước
- mô tả
- ghi chú
- giá nhập
- giá thu
- giá đăng
- công khai có/không
- lô hàng
- nguồn/người bán cho kho tùy chọn
- trạng thái bán
- trạng thái vỏ
- trạng thái máy
- người phụ trách bảo dưỡng
- created_at / updated_at

### Phân loại chính cho giao diện kho
Để thao tác nhanh trên iPhone, giao diện chính chỉ dùng 3 nhóm:
- `Đồng hồ treo tường`
- `Đồng hồ vai bò`
- `Khác`

Nhóm `Khác` có thể chứa quạt điện, máy móc, đèn Tiffany, đồng hồ tủ và các loại sản phẩm khác. Backend vẫn lưu kiểu/thuộc tính chi tiết để search và lọc; không ép toàn bộ taxonomy chi tiết lên màn hình chính.

### Thông tin nhận diện ưu tiên trên card
- ảnh thumbnail;
- mã sản phẩm;
- tên sản phẩm;
- số búa nếu áp dụng;
- trạng thái hiện tại.

Các trường sâu như giá, kích thước, lô, lịch sử và mô tả đầy đủ chỉ hiện theo quyền hoặc khi mở quick view/chi tiết.

## Giá
### Giá nhập
Giá thực tế mua vào. Có thể trống. Chủ xem/sửa. Kế toán xem + điền lần đầu; sau khi lưu thì kế toán không sửa được. Bán hàng/giao hàng không được xem.

### Giá thu
Mức tiền nhân viên bán hàng phải quyết toán lại cho chủ. Chủ xem/sửa. Kế toán xem + điền lần đầu; sau đó chỉ chủ sửa. Bán hàng được xem. Giao hàng mặc định không xem.

### Giá bán thực tế
Giá khách mua; lưu ở dòng đơn.

### Snapshot giá thu
Khi đưa sản phẩm vào đơn, sao chép giá thu vào `order_items`. Thay đổi giá thu sản phẩm về sau không được làm đổi đơn cũ.

## Khách hàng
- Có `customer_id` nội bộ.
- Số điện thoại chuẩn hóa dùng để tìm/chống trùng, không dùng làm khóa chính kỹ thuật.
- Một khách có nhiều địa chỉ.
- Đơn snapshot tên, số điện thoại và địa chỉ nhận tại thời điểm tạo.
- Có thể tạo khách ngay trong form đơn.
- Có thể nhập từ danh bạ; tích hợp Google Contacts chỉ là tùy chọn sau V1.

## Lô hàng
- Tên hiển thị, ví dụ `31/08/2026`.
- Có mã nội bộ riêng.
- Có ngày hàng về.
- Người bán/nguồn nhập tùy chọn.
- Từ sản phẩm tra được lô; từ lô xem được toàn bộ sản phẩm.

## Đơn hàng
- Một đơn có thể chứa nhiều sản phẩm.
- Có một nhân viên bán chính lấy từ tài khoản đăng nhập.
- Chuyển người phụ trách phải là action riêng và audit.
- Một sản phẩm không được có hai lượt chốt hoạt động cùng lúc.
- Đơn đã bán: seller khác không xem; chủ và kế toán vẫn xem.

## Bảo dưỡng
Tách hai trục độc lập:
- Vỏ: `CHUA_SPA` / `DA_SPA`
- Máy: `CHUA_BAO_DUONG` / `DA_BAO_DUONG`

Hiển thị thân thiện có thể là Nguyên bụi, Đã spa vỏ, Đã bảo dưỡng máy, Hoàn tất cả vỏ và máy.

Invariant: `CHUA_SPA → DA_SPA` bắt buộc có ảnh mới gắn đúng maintenance event. Người phụ trách và người thao tác có thể khác nhau.

## Hàng hoàn
Không xóa đơn cũ. Tạo sự kiện hoàn. Product về `RETURNED`. Chỉ chủ được chuyển lại `AVAILABLE`.

## Ngoài phạm vi V1
Không xây table builder, CRM phức tạp, chat, kế toán tổng hợp đầy đủ, dashboard cầu kỳ, workflow builder, AI search, hoặc đồng bộ Google Contacts hai chiều bắt buộc.
