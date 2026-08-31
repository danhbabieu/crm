# 04 — MOBILE UX V1

## 1. Invariant UI/UX
- PRODUCT-FIRST: sản phẩm là trung tâm.
- SEARCH-FIRST: tìm kiếm là thao tác số một.
- Mobile-first cho iPhone, ưu tiên thao tác một tay.
- Giao diện phải có cảm giác như ứng dụng di động, không như trang quản trị web.
- Một màn hình chính, ít điều hướng.
- Không sidebar.
- Không bảng rộng nhiều cột.
- Không form dài toàn trang nếu có thể dùng bottom sheet.
- Tác vụ phổ biến tối đa 1–3 chạm sau khi tìm thấy sản phẩm.
- Chỉ hiện dữ liệu và hành động cần thiết tại thời điểm đó.

## 2. Điều hướng dưới
Tối đa 5 mục:
1. Kho
2. Đơn
3. Công việc
4. Thông báo
5. Tôi

Nội dung và badge tự thay theo quyền.

## 3. Kho là màn hình trọng tâm
Trên cùng luôn có search:
`Tìm mã, tên, từ khóa...`

Ngay dưới search chỉ dùng 3 nhóm lớn:
- Đồng hồ treo tường
- Đồng hồ vai bò
- Khác

`Khác` gom các loại ít dùng hơn như quạt điện, máy móc, đèn Tiffany, đồng hồ tủ và các sản phẩm khác. Kiểu chi tiết vẫn được lưu để search nhưng không làm rối giao diện chính.

Tab trạng thái nhanh:
- Đang bán
- Tạm chốt
- Đã chốt nếu có quyền
- Bộ lọc

## 4. Một ô search duy nhất
Không bắt người dùng chọn trước “tìm theo mã/tên/thương hiệu”.

Search trong:
- mã/code;
- tên sản phẩm;
- thương hiệu/từ khóa;
- số côn;
- số búa;
- kiểu;
- đặc điểm;
- mô tả;
- alias/từ đồng nghĩa.

Chuẩn hóa:
- không phân biệt hoa/thường;
- có dấu/không dấu;
- khoảng trắng thừa;
- alias;
- exact code ưu tiên cao nhất.

Kết quả phải được lọc quyền ở backend trước khi trả về client.

## 5. Card sản phẩm tối giản
Mặc định chỉ hiển thị:
- thumbnail;
- mã sản phẩm — nổi bật;
- tên sản phẩm;
- số búa nếu áp dụng;
- trạng thái bán;
- có thể thêm một nhãn ngắn như nhóm/kiểu nếu cần phân biệt.

Không nhồi giá, kích thước, lô, lịch sử hoặc mô tả dài lên card.

Nguyên tắc: danh sách dùng để quyết định nhanh; chi tiết dùng để tra cứu sâu.

## 6. Quick view trước, chi tiết sau
Chạm card mở quick view/bottom sheet thay vì điều hướng ngay sang trang dài.

Quick view có thể hiển thị:
- mã;
- tên;
- ảnh;
- số búa;
- trạng thái bán;
- trạng thái vỏ/máy;
- 1–2 hành động chính;
- nút `Chi tiết`.

Chỉ khi bấm `Chi tiết` mới mở hồ sơ đầy đủ.

## 7. Contextual actions — nút thông minh theo ngữ cảnh
Không hiện tất cả nút cùng lúc.

Ví dụ:
- `AVAILABLE` → hành động chính: `Tạm chốt`.
- `RESERVED` bởi chính user → `Chốt đơn`.
- `RESERVED` bởi người khác → chỉ hiện người đang giữ; không đưa nút chốt cạnh tranh.
- `CONFIRMED` → `Xem đơn` / `Đóng hàng` theo quyền.
- `CHUA_SPA` → có thể hiện `Cập nhật spa vỏ`.
- `DA_SPA` → không hiện lại nút spa chính.
- Đơn seller đã giao nhưng chưa nhập quỹ → `Xem tiền chưa nhập quỹ`.
- `RETURNED` với tài khoản chủ → `Tiếp tục bán`.

Tối đa 1–2 hành động chính. Hành động ít dùng đặt trong `•••`.

## 8. Bottom sheet chuẩn
Dùng cho:
- tạm chốt;
- chốt đơn;
- chọn/tạo khách;
- sửa sản phẩm;
- đổi trạng thái vỏ/máy;
- chụp ảnh sau spa;
- đóng hàng;
- cập nhật giao hàng;
- nhập quỹ;
- xác nhận nhận tiền.

Lưu xong:
- sheet đóng;
- card/list cập nhật tại chỗ;
- không bắt quay qua nhiều màn hình.

## 9. Công việc theo vai trò
### Seller
- Tạm chốt của tôi
- Đơn đang xử lý
- Đã giao — chưa nhập quỹ
- Sản phẩm tôi phụ trách bảo dưỡng

### Kế toán
- Đơn chờ lên
- Đã giao — chưa nhập quỹ
- Tổng theo seller
- Chờ nhập quỹ
- Chờ tạo bàn giao chủ

### Giao hàng
- Cần lấy
- Đang giao
- Giao thành công
- Giao thất bại

Card giao hàng ưu tiên tên khách, số điện thoại, địa chỉ, nút gọi và cập nhật trạng thái.

### Chủ
- Kho
- Đơn
- Tiền
- Phê duyệt
- Thiết bị
- Hàng hoàn

## 10. Thông báo
Tabs:
- Tất cả
- Chưa đọc
- Liên quan tới tôi

Mỗi thông báo phải deep-link đúng sản phẩm, đơn, phiếu hoặc thiết bị.

## 11. Hiệu năng UX
- List chỉ tải thumbnail.
- Ảnh lớn chỉ tải khi mở quick view/chi tiết.
- Search debounce ngắn hoặc query tối ưu.
- Skeleton loading.
- Tiền/quyền/trạng thái nhạy cảm luôn chờ server xác nhận.
- Không tải trước dữ liệu mà user không có quyền hoặc chưa cần.
- Ưu tiên vùng nút chính dễ chạm bằng ngón cái trên iPhone.
