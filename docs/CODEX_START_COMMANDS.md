# CODEX START COMMANDS

## Khởi động dự án
Đọc `AGENTS.md` và toàn bộ tài liệu trong `docs/`. Không viết code trước khi đối chiếu spec, workflow, permission, security và acceptance tests. Sau đó triển khai từ P0 theo `docs/superpowers/plans/2026-08-31-mobile-inventory-sales-v1.md`. Làm từng task, test theo kế hoạch, commit từng deliverable và cập nhật `docs/EXECUTION_STATE.md`. Không tự mở rộng phạm vi.

## Tiếp tục phiên sau
Đọc `AGENTS.md`, `docs/EXECUTION_STATE.md`, spec và implementation plan. Tiếp tục đúng task chưa hoàn tất gần nhất. Không làm lại task đã hoàn thành nếu trạng thái và test đã xác nhận.

## Khi có lỗi
Đọc lỗi, tìm nguyên nhân gốc, đối chiếu product spec, workflows, permissions, security và acceptance tests. Sửa đúng invariant; không workaround, không nới quyền, không bỏ test. Chạy lại test liên quan rồi full suite cần thiết.

## Rà soát trước nghiệm thu
Rà soát toàn bộ implementation với spec và acceptance tests. Tìm đường vượt quyền, sai trạng thái, sai snapshot giá thu, sai tổng tiền, media public ngoài ý muốn, device chưa duyệt nhưng vẫn đọc dữ liệu, seller xem được đơn đã bán của người khác, hoặc lịch sử bị ghi đè. Sửa và chạy full suite trước khi đánh dấu `READY_FOR_UAT`.
