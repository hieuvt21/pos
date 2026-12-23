<script setup>
import { computed, ref, watch } from 'vue';
import Button from 'primevue/button';
import AppDialog from './AppDialog.vue';
import { copyText } from '@/utils/copyText';

/**
 * Hộp hiện sau khi đặt lại mật khẩu (nhân viên) hoặc cấp đăng nhập (khách): trang đăng nhập, tên đăng nhập, mật khẩu tạm,
 * hạn dùng và nút chép để gửi cho người đó.
 *   <TempPasswordDialog v-model:visible="open" :name="u.name" :login="u.username" :url="route('login')" :password="tempPassword.value" :until="u.temp?.until" />
 */
const visible = defineModel('visible', { type: Boolean, default: false });
const props = defineProps({
    name: { type: String, default: '' },
    login: { type: String, default: '' },
    loginLabel: { type: String, default: 'Tên đăng nhập' },
    url: { type: String, default: '' },
    password: { type: String, default: '' },
    until: { type: String, default: null },
});

const copied = ref(false);
const failed = ref(false);
watch(visible, () => (copied.value = failed.value = false));

const rows = computed(() => [
    { label: 'Trang đăng nhập', value: props.url, link: true },
    { label: props.loginLabel, value: props.login },
    { label: 'Mật khẩu tạm', value: props.password },
    { label: 'Dùng được đến', value: props.until },
].filter((r) => r.value));

async function copy() {
    const ok = await copyText([...rows.value.map((r) => `${r.label}: ${r.value}`), 'Đăng nhập xong hãy đặt mật khẩu mới.'].join('\n'));
    copied.value = ok;
    failed.value = !ok;
}
</script>

<template>
    <AppDialog v-model:visible="visible" header="Thông tin đăng nhập" :focusFirst="false" :style="{ width: '26rem' }" :breakpoints="{ '640px': '94vw' }">
        <p class="tpd-lead">Gửi cho <strong>{{ name }}</strong>. Đăng nhập xong phải đặt mật khẩu mới.</p>
        <dl class="tpd-list">
            <div v-for="r in rows" :key="r.label">
                <dt>{{ r.label }}</dt>
                <dd><a v-if="r.link" :href="r.value" target="_blank" rel="noopener">{{ r.value }}</a><template v-else>{{ r.value }}</template></dd>
            </div>
        </dl>
        <p v-if="failed" class="field-error" role="alert">Máy này không cho chép. Hãy giữ vào chữ để chép.</p>
        <div class="dialog-actions">
            <Button label="Đóng" severity="secondary" outlined @click="visible = false" />
            <Button :label="copied ? 'Đã chép' : 'Chép nội dung'" :icon="copied ? 'pi pi-check' : 'pi pi-copy'" @click="copy" />
        </div>
        <span class="sr-only" role="status">{{ copied ? 'Đã chép nội dung' : '' }}</span>
    </AppDialog>
</template>

<style>
.tpd-lead { margin: 0 0 var(--app-gap-sm); }
.tpd-list { display: grid; margin: 0; border: 1px solid var(--app-line); border-radius: 0.8rem; }
.tpd-list > div { display: flex; justify-content: space-between; gap: var(--app-gap-sm); padding: 0.65rem 0.8rem; }
.tpd-list > div + div { border-top: 1px solid var(--app-line); }
.tpd-list dt { flex: none; color: var(--app-muted); font-size: 0.88rem; }
.tpd-list dd { margin: 0; min-width: 0; font-weight: 600; text-align: right; overflow-wrap: anywhere; }
.tpd-list a { color: var(--app-primary); }
</style>
