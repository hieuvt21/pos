<script setup>
import { ref } from 'vue';
import Popover from 'primevue/popover';

/**
 * Biểu tượng ? đặt cạnh tiêu đề; bấm vào thì hiện nội dung chú thích trong một khung nổi
 * (bấm ra ngoài hoặc nhấn Esc để đóng). Dùng thay cho các dòng chú thích nhỏ dưới ô nhập.
 * Dùng trực tiếp cạnh tiêu đề/nhãn dạng công tắc, hoặc qua <FieldLabel> cho nhãn của ô nhập.
 * Phím Tab bỏ qua biểu tượng này (tabindex -1) để chuyển thẳng sang ô nhập kế tiếp; vẫn bấm / chạm được.
 * `hover`: có chuột thì rê vào là hiện, rời ra là ẩn (bấm thì giữ mở); máy cảm ứng vẫn chạm để mở. `icon` đổi biểu tượng.
 */
const props = defineProps({
    label: { type: String, default: 'Xem chú thích' }, // tên của nút cho trình đọc màn hình
    icon: { type: String, default: 'pi pi-question-circle' },
    hover: { type: Boolean, default: false },
});

const popover = ref(null);
const open = ref(false);
let viaHover = false; // đang mở do rê chuột (rời chuột thì ẩn)

function toggle(event) {
    if (viaHover) {
        viaHover = false; // đã mở bằng rê chuột: bấm thì giữ mở đến khi bấm ra ngoài
        return;
    }
    popover.value?.toggle(event);
}
function onEnter(event) {
    if (!props.hover || event.pointerType !== 'mouse' || open.value) return;
    viaHover = true;
    popover.value?.show(event, event.currentTarget);
}
function onLeave(event) {
    if (!viaHover || event.pointerType !== 'mouse') return;
    viaHover = false;
    popover.value?.hide();
}
function onHide() {
    open.value = false;
    viaHover = false;
}
</script>

<template>
    <span class="help-tip">
        <button
            type="button"
            tabindex="-1"
            class="help-tip-btn"
            :aria-label="label"
            aria-haspopup="true"
            :aria-expanded="open"
            @click.stop.prevent="toggle"
            @pointerenter="onEnter"
            @pointerleave="onLeave"
        >
            <i :class="icon" aria-hidden="true" />
        </button>
        <Popover ref="popover" class="help-tip-pop" @show="open = true" @hide="onHide">
            <div class="help-tip-body"><slot /></div>
        </Popover>
    </span>
</template>

<style>
.help-tip { display: inline-flex; align-items: center; vertical-align: middle; }
/* Nút 24px (đủ lớn để chạm) nhưng cao ngoài chỉ 1rem nhờ margin âm, nên không làm dòng tiêu đề cao thêm */
.help-tip-btn { display: inline-flex; align-items: center; justify-content: center; width: 1.5rem; height: 1.5rem; margin: -0.25rem 0; padding: 0; border: 0; border-radius: 999px; background: transparent; color: var(--app-muted); font-size: 1rem; line-height: 1; cursor: pointer; }
.help-tip-btn:hover, .help-tip-btn[aria-expanded="true"] { color: var(--app-primary); background: var(--app-primary-soft); }
.help-tip-btn:focus-visible { outline: 2px solid var(--app-primary); outline-offset: 1px; }
.help-tip-body { max-width: 19rem; font-size: 0.88rem; font-weight: 400; line-height: 1.5; text-transform: none; }
</style>
