# CRM V1 — UAT Checklist trên iPhone

## Cách chạy

- UAT URL phải là HTTPS thật, mở bằng Safari trên iPhone.
- Chuẩn bị Chủ, Kế toán, Seller A, Seller B và người giao hàng; dùng dữ liệu test riêng.
- Mỗi dòng đánh dấu `PASS` hoặc `FAIL`, ghi lại URL/thời điểm và ảnh màn hình khi cần.

## A. ĐĂNG NHẬP / THIẾT BỊ

- [ ] PASS / [ ] FAIL — iPhone mới chưa duyệt đăng nhập được nhưng không vào được dữ liệu nghiệp vụ.
- [ ] PASS / [ ] FAIL — Chủ nhìn thấy và duyệt thiết bị mới.
- [ ] PASS / [ ] FAIL — Face ID/passkey đăng nhập được trên thiết bị đã duyệt.
- [ ] PASS / [ ] FAIL — Đổi máy: máy mới ở trạng thái chờ duyệt.
- [ ] PASS / [ ] FAIL — Duyệt máy mới làm máy cũ bị revoke và request tiếp theo bị từ chối.

## B. KHO / SEARCH

- [ ] PASS / [ ] FAIL — Tìm exact code: kết quả đúng đứng đầu.
- [ ] PASS / [ ] FAIL — Tìm theo tên.
- [ ] PASS / [ ] FAIL — Tìm theo thương hiệu/từ khóa.
- [ ] PASS / [ ] FAIL — Tìm số côn; thử cả `8 con` và `8 côn`.
- [ ] PASS / [ ] FAIL — Tìm số búa.
- [ ] PASS / [ ] FAIL — Ba nhóm đúng: Treo tường / Vai bò / Khác.
- [ ] PASS / [ ] FAIL — Search/list phản hồi nhanh, dễ thao tác một tay trên iPhone.

## C. ẢNH

- [ ] PASS / [ ] FAIL — Chụp ảnh trực tiếp từ iPhone.
- [ ] PASS / [ ] FAIL — Upload HEIC thành công.
- [ ] PASS / [ ] FAIL — Ảnh được resize; có thumbnail.
- [ ] PASS / [ ] FAIL — Ảnh detail vẫn đủ rõ khi mở quick view/chi tiết.
- [ ] PASS / [ ] FAIL — EXIF/GPS không còn.
- [ ] PASS / [ ] FAIL — URL storage trực tiếp không xem được.
- [ ] PASS / [ ] FAIL — User/device không có quyền không xem được ảnh.

## D. BẢO DƯỠNG

- [ ] PASS / [ ] FAIL — Cập nhật spa vỏ thành công khi có ảnh mới gắn đúng event.
- [ ] PASS / [ ] FAIL — Không có ảnh mới thì bị chặn.
- [ ] PASS / [ ] FAIL — Ảnh cũ của sản phẩm không thỏa điều kiện.
- [ ] PASS / [ ] FAIL — Bảo dưỡng máy độc lập, không làm mất khả năng bán.

## E. KHÁCH HÀNG

- [ ] PASS / [ ] FAIL — Tìm bằng số điện thoại đã chuẩn hóa.
- [ ] PASS / [ ] FAIL — Tạo khách mới.
- [ ] PASS / [ ] FAIL — Tạo lại cùng số không sinh khách trùng.
- [ ] PASS / [ ] FAIL — Thêm/chọn địa chỉ.
- [ ] PASS / [ ] FAIL — Đơn lưu snapshot tên, số điện thoại và địa chỉ.

## F. BÁN HÀNG

- [ ] PASS / [ ] FAIL — Seller tạm chốt sản phẩm.
- [ ] PASS / [ ] FAIL — Seller khác vẫn thấy hàng đang tạm chốt và người giữ.
- [ ] PASS / [ ] FAIL — Seller giữ hàng chốt được đơn.
- [ ] PASS / [ ] FAIL — Tạo đơn nhiều sản phẩm.
- [ ] PASS / [ ] FAIL — Seller khác không xem được đơn đã bán.
- [ ] PASS / [ ] FAIL — Kế toán/Chủ vẫn xem được đơn đã bán.

## G. GIAO HÀNG

- [ ] PASS / [ ] FAIL — Đóng hàng.
- [ ] PASS / [ ] FAIL — Bàn giao đơn vị vận chuyển.
- [ ] PASS / [ ] FAIL — Giao nội bộ.
- [ ] PASS / [ ] FAIL — Cập nhật khách đã nhận.
- [ ] PASS / [ ] FAIL — Giao thất bại.
- [ ] PASS / [ ] FAIL — Thu hộ nằm ở đơn/giao hàng và hiển thị đúng.

## H. TIỀN

- [ ] PASS / [ ] FAIL — Seller thấy đơn của mình đã giao nhưng chưa nhập quỹ.
- [ ] PASS / [ ] FAIL — Kế toán thấy từng seller và tổng toàn bộ.
- [ ] PASS / [ ] FAIL — Nhập quỹ làm đơn rời danh sách chờ.
- [ ] PASS / [ ] FAIL — Tạo bàn giao Chủ.
- [ ] PASS / [ ] FAIL — Chủ chọn nhiều đơn.
- [ ] PASS / [ ] FAIL — Server tính tổng đúng từ snapshot, không nhận tổng client.
- [ ] PASS / [ ] FAIL — Chủ xác nhận đã nhận tiền.

## I. HÀNG HOÀN

- [ ] PASS / [ ] FAIL — Đơn cũ vẫn giữ nguyên lịch sử.
- [ ] PASS / [ ] FAIL — Sản phẩm chuyển `RETURNED`.
- [ ] PASS / [ ] FAIL — Chỉ Chủ cho tiếp tục bán.
- [ ] PASS / [ ] FAIL — Re-list chuyển `AVAILABLE` và hàng quay lại search chung.

## J. THÔNG BÁO

- [ ] PASS / [ ] FAIL — Có thông báo khi tạm chốt.
- [ ] PASS / [ ] FAIL — Có thông báo khi chốt đơn.
- [ ] PASS / [ ] FAIL — Có thông báo khi giao thành công.
- [ ] PASS / [ ] FAIL — Có thông báo khi nhập quỹ/bàn giao.
- [ ] PASS / [ ] FAIL — Có thông báo device approval.
- [ ] PASS / [ ] FAIL — Mở notification/deep-link đúng sản phẩm, đơn, phiếu hoặc thiết bị.
- [ ] PASS / [ ] FAIL — Lock screen không lộ tên khách, số điện thoại, địa chỉ, giá nhập, giá thu hoặc số tiền nhạy cảm.

## Kết luận UAT

- UAT URL:
- iPhone/iOS/Safari:
- Người thực hiện:
- Thời gian:
- Số PASS:
- Số FAIL:
- Blocker/ghi chú:
