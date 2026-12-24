# POS Tạp hoá

**Đọc `tom-tat.md` trước khi làm bất cứ việc gì.** Quy ước, kiến trúc module và việc còn lại đều ở đó; chi tiết từng module ở `docs/modules/<ten>.md`.

Hai file sau chỉ tìm đúng phần cần, không đọc cả file:
- `docs/quyet-dinh.md`: các quyết định đã chốt và lý do ("quyết định #NN" là số ở đây). Tìm ở đây trước khi đổi cách làm đang có.
- `docs/nhat-ky.md`: nhật ký thay đổi.

Quy tắc:
- Trả lời và viết giao diện bằng tiếng Việt, ngắn gọn; chưa rõ thì hỏi lại.
- Không cài Laravel Boost (dự án đã có quy ước riêng trong `tom-tat.md`).
- Đang làm thì chạy test của phần vừa sửa. Xong việc thì chạy `pint` và cả bộ `pest` một lần. Chỉ sửa tài liệu thì không cần chạy.
- Xong việc thì cập nhật tài liệu: mục 8, 10 của `tom-tat.md` (trạng thái, việc còn lại), `docs/modules/<ten>.md`, và một mục ngắn trong `docs/nhat-ky.md`. Quyết định mới thì thêm vào `docs/quyet-dinh.md`; quy ước mới thì sửa đúng mục của `tom-tat.md`.
