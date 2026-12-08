# 03 — PERMISSIONS V1

## Nguyên tắc
- Backend quyết định quyền.
- Search lọc theo quyền ở server.
- Không trả dữ liệu nhạy cảm rồi mới ẩn ở frontend.
- Quyền sửa thông tin sản phẩm được cấp theo vai trò × trường qua ma trận riêng; frontend chỉ dùng để trình bày, API kiểm tra lại từng trường.
- Quyền giá và chuyển trạng thái nghiệp vụ tiếp tục dùng policy/luồng riêng; không bị ma trận thông tin cơ bản ghi đè.

| Hành động | Chủ | Kế toán | Bán hàng | Giao hàng |
|---|---|---|---|---|
| Xem hàng đang bán | Có | Có | Có | Theo phân công |
| Xem hàng tạm chốt | Có | Có | Có | Không mặc định |
| Xem đơn đã bán | Tất cả | Tất cả | Chỉ đơn mình | Chỉ đơn được giao |
| Tạo lô | Có | Có | Không | Không |
| Tạo sản phẩm | Có | Có | Theo quyền riêng | Không |
| Sửa thông tin cơ bản (tên, kích thước, số côn, số búa, nhóm/thể loại, mô tả) | Có | Có | Không | Không |
| Sửa mã, trạng thái và thông tin phân công sản phẩm | Có | Không | Không | Không |
| Tạm chốt/chốt | Có | Có | Có | Không |
| Xem giá nhập | Có | Có | Không | Không |
| Nhập giá nhập | Có | Có | Không | Không |
| Sửa giá nhập đã lưu | Có | Có | Không | Không |
| Xem giá thu | Có | Có | Có | Không mặc định |
| Nhập giá thu | Có | Có | Không | Không |
| Sửa giá thu đã lưu | Có | Có | Không | Không |
| Sửa giá đăng và xem lịch sử, ghi chú giá | Có | Có | Không | Không |
| Cập nhật spa/máy | Có | Có | Có theo nghiệp vụ | Không |
| Xác nhận giao | Có | Có | Có theo đơn | Có theo đơn |
| Nhập quỹ | Có | Có | Không | Không |
| Tạo bàn giao chủ | Có | Có | Không | Không |
| Xác nhận chủ đã nhận | Có | Không | Không | Không |
| Cho hàng hoàn bán lại | Có | Không | Không | Không |
| Duyệt thiết bị | Có | Không | Không | Không |

## Search visibility
`AVAILABLE/RESERVED`: user có quyền kho đều xem.

`CONFIRMED`: seller chính, chủ, kế toán, delivery agent nếu đã được phân công.

`SOLD`: seller chính, chủ, kế toán; delivery agent chỉ khi còn trong phạm vi giao hàng cần thiết.

Seller khác nhận kết quả như không tồn tại.

## Quyền sửa trường sản phẩm
Ma trận hiện có các trường thông tin cơ bản: tên, kích thước, số côn, số búa, nhóm sản phẩm, thể loại chi tiết, mô tả và ảnh. Chủ và Kế toán được cấp cùng các trường ban đầu. Chủ có thể thay đổi quyền theo từng vai trò tại `Quyền truy cập → Phân quyền sửa trường sản phẩm`; không có ngoại lệ theo từng sản phẩm.

Mỗi trường có một permission key riêng dạng `product.field.<field>.update`. API PATCH chỉ chấp nhận từng trường mà vai trò đang có quyền. Danh mục trường và API phản hồi danh sách trường sửa được là nguồn chung cho backend/UI; khi bổ sung trường mới, thêm vào registry và migration permissions. Giá nhập/giá thu vẫn áp dụng `ProductPricingPolicy`; trạng thái, mã và người phụ trách giữ quy tắc/luồng nghiệp vụ riêng.

## Device gate
Request nghiệp vụ chỉ hợp lệ khi user active, xác thực hợp lệ, device active, device thuộc user và chưa bị revoke.
