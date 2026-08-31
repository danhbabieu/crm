# CRM V1 — Staging checklist

Mỗi mục đánh dấu `PASS`, `FAIL` hoặc `BLOCKED`; không dùng môi trường HTTP local để kết luận WebAuthn/Web Push đã đạt.

- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Domain UAT thật đã trỏ đúng staging.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — HTTPS hợp lệ; frontend và `/api` dùng cùng origin.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — PostgreSQL riêng cho UAT đã migrate và seed bằng `Database\Seeders\UatSeeder`.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Bucket S3-compatible là private; không có public URL/directory listing.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — `APP_URL`, WebAuthn RP ID và allowed origin khớp domain HTTPS.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — `PASSKEYS_USER_HANDLE_SECRET` ổn định được cấp qua secret manager.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — VAPID public/private key được cấp; Web Push chỉ bật sau khi HTTPS hoạt động.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Toàn bộ biến trong `backend/.env.uat.example` đã được điền ngoài Git.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Backup PostgreSQL và media private đã tạo, kiểm tra file và diễn tập restore.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Owner bootstrap đã chạy; tài khoản Chủ đăng ký passkey thành công.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — iPhone mới ở PENDING, được Chủ duyệt, và máy cũ bị revoke khi đổi máy.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — PWA được Add to Home Screen và mở ở standalone mode.
- [ ] PASS / [ ] FAIL / [ ] BLOCKED — Hoàn tất toàn bộ `docs/UAT_CHECKLIST.md` trên iPhone thật.

Lệnh kiểm tra trước UAT:

```sh
cd /Users/imac24-2125d/Developer/crm
UAT_ENV_FILE=/đường/dẫn/được-bảo-vệ/.env scripts/uat-checks.sh
```
