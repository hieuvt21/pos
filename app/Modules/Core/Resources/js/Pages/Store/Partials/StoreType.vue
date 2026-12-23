<script setup>
import { computed } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { useConfirm } from 'primevue/useconfirm';
import Button from 'primevue/button';
import ToggleSwitch from 'primevue/toggleswitch';
import HelpTip from '@/Components/HelpTip.vue';
import { usePasswordGate } from '@/composables/usePasswordGate';

/**
 * Tab "Loại cửa hàng": chọn mẫu (Spa, Bán lẻ) thì các công tắc chạy theo mẫu; gạt một công tắc thì thành "Tùy chỉnh".
 * Tắt tính năng chỉ ẩn và chặn, không xóa dữ liệu; đang có dữ liệu dùng dở thì hỏi lại trước khi lưu.
 * Lưu cần nhập mật khẩu (nhớ 10 phút, quyết định #124).
 */
const props = defineProps({
    // { store_type, types: [{ key, label, icon, hint, flags }], items: [{ key, label, help, on, in_use: [{ label, count }] }] }
    features: { type: Object, required: true },
});

const confirm = useConfirm();
const { guard } = usePasswordGate();
const form = useForm({
    store_type: props.features.store_type,
    flags: Object.fromEntries(props.features.items.map((i) => [i.key, i.on])),
});

function pickType(type) {
    form.store_type = type.key;
    if (type.flags) form.flags = { ...form.flags, ...type.flags };
}
function toggle(key, value) {
    form.flags = { ...form.flags, [key]: value };
    form.store_type = 'custom';
}

const turningOff = computed(() => props.features.items.filter((i) => i.on && !form.flags[i.key]));
const dirty = computed(() => form.store_type !== props.features.store_type || props.features.items.some((i) => i.on !== form.flags[i.key]));

const send = () =>
    guard(() => form.put(route('store.features'), { preserveScroll: true, preserveState: true }), {
        header: 'Lưu loại cửa hàng',
        message: 'Đổi loại cửa hàng, bật hoặc tắt tính năng ảnh hưởng tới mọi người dùng app.',
        acceptLabel: 'Lưu',
    });
function save() {
    const inUse = turningOff.value.flatMap((i) => i.in_use.map((u) => `${u.count} ${u.label}`));
    if (!inUse.length) {
        send();
        return;
    }
    confirm.require({
        header: `Tắt ${turningOff.value.map((i) => i.label).join(' và ')}?`,
        message: `Đang có ${inUse.join(' và ')}. Tắt thì mọi người không xem và không dùng được các phần này nữa. Dữ liệu vẫn giữ, bật lại là thấy.`,
        icon: 'pi pi-exclamation-triangle',
        rejectLabel: 'Để sau',
        acceptLabel: 'Vẫn tắt',
        rejectProps: { severity: 'secondary', outlined: true },
        acceptProps: { severity: 'danger' },
        accept: send,
    });
}
</script>

<template>
    <form class="st-form" novalidate @submit.prevent="save">
        <h3 id="ty-title" class="set-title">
            Loại cửa hàng
            <HelpTip>Chọn mẫu gần nhất với cửa hàng, các công tắc bên dưới tự chỉnh theo. Tắt tính năng chỉ ẩn đi, không xóa dữ liệu: hóa đơn cũ vẫn xem và in được, bật lại là thấy như cũ.</HelpTip>
        </h3>
        <div class="ty-cards" role="radiogroup" aria-labelledby="ty-title">
            <label v-for="t in features.types" :key="t.key" class="ty-card" :class="{ 'is-on': form.store_type === t.key }">
                <input type="radio" name="store_type" class="ty-radio" :value="t.key" :checked="form.store_type === t.key" @change="pickType(t)" />
                <i :class="t.icon" class="ty-ico" aria-hidden="true" />
                <span class="ty-text">
                    <strong>{{ t.label }}</strong>
                    <small>{{ t.hint }}</small>
                </span>
                <i v-if="form.store_type === t.key" class="pi pi-check-circle ty-check" aria-hidden="true" />
            </label>
        </div>
        <small v-if="form.errors.store_type" class="field-error">{{ form.errors.store_type }}</small>

        <h3 class="set-title ty-sub">Tính năng</h3>
        <ul class="ty-list">
            <li v-for="i in features.items" :key="i.key">
                <span class="ty-name">
                    <label :for="`ty-${i.key}`">{{ i.label }}</label>
                    <HelpTip v-if="i.help" :label="`${i.label} gồm những gì`">{{ i.help }}</HelpTip>
                </span>
                <label class="ty-switch" :for="`ty-${i.key}`">
                    <small aria-hidden="true">{{ form.flags[i.key] ? 'Bật' : 'Tắt' }}</small>
                    <ToggleSwitch :modelValue="form.flags[i.key]" :inputId="`ty-${i.key}`" @update:modelValue="(v) => toggle(i.key, v)" />
                </label>
            </li>
        </ul>

        <div class="dialog-actions">
            <span v-if="form.recentlySuccessful" class="pf-saved" role="status">Đã lưu.</span>
            <Button type="submit" label="Lưu loại cửa hàng" icon="pi pi-check" :loading="form.processing" :disabled="!dirty" />
        </div>
    </form>
</template>

<style>
.ty-cards { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 0.75rem; }
.ty-card { position: relative; display: flex; flex-direction: column; gap: 0.5rem; min-height: 44px; padding: 0.9rem 1rem; border: 2px solid transparent; border-radius: 0.9rem; background: var(--app-fill, rgba(255, 255, 255, 0.7)); cursor: pointer; transition: border-color 0.15s ease, background 0.15s ease; }
.ty-card:hover { background: var(--app-hover, rgba(255, 255, 255, 0.95)); }
.ty-card.is-on { border-color: var(--app-primary); background: var(--app-primary-soft); }
.ty-card:focus-within { outline: 2px solid var(--app-primary); outline-offset: 2px; }
.ty-radio { position: absolute; width: 1px; height: 1px; opacity: 0; }
.ty-ico { font-size: 1.35rem; color: var(--app-primary); }
.ty-text { display: grid; gap: 0.15rem; min-width: 0; }
.ty-text small { font-size: 0.85rem; line-height: 1.4; color: var(--app-muted); }
.ty-check { position: absolute; top: 0.8rem; right: 0.8rem; color: var(--app-primary); }
.ty-sub { margin-top: 1.5rem; }
.ty-list { margin: 0; padding: 0 1rem; border-radius: 0.9rem; background: var(--app-fill, rgba(255, 255, 255, 0.7)); list-style: none; }
.ty-list li { display: flex; align-items: center; justify-content: space-between; gap: 1rem; min-height: 3.25rem; }
.ty-list li + li { border-top: 1px solid var(--app-line); }
.ty-name { display: flex; align-items: center; gap: 0.25rem; min-width: 0; font-weight: 500; }
.ty-switch { display: flex; align-items: center; justify-content: flex-end; gap: 0.6rem; min-width: 5.5rem; min-height: 44px; cursor: pointer; }
.ty-switch small { color: var(--app-muted); }

/* Điện thoại: thẻ xếp dọc, biểu tượng nằm bên trái cho gọn */
@media (max-width: 767px) {
    .ty-cards { grid-template-columns: 1fr; gap: 0.6rem; }
    .ty-card { flex-direction: row; align-items: center; gap: 0.8rem; padding: 0.75rem 2.6rem 0.75rem 0.9rem; }
    .ty-check { top: 50%; transform: translateY(-50%); }
}
</style>
