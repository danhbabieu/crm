# Chi tiết sản phẩm gọn và chọn ảnh — Thiết kế

**Mục tiêu:** Làm quick view sản phẩm dễ quét trên iPhone, giữ các luồng nghiệp vụ hiện có, mở ảnh lớn để xem/tải/thay theo quyền và cho biết ai đang giữ/chốt sản phẩm.

**Phạm vi:** Giữ bottom sheet; ảnh chi tiết lớn hơn và nằm cạnh thông số; thông số không có icon, không chia ô, nhãn và giá trị cùng dòng sau dấu hai chấm; hiển thị các giá API đã trả theo quyền. Sheet cuộn được trên màn hình thấp. Ảnh ở danh sách và chi tiết mở cùng trình xem lớn; trình xem dùng API media riêng tư, tải ảnh về và thay ảnh theo quyền trường. Chỉ có một nút chọn ảnh nhỏ cạnh ảnh; input không ép camera để trình duyệt thiết bị đưa lựa chọn chụp/thư viện. API bổ sung `status_by` từ quan hệ seller hiện có để cho thấy tên người tạm chốt/đã chốt.

**Phương án:** A giữ quick view hiện tại và chỉnh bố cục/chọn ảnh; B tách hồ sơ chi tiết thành trang riêng. Chọn A theo quyết định của người dùng vì ít đổi luồng và khớp UX mobile-first hiện hành.

**Ràng buộc:** Không đổi giá/quyền/nghiệp vụ, cách resize/convert hoặc lưu trữ ảnh. Không gửi thêm giá ngoài các trường API đã cho phép. Ảnh luôn qua endpoint xác thực, nút thay ảnh tuân theo `editable_fields`. Vùng chạm icon tối thiểu 38px; nút nghiệp vụ tối thiểu 44px.

**Tiêu chí chấp nhận:** Một nút ảnh dùng bộ chọn nguồn của thiết bị; ảnh chi tiết lớn, ảnh ở danh sách và chi tiết mở viewer; tải ảnh và thay ảnh qua quyền hiện có; thông số hiển thị không icon/không ô, nhãn và giá trị cùng dòng; thông tin/giá giữ nguyên giới hạn quyền; RESERVED/CONFIRMED hiển thị tên người; sheet cuộn được.
