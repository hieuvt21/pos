<script setup>
import { computed, ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import Button from 'primevue/button';
import { useInstallApp } from '@/composables/useInstallApp';

/*
 * Ô mời cài app của trang đang mở, hiện khi đến từ Hệ thống → Cài đặt app (đường dẫn có ?cai-app=1).
 * Trình duyệt chỉ mời cài app của trang đang mở, nên app riêng (vd. Chấm công) được cài tại trang của nó.
 */
const page = usePage();
const { app, standalone, install } = useInstallApp();
const closed = ref(false);

const asked = computed(() => new URLSearchParams(page.url.split('?')[1] ?? '').has('cai-app'));
watch(asked, () => (closed.value = false)); // khung app giữ nguyên khi đổi trang: lần mời sau vẫn hiện
const show = computed(() => asked.value && !standalone.value && !closed.value && !!app.value);

async function go() {
    if (await install()) closed.value = true;
}
</script>

<template>
    <div v-if="show" class="app-iabanner glass" role="region" :aria-label="`Cài app ${app.name}`">
        <img v-if="app.icon" :src="app.icon" alt="" width="44" height="44" />
        <div class="app-iabanner-text">
            <strong>Cài app {{ app.name }}</strong>
            <span>Thêm vào màn hình chính để mở nhanh.</span>
        </div>
        <Button label="Cài app" icon="pi pi-download" size="small" @click="go" />
        <Button icon="pi pi-times" text rounded severity="secondary" size="small" aria-label="Đóng ô cài app" @click="closed = true" />
    </div>
</template>

<style>
.app-iabanner { display: flex; align-items: center; gap: 0.7rem; margin: 0 0 1rem; padding: 0.6rem 0.6rem 0.6rem 0.8rem; border-radius: var(--app-radius); }
.app-iabanner img { flex: none; width: 2.75rem; height: 2.75rem; border-radius: 0.75rem; box-shadow: 0 3px 10px rgba(28, 58, 68, 0.18); }
.app-iabanner-text { display: grid; flex: 1; min-width: 0; gap: 0.1rem; }
.app-iabanner-text span { color: var(--app-muted); font-size: 0.84rem; }
</style>
