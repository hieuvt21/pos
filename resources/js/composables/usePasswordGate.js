import { reactive } from 'vue';
import { useConfirm } from 'primevue/useconfirm';

/*
 * Hỏi mật khẩu trước thao tác quan trọng (Core\Support\PasswordGate, quyết định #124). Người đang thao tác nhập
 * mật khẩu của chính mình; nhập đúng thì 10 phút sau không hỏi lại trên máy này (server nhớ theo phiên,
 * prop `auth.password_fresh` = số giây còn lại). Hộp hỏi: Components/PasswordGateDialog.vue, gắn một lần ở AppShell.
 *
 *   const { guard, confirmImportant } = usePasswordGate();
 *   guard(() => form.put(url), { header: 'Đổi loại cửa hàng' });   // vừa nhập trong 10 phút thì chạy luôn
 *   confirmImportant({ header, message, acceptLabel, danger, accept }); // hộp xác nhận; chưa nhập mật khẩu thì
 *                                                                      // hộp hỏi mật khẩu thay luôn hộp xác nhận
 * Xóa dữ liệu, tạo / xóa dữ liệu mẫu luôn hỏi: ô mật khẩu nằm sẵn trong hộp của chúng, không dùng file này.
 */

/** Trạng thái hộp hỏi mật khẩu (PasswordGateDialog đọc). */
export const gate = reactive({ open: false, header: '', message: '', acceptLabel: '', danger: false, resolve: null });

let freshUntil = 0; // mốc hết hạn theo đồng hồ máy (ms)

/** Cập nhật số giây còn lại (từ prop sau mỗi lần tải trang, hoặc từ server sau khi nhập đúng). */
export function syncFresh(seconds) {
    freshUntil = seconds > 0 ? Date.now() + seconds * 1000 - 3000 : 0; // trừ 3 giây cho chênh lệch đường truyền
}

export const isFresh = () => Date.now() < freshUntil;

/** Mở hộp hỏi mật khẩu. Trả về true khi nhập đúng, false khi bấm Hủy. */
export function askPassword({ header = 'Nhập mật khẩu', message = '', acceptLabel = 'Xác nhận', danger = false } = {}) {
    gate.resolve?.(false); // hộp đang mở dở (bấm hai nút liền): coi như hủy
    return new Promise((resolve) => Object.assign(gate, { open: true, header, message, acceptLabel, danger, resolve }));
}

export function usePasswordGate() {
    const confirm = useConfirm();

    async function guard(action, options = {}) {
        if (isFresh() || (await askPassword(options))) action();
    }

    function confirmImportant({ header, message, acceptLabel = 'Đồng ý', danger = false, icon = 'pi pi-exclamation-triangle', accept }) {
        if (!isFresh()) {
            askPassword({ header, message, acceptLabel, danger }).then((ok) => ok && accept());
            return;
        }
        confirm.require({
            header,
            message,
            icon,
            rejectLabel: 'Hủy',
            acceptLabel,
            rejectProps: { severity: 'secondary', outlined: true },
            acceptProps: danger ? { severity: 'danger' } : {},
            accept,
        });
    }

    return { guard, confirmImportant, askPassword, isFresh };
}
