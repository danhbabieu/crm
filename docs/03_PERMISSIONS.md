# 03 — PERMISSIONS V1

## Nguyên tắc
- Backend quyết định quyền.
- Search lọc theo quyền ở server.
- Không trả dữ liệu nhạy cảm rồi mới ẩn ở frontend.

| Hành động | Chủ | Kế toán | Bán hàng | Giao hàng |
|---|---|---|---|---|
| Xem hàng đang bán | Có | Có | Có | Theo phân công |
| Xem hàng tạm chốt | Có | Có | Có | Không mặc định |
| Xem đơn đã bán | Tất cả | Tất cả | Chỉ đơn mình | Chỉ đơn được giao |
| Tạo lô | Có | Có | Không | Không |
| Tạo sản phẩm | Có | Có | Theo quyền riêng | Không |
| Tạm chốt/chốt | Có | Có | Có | Không |
| Xem giá nhập | Có | Có | Không | Không |
| Nhập giá nhập | Có | Một lần | Không | Không |
| Sửa giá nhập đã lưu | Có | Không | Không | Không |
| Xem giá thu | Có | Có | Có | Không mặc định |
| Nhập giá thu | Có | Một lần | Không | Không |
| Sửa giá thu đã lưu | Có | Không | Không | Không |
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

## Device gate
Request nghiệp vụ chỉ hợp lệ khi user active, xác thực hợp lệ, device active, device thuộc user và chưa bị revoke.
