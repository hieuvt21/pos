<script setup>
import { computed, ref } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import Button from 'primevue/button';
import Checkbox from 'primevue/checkbox';
import HelpTip from '@/Components/HelpTip.vue';
import { postJson } from '@/utils/postJson';

/**
 * Hồ sơ > Thông báo: chọn kênh riêng (App / Telegram riêng / Email riêng) cho từng loại thông báo mình được nhận,
 * kết nối Telegram riêng bằng link t.me/<bot>?start=<mã>.
 */
const props = defineProps({
    notify: { type: Object, required: true },
});

const saveOptions = { preserveScroll: true, preserveState: true };

const form = useForm({
    prefs: Object.fromEntries(props.notify.types.map((t) => [t.key, { ...t.mine }])),
});
const save = () => form.put(route('profile.notify'), saveOptions);

const groups = computed(() => {
    const out = [];
    for (const t of props.notify.types) {
        let g = out.find((x) => x.module === t.module);
        if (!g) out.push((g = { module: t.module, items: [] }));
        g.items.push(t);
    }
    return out;
});

const tg = computed(() => props.notify.telegram);
const mail = computed(() => props.notify.email);
const CHANNELS = computed(() => [
    { key: 'app', label: 'App', icon: 'pi pi-bell', on: true },
    { key: 'telegram', label: 'Telegram', icon: 'pi pi-send', on: tg.value.ready && tg.value.connected },
    { key: 'email', label: 'Email', icon: 'pi pi-envelope', on: mail.value.ready && !!mail.value.address },
]);

/* ---------- Kết nối Telegram ---------- */
const link = ref('');
const busy = ref('');
const result = ref(null);

async function connect() {
    busy.value = 'link';
    result.value = null;
    const r = await postJson(route('profile.telegram.link'));
    busy.value = '';
    if (!r.ok) {
        result.value = { ok: false, message: r.message };
        return;
    }
    link.value = r.url;
    window.open(r.url, '_blank', 'noopener');
}
async function check() {
    busy.value = 'check';
    result.value = null;
    const r = await postJson(route('profile.telegram.check'));
    busy.value = '';
    result.value = { ok: !!r.ok, message: r.message };
    if (r.ok) {
        link.value = '';
        router.reload({ only: ['notify'], preserveScroll: true });
    }
}
function disconnect() {
    if (!confirm('Ngắt kết nối Telegram riêng?')) return;
    router.delete(route('profile.telegram.disconnect'), saveOptions);
}
async function test() {
    busy.value = 'test';
    result.value = null;
    const r = await postJson(route('profile.notify.test'));
    busy.value = '';
    result.value = { ok: !!r.ok, message: r.message };
}
</script>

<template>
    <div class="np">
        <!-- Kênh riêng -->
        <div class="np-channels">
            <div class="np-ch">
                <i class="pi pi-send np-ch-icon" aria-hidden="true" />
                <div class="np-ch-main">
                    <strong>Telegram riêng</strong>
                    <small v-if="!tg.ready" class="field-hint">Cửa hàng chưa cài bot Telegram.</small>
                    <small v-else-if="tg.connected" class="np-ok">Đã kết nối<template v-if="tg.bot"> với @{{ tg.bot }}</template></small>
                    <small v-else class="field-hint">Chưa kết nối</small>
                </div>
                <template v-if="tg.ready">
                    <Button v-if="tg.connected" type="button" label="Ngắt" size="small" severity="secondary" text @click="disconnect" />
                    <Button v-else type="button" label="Kết nối" icon="pi pi-link" size="small" :loading="busy === 'link'" @click="connect" />
                </template>
            </div>
            <div v-if="link && !tg.connected" class="np-steps" role="status">
                <p>Telegram đã mở (nếu chưa, <a :href="link" target="_blank" rel="noopener">bấm vào đây</a>). Bấm <strong>Start / Bắt đầu</strong> trong Telegram, rồi quay lại bấm:</p>
                <Button type="button" label="Tôi đã bấm Start" icon="pi pi-check" size="small" :loading="busy === 'check'" @click="check" />
            </div>

            <div class="np-ch">
                <i class="pi pi-envelope np-ch-icon" aria-hidden="true" />
                <div class="np-ch-main">
                    <strong>Email riêng</strong>
                    <small v-if="!mail.ready" class="field-hint">Cửa hàng chưa cài máy chủ gửi thư.</small>
                    <small v-else-if="mail.address" class="np-ok">{{ mail.address }}</small>
                    <small v-else class="field-hint">Thêm email ở phần Thông tin cá nhân.</small>
                </div>
            </div>

            <p v-if="result" class="np-result" :class="result.ok ? 'is-ok' : 'is-fail'" role="status">
                <i :class="result.ok ? 'pi pi-check-circle' : 'pi pi-exclamation-triangle'" aria-hidden="true" />
                {{ result.message }}
            </p>
        </div>

        <!-- Loại thông báo -->
        <form novalidate @submit.prevent="save">
            <p v-if="!notify.types.length" class="field-hint">Bạn chưa nhận loại thông báo nào.</p>
            <div v-else class="np-list">
                <template v-for="g in groups" :key="g.module">
                    <div class="np-group">{{ g.module }}</div>
                    <div v-for="t in g.items" :key="t.key" class="np-row">
                        <div class="np-type">
                            <span>{{ t.label }}</span>
                            <HelpTip v-if="t.hint">{{ t.hint }}</HelpTip>
                            <small v-if="!t.shop_on" class="np-off">cửa hàng đang tắt</small>
                        </div>
                        <div class="np-cells">
                            <label v-for="c in CHANNELS" :key="c.key" class="np-cell" :class="{ 'is-off': !c.on }" :title="c.on ? c.label : `${c.label}: chưa sẵn sàng`">
                                <Checkbox v-model="form.prefs[t.key][c.key]" binary :inputId="`np-${t.key}-${c.key}`" :disabled="!c.on || !t.shop_on" />
                                <i :class="c.icon" aria-hidden="true" />
                                <span class="np-cell-label">{{ c.label }}</span>
                            </label>
                        </div>
                    </div>
                </template>
            </div>

            <div class="dialog-actions">
                <span v-if="form.recentlySuccessful" class="pf-saved" role="status">Đã lưu.</span>
                <Button
                    v-if="CHANNELS[1].on || CHANNELS[2].on"
                    type="button"
                    label="Gửi thử"
                    icon="pi pi-send"
                    severity="secondary"
                    outlined
                    :loading="busy === 'test'"
                    @click="test"
                />
                <Button type="submit" label="Lưu" icon="pi pi-check" :loading="form.processing" :disabled="!notify.types.length" />
            </div>
        </form>
    </div>
</template>

<style>
.np-channels { display: flex; flex-direction: column; gap: 0.5rem; margin-bottom: 1rem; }
.np-ch { display: flex; align-items: center; gap: 0.7rem; padding: 0.6rem 0.75rem; border-radius: 0.8rem; background: var(--app-fill, rgba(255, 255, 255, 0.6)); }
.np-ch-icon { color: var(--app-primary); font-size: 1.1rem; }
.np-ch-main { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 0.05rem; }
.np-ch-main strong { font-weight: 500; font-size: 0.92rem; }
.np-ok { color: #15803d; font-size: 0.8rem; overflow: hidden; text-overflow: ellipsis; }
.np-steps { display: flex; flex-direction: column; align-items: flex-start; gap: 0.5rem; padding: 0.6rem 0.8rem; border-radius: 0.8rem; background: #eff6ff; font-size: 0.88rem; }
.np-steps p { margin: 0; }
.np-result { display: flex; gap: 0.45rem; align-items: flex-start; margin: 0; padding: 0.6rem 0.8rem; border-radius: 0.7rem; font-size: 0.88rem; }
.np-result .pi { margin-top: 0.15rem; }
.np-result.is-ok { background: #f0fdf4; color: #166534; }
.np-result.is-fail { background: #fef2f2; color: #991b1b; }
.np-group { padding: 0.8rem 0 0.25rem; font-size: 0.76rem; font-weight: 600; text-transform: uppercase; letter-spacing: 0.03em; color: var(--app-primary); }
.np-row { display: flex; align-items: center; justify-content: space-between; gap: 0.5rem; padding: 0.45rem 0; border-top: 1px solid var(--app-line); }
.np-type { display: flex; align-items: center; flex-wrap: wrap; gap: 0.3rem; min-width: 0; font-size: 0.9rem; }
.np-off { color: #b45309; font-size: 0.72rem; }
.np-cells { display: flex; gap: 0.9rem; flex: none; }
.np-cell { display: inline-flex; align-items: center; gap: 0.3rem; cursor: pointer; font-size: 0.82rem; color: var(--app-muted); }
.np-cell.is-off { opacity: 0.5; cursor: default; }
@media (max-width: 767px) {
    .np-row { flex-direction: column; align-items: flex-start; }
}
</style>
