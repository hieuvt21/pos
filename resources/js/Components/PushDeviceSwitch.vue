<script setup>
import { computed } from 'vue';
import ToggleSwitch from 'primevue/toggleswitch';
import { useNotifications } from '@/composables/useNotifications';

/** Công tắc "Thông báo trên máy này" (chỉ cho máy đang dùng): ở chuông và Cài đặt → Thông báo → App. */
const { state, enablePush, disablePush } = useNotifications();

const TEXT = {
    insecure: 'Cần mở trang bằng địa chỉ https:// thì mới bật được thông báo trên máy.',
    unsupported: 'Trình duyệt này không hỗ trợ thông báo đẩy.',
    'ios-install': 'Trên iPhone/iPad: bấm nút Chia sẻ → “Thêm vào MH chính”, mở app từ biểu tượng đó rồi bật ở đây.',
    denied: 'Bạn đã chặn thông báo của trang này. Mở cài đặt trình duyệt (biểu tượng ổ khóa cạnh địa chỉ) để cho phép lại.',
};
const on = computed(() => state.push === 'on');
const available = computed(() => ['on', 'off', 'busy'].includes(state.push));
const hint = computed(() => {
    if (on.value && !state.pushEnabled) return 'Cửa hàng đang tắt thông báo qua app nên máy này chưa nhận được.';
    return on.value ? 'Đang bật: nhận thông báo cả khi đã tắt trang.' : 'Bật để nhận thông báo cả khi đã tắt trang.';
});
const toggle = (v) => (v ? enablePush() : disablePush());
</script>

<template>
    <div class="app-push">
        <template v-if="available">
            <label class="app-push-switch">
                <ToggleSwitch :modelValue="on" :disabled="state.push === 'busy'" @update:modelValue="toggle" />
                <span>
                    <strong>Thông báo trên máy này</strong>
                    <small>{{ hint }}</small>
                </span>
            </label>
            <small v-if="state.pushError" class="field-error">{{ state.pushError }}</small>
        </template>
        <p v-else-if="TEXT[state.push]" class="app-push-hint"><i class="pi pi-info-circle" aria-hidden="true" /> {{ TEXT[state.push] }}</p>
    </div>
</template>

<style>
.app-push-switch { display: flex; align-items: center; gap: 0.7rem; cursor: pointer; }
.app-push-switch .p-toggleswitch { flex: none; }
.app-push-switch > span { display: flex; flex-direction: column; line-height: 1.3; }
.app-push-switch strong { font-size: 0.88rem; }
.app-push-switch small, .app-push-hint { color: var(--app-muted); font-size: 0.8rem; }
.app-push-hint { margin: 0; line-height: 1.45; }
</style>
