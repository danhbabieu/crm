# 02 — WORKFLOWS V1

## Nhập hàng
Tạo lô → nhập sản phẩm → product mặc định `AVAILABLE`, vỏ `CHUA_SPA`, máy `CHUA_BAO_DUONG` → upload ảnh qua media pipeline private.

## Trạng thái bán
- `AVAILABLE`: Đang bán
- `RESERVED`: Tạm chốt
- `CONFIRMED`: Đã chốt
- `SOLD`: Đã bán
- `STOPPED`: Dừng bán
- `RETURNED`: Hàng trả về

Luồng chuẩn: `AVAILABLE → RESERVED → CONFIRMED → SOLD`.

### Tạm chốt
Chủ/kế toán/bán hàng có thể tạm chốt. Kho chung vẫn nhìn thấy và phải hiển thị người tạm chốt. Không cho reservation hoạt động thứ hai.

### Đã bán
Chỉ chuyển khi khách đã nhận hàng. Seller chính, chủ, kế toán xem được; seller khác không xem.

## Bảo dưỡng
### Spa vỏ
`CHUA_SPA → DA_SPA`: bắt buộc ảnh mới, ảnh gắn event, lưu actor, assignee, thời gian.

### Máy
`CHUA_BAO_DUONG → DA_BAO_DUONG`: không làm mất khả năng bán.

## Khách và đơn
1. Tìm khách bằng số điện thoại.
2. Nếu có, chọn khách; nếu chưa có, tạo ngay trong form.
3. Chọn địa chỉ.
4. Snapshot tên/SĐT/địa chỉ vào đơn.
5. Thêm một hoặc nhiều sản phẩm.
6. Snapshot giá thu từng sản phẩm.
7. Nhập giá bán thực tế.
8. Lưu đơn.

## Giao hàng
Delivery states:
`WAITING_PACK`, `PACKED`, `HANDED_TO_INTERNAL_DELIVERY`, `HANDED_TO_CARRIER`, `IN_TRANSIT`, `DELIVERED`, `FAILED`, `RETURNING`, `RETURNED`.

Giao nội bộ: `PACKED → HANDED_TO_INTERNAL_DELIVERY → IN_TRANSIT → DELIVERED`.

Giao hãng vận chuyển: `PACKED → HANDED_TO_CARRIER → IN_TRANSIT → DELIVERED`.

`DELIVERED` nghĩa là khách đã nhận.

## Thu hộ
Thu hộ là tiền đơn vị vận chuyển thu giúp. Thuộc order/delivery, không thuộc product.

## Tiền
1. Khách thanh toán.
2. Nhân viên/đơn vị vận chuyển đang giữ tiền.
3. Kế toán xác nhận đã nhận tiền từ nguồn.
4. Kế toán nhập quỹ.
5. Đơn vào `IN_FUND`.
6. Kế toán chọn nhiều đơn tạo OwnerHandover.
7. Server tự cộng tổng theo giá thu snapshot.
8. Chủ bấm đã nhận tiền.
9. Các mục liên quan chuyển `OWNER_RECEIVED`.

## Đã giao — Chưa nhập quỹ
Điều kiện: delivery = `DELIVERED` và chưa có fund entry hợp lệ.

Seller: chỉ đơn của mình, thấy số đơn và tổng giá thu snapshot.

Kế toán: thấy tất cả, nhóm theo seller, số đơn, tổng từng seller và tổng toàn bộ; chọn nhiều đơn nhập quỹ.

Chủ: thấy toàn bộ.

## Hàng hoàn
Đơn cũ giữ nguyên → product `RETURNED` → chủ kiểm tra → chủ bấm Tiếp tục bán → product `AVAILABLE` → hàng xuất hiện lại trong kho chung.

## Thiết bị
Tài khoản được nhận diện bằng số điện thoại đã chuẩn hóa và duy nhất. Gán số một lần, không đổi sau đó. Thành viên gửi một yêu cầu đổi/đăng ký thiết bị → Chủ xác nhận danh tính và máy đang hoạt động → duyệt yêu cầu → thành viên hoàn tất tạo passkey → trong một giao dịch máy mới thành `ACTIVE`, máy cũ bị `REVOKED`, các phiên cũ bị vô hiệu hóa và yêu cầu trùng bị kết thúc. Nếu tạo passkey thất bại, máy cũ vẫn hoạt động. Sau khi hoàn tất, thành viên đăng nhập bằng passkey. Mỗi tài khoản chỉ có một máy hoạt động và tối đa một yêu cầu máy đang chờ, tính chung giữa các luồng.

Đổi máy: máy mới chờ duyệt → Chủ xác nhận snapshot và duyệt → thành viên tạo passkey hợp lệ trên máy mới → máy mới `ACTIVE`, máy cũ `REVOKED`, session cũ bị hủy. Nếu tạo passkey thất bại, máy cũ vẫn dùng được.
