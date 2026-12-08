# AGENTS.md — Quy tắc triển khai hệ thống quản lý kho V1

## Mục tiêu
Xây dựng một PWA mobile-first, dùng chủ yếu trên iPhone, phục vụ quản lý hàng hóa, bảo dưỡng, bán hàng, giao hàng, dòng tiền, thông báo và phê duyệt nội bộ.

## Quy tắc tối cao
1. Đọc toàn bộ tài liệu trong `docs/` trước khi sửa code.
2. Không tự phát minh nghiệp vụ ngoài tài liệu và không mở rộng thành nền tảng kiểu Airtable.
3. Mobile-first từ đầu; không xây admin desktop rồi thu nhỏ xuống mobile.
4. Tác vụ thường ngày ưu tiên bottom sheet/modal trên cùng màn hình.
5. Quyền phải kiểm tra ở backend; ẩn nút frontend không phải phân quyền.
6. Không xóa lịch sử nghiệp vụ để sửa dữ liệu; dùng trạng thái/sự kiện/hủy/hoàn.
7. Mọi thay đổi nhạy cảm phải có audit log.
8. Ảnh nội bộ private tuyệt đối, không URL public cố định.
9. Ảnh iPhone phải resize, strip metadata và xóa bản gốc sau xử lý thành công.
10. Mỗi phase phải có test, test xanh và cập nhật `docs/EXECUTION_STATE.md` trước khi đi tiếp.
11. Không bỏ test để làm pipeline xanh.
12. Nếu requirement và code mâu thuẫn, requirement trong bộ tài liệu này thắng.
13. PRODUCT-FIRST: sản phẩm là trung tâm của giao diện; màn hình chính ưu tiên tìm và thao tác trên sản phẩm.
14. SEARCH-FIRST: một ô tìm kiếm duy nhất cho mã, tên và từ khóa; kết quả phải phản hồi nhanh trên iPhone.
15. Phân loại chính trên giao diện kho chỉ gồm 3 nhóm: `Đồng hồ treo tường`, `Đồng hồ vai bò`, `Khác`. Dữ liệu chi tiết vẫn được lưu ở backend để phục vụ tìm kiếm.
16. Card sản phẩm tối giản: ảnh thumbnail, mã, tên, số búa và trạng thái; chỉ thêm nhãn phụ khi thật sự cần.
17. Hành động phải theo ngữ cảnh: chỉ hiện 1–2 nút chính phù hợp với trạng thái và quyền; hành động phụ đưa vào menu `•••`.
18. Ưu tiên quick view + bottom sheet; chỉ mở hồ sơ chi tiết khi người dùng yêu cầu.

## Stack bị khóa
- Frontend: React + TypeScript + PWA
- Backend: Laravel
- Database: PostgreSQL
- Media: S3-compatible private object storage
- Auth: tài khoản nội bộ + Passkey/WebAuthn + Face ID
- Device approval: một nhân viên mặc định một iPhone được duyệt
- Search: PostgreSQL ở V1
- Queue/cache: chỉ thêm Redis khi có nhu cầu thật
- Container: Docker Compose

## Cách làm
- TDD cho invariant, quyền, tiền và media.
- Task nhỏ, review được, commit theo deliverable.
- YAGNI; không thêm dashboard, CRM, chat hoặc workflow builder nếu spec không yêu cầu.

## Kiểm soát từ khóa nhãn hiệu và SHTT

Khi rà soát hoặc biên tập nội dung website, áp dụng đầy đủ [Quy tắc kiểm soát từ khóa nhãn hiệu và SHTT](docs/TRADEMARK_RULES.md) do người dùng cung cấp. Trước thay đổi hàng loạt, báo cáo nội dung phát hiện và phương án xử lý để được phê duyệt.
