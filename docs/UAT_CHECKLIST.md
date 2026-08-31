# CRM V1 — UAT Checklist trên iPhone

## Cách chạy

- UAT URL phải là HTTPS thật, mở bằng Safari trên iPhone.
- Chuẩn bị Chủ, Kế toán, Seller A, Seller B và người giao hàng; dùng dữ liệu test riêng.
- Mỗi dòng đánh dấu `PASS` hoặc `FAIL`, ghi lại URL/thời điểm và ảnh màn hình khi cần.

## A. ĐĂNG NHẬP / THIẾT BỊ

- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Expected: iPhone mới chưa duyệt đăng nhập được nhưng không vào được dữ liệu nghiệp vụ.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Expected: Chủ nhìn thấy và duyệt thiết bị mới.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Expected: Face ID/passkey đăng nhập được trên thiết bị đã duyệt.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Expected: Đổi máy: máy mới ở trạng thái chờ duyệt.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Expected: Duyệt máy mới làm máy cũ bị revoke và request tiếp theo bị từ chối.

## B. KHO / SEARCH

- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Expected: Tìm exact code: kết quả đúng đứng đầu.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Expected: Tìm theo tên.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Expected: Tìm theo thương hiệu/từ khóa.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Expected: Tìm số côn; thử cả `8 con` và `8 côn`.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Expected: Tìm số búa.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Expected: Ba nhóm đúng: Treo tường / Vai bò / Khác.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Expected: Search/list phản hồi nhanh, dễ thao tác một tay trên iPhone.

## C. ẢNH

- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Expected: Chụp ảnh trực tiếp từ iPhone.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Expected: Upload HEIC thành công.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Expected: Ảnh được resize; có thumbnail.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Expected: Ảnh detail vẫn đủ rõ khi mở quick view/chi tiết.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Expected: EXIF/GPS không còn.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Expected: URL storage trực tiếp không xem được.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Expected: User/device không có quyền không xem được ảnh.

## D. BẢO DƯỠNG

- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Expected: Cập nhật spa vỏ thành công khi có ảnh mới gắn đúng event.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Expected: Không có ảnh mới thì bị chặn.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Expected: Ảnh cũ của sản phẩm không thỏa điều kiện.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Expected: Bảo dưỡng máy độc lập, không làm mất khả năng bán.

## E. KHÁCH HÀNG

- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Expected: Tìm bằng số điện thoại đã chuẩn hóa.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Expected: Tạo khách mới.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Expected: Tạo lại cùng số không sinh khách trùng.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Expected: Thêm/chọn địa chỉ.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Expected: Đơn lưu snapshot tên, số điện thoại và địa chỉ.

## F. BÁN HÀNG

- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Expected: Seller tạm chốt sản phẩm.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Expected: Seller khác vẫn thấy hàng đang tạm chốt và người giữ.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Expected: Seller giữ hàng chốt được đơn.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Expected: Tạo đơn nhiều sản phẩm.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Expected: Seller khác không xem được đơn đã bán.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Expected: Kế toán/Chủ vẫn xem được đơn đã bán.

## G. GIAO HÀNG

- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Expected: Đóng hàng.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Expected: Bàn giao đơn vị vận chuyển.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Expected: Giao nội bộ.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Expected: Cập nhật khách đã nhận.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Expected: Giao thất bại.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Expected: Thu hộ nằm ở đơn/giao hàng và hiển thị đúng.

## H. TIỀN

- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Expected: Seller thấy đơn của mình đã giao nhưng chưa nhập quỹ.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Expected: Kế toán thấy từng seller và tổng toàn bộ.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Expected: Nhập quỹ làm đơn rời danh sách chờ.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Expected: Tạo bàn giao Chủ.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Expected: Chủ chọn nhiều đơn.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Expected: Server tính tổng đúng từ snapshot, không nhận tổng client.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Expected: Chủ xác nhận đã nhận tiền.

## I. HÀNG HOÀN

- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Expected: Đơn cũ vẫn giữ nguyên lịch sử.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Expected: Sản phẩm chuyển `RETURNED`.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Expected: Chỉ Chủ cho tiếp tục bán.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Expected: Re-list chuyển `AVAILABLE` và hàng quay lại search chung.

## J. THÔNG BÁO

- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Expected: Có thông báo khi tạm chốt.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Expected: Có thông báo khi chốt đơn.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Expected: Có thông báo khi giao thành công.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Expected: Có thông báo khi nhập quỹ/bàn giao.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Expected: Có thông báo device approval.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Expected: Mở notification/deep-link đúng sản phẩm, đơn, phiếu hoặc thiết bị.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Expected: Lock screen không lộ tên khách, số điện thoại, địa chỉ, giá nhập, giá thu hoặc số tiền nhạy cảm.

## Kết luận UAT

- UAT URL:
- iPhone/iOS/Safari:
- Người thực hiện:
- Thời gian:
- Số PASS:
- Số FAIL:
- Blocker/ghi chú:
