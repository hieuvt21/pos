<script setup>
import { computed, onMounted, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { useConfirm } from 'primevue/useconfirm';
import Button from 'primevue/button';
import ToggleSwitch from 'primevue/toggleswitch';
import HelpTip from '@/Components/HelpTip.vue';
import { useAppCache } from '@/composables/useAppCache';

/** Bộ nhớ đệm: công tắc chung (người quản lý cài đặt), xóa cache máy này (ai cũng bấm được), xóa cache mọi máy. */
defineProps({ canManage: { type: Boolean, default: false } });

const confirm = useConfirm();
const { enabled, supported, state, countFiles, clearDevice } = useAppCache();
const busy = ref('');
onMounted(countFiles);

const deviceText = computed(() => {
    if (!supported) return 'Máy này chưa dùng được: cần mở app bằng địa chỉ https://.';
    if (!enabled.value) return 'Đang tắt: máy này không lưu gì.';
    return state.files ? `Máy này đang lưu sẵn ${state.files} tệp.` : 'Máy này đang chuẩn bị lưu.';
});

const send = (what, method, url, data) => {
    busy.value = what;
    router[method](url, data, { preserveScroll: true, onFinish: () => (busy.value = '') });
};
const toggle = (v) => send('toggle', 'put', route('app-cache.update'), { enabled: v });

function clearMine() {
    busy.value = 'mine';
    clearDevice();
}
function clearAll() {
    confirm.require({
        header: 'Xóa cache mọi máy',
        message: 'Mọi máy sẽ tự xóa phần đã lưu và tải lại ở lần mở app kế tiếp. Dữ liệu cửa hàng không bị ảnh hưởng.',
        icon: 'pi pi-refresh',
        rejectLabel: 'Hủy',
        acceptLabel: 'Xóa cache',
        rejectProps: { severity: 'secondary', outlined: true },
        accept: () => send('all', 'post', route('app-cache.clear'), {}),
    });
}
</script>

<template>
    <section class="app-panel cp-panel" aria-labelledby="cp-title">
        <div class="app-toolbar">
            <h2 id="cp-title" class="cp-title">
                Bộ nhớ đệm
                <HelpTip label="Bộ nhớ đệm là gì">
                    Lưu sẵn giao diện, chữ và biểu tượng trên máy để mở app nhanh hơn, và tải trước trang khi rê chuột hoặc chạm vào menu.
                    Số liệu (tiền, tồn kho, hóa đơn) luôn lấy mới từ máy chủ, không lưu trên máy.
                </HelpTip>
            </h2>
        </div>

        <div class="ap-body cp-body">
            <label v-if="canManage" class="cp-switch">
                <ToggleSwitch :modelValue="enabled" :disabled="busy === 'toggle'" @update:modelValue="toggle" />
                <span>
                    <strong>Dùng bộ nhớ đệm cho cả cửa hàng</strong>
                    <small>Đang chỉnh sửa app thì nên tắt.</small>
                </span>
            </label>

            <p class="cp-device">{{ deviceText }}</p>

            <div class="cp-actions">
                <Button label="Xóa cache máy này" icon="pi pi-trash" severity="secondary" outlined :loading="busy === 'mine'" @click="clearMine" />
                <Button v-if="canManage" label="Xóa cache mọi máy" icon="pi pi-refresh" severity="secondary" outlined :loading="busy === 'all'" @click="clearAll" />
            </div>
        </div>
    </section>
</template>

<style>
.cp-panel { margin: 1rem 0; }
.cp-title { display: flex; align-items: center; gap: 0.25rem; margin: 0; font-size: 1.02rem; font-weight: 700; }
.cp-body { display: grid; gap: 0.9rem; }
.cp-switch { display: flex; align-items: center; gap: 0.8rem; min-height: 2.75rem; cursor: pointer; }
.cp-switch .p-toggleswitch { flex: none; }
.cp-switch > span { display: grid; line-height: 1.35; }
.cp-switch small, .cp-device { color: var(--app-muted); font-size: 0.86rem; }
.cp-device { margin: 0; }
.cp-actions { display: flex; flex-wrap: wrap; gap: var(--app-gap-btn); }
@media (max-width: 480px) {
    .cp-actions .p-button { flex: 1 1 100%; }
}
</style>
