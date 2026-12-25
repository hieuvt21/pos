<script setup>
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import Button from 'primevue/button';
import DateInput from '@/Components/DateInput.vue';
import HelpTip from '@/Components/HelpTip.vue';
import { usePasswordGate } from '@/composables/usePasswordGate';
import { formatYmd } from '@/utils/date';
import { fileSize } from '@/utils/fileSize';

/*
 * Hệ thống → Dữ liệu > một kho ảnh riêng tư (vd Ảnh công việc, server: Core\Support\UploadStores, quyết định #150):
 * đang chiếm bao nhiêu, chọn mốc thì thấy ngay sẽ giải phóng bao nhiêu, rồi tự bấm xóa. App không tự xóa.
 */
const props = defineProps({
    store: { type: Object, required: true }, // { key, label, scope, keeps, help, count, bytes, orphans, days: [{ date, count, bytes }], cutoffs: [{ months, date }], today }
});

const { confirmImportant } = usePasswordGate();
const number = new Intl.NumberFormat('vi-VN');
const name = computed(() => props.store.label.charAt(0).toLowerCase() + props.store.label.slice(1));

const CUSTOM = 'custom';
const pick = ref(Math.max(...props.store.cutoffs.map((c) => c.months))); // mốc xa nhất: ít rủi ro nhất
const custom = ref(null);
const before = computed(() => (pick.value === CUSTOM ? custom.value : props.store.cutoffs.find((c) => c.months === pick.value)?.date));

/** Sẽ xóa: ảnh có ngày trước mốc + file thừa (không thuộc mục nào). */
const found = computed(() => {
    if (!before.value) return null;
    const sum = { count: props.store.orphans.count, bytes: props.store.orphans.bytes };
    for (const d of props.store.days) {
        if (d.date >= before.value) break; // server xếp ngày cũ trước
        sum.count += d.count;
        sum.bytes += d.bytes;
    }
    return sum;
});

/** "45 ảnh của việc xong hoặc hủy trước ngày 25/09/2026, và 2 ảnh thừa không còn dùng" */
const foundText = computed(() => {
    const extra = props.store.orphans.count;
    const aged = found.value.count - extra;
    return [
        aged && `${number.format(aged)} ảnh ${props.store.scope} trước ngày ${formatYmd(before.value)}`,
        extra && `${number.format(extra)} ảnh thừa không còn dùng`,
    ].filter(Boolean).join(', và ');
});

const busy = ref(false);
function clean() {
    const date = before.value;
    confirmImportant({
        header: `Xóa ${name.value} cũ?`,
        message: `Xóa ${foundText.value} (${fileSize(found.value.bytes)}). Ảnh đã xóa không lấy lại được: muốn giữ thì tạo bản sao lưu có tích "Kèm ${name.value}" rồi tải về trước. ${props.store.keeps}`,
        acceptLabel: 'Xóa ảnh cũ',
        danger: true,
        accept: () =>
            router.delete(route('app-data.uploads.clean', props.store.key), {
                data: { before: date },
                preserveScroll: true,
                preserveState: true,
                onStart: () => (busy.value = true),
                onFinish: () => (busy.value = false),
            }),
    });
}
</script>

<template>
    <section class="app-panel dt-panel" :aria-labelledby="`up-${store.key}`">
        <div class="app-toolbar">
            <h2 :id="`up-${store.key}`" class="dt-title">
                {{ store.label }}
                <HelpTip v-if="store.help">{{ store.help }}</HelpTip>
            </h2>
            <p class="up-total">
                <template v-if="store.count">Đang dùng <strong>{{ fileSize(store.bytes) }}</strong> · {{ number.format(store.count) }} ảnh</template>
                <template v-else>Chưa có ảnh nào</template>
            </p>
        </div>

        <div v-if="store.count" class="ap-body up-body">
            <div class="up-pick">
                <span :id="`up-${store.key}-age`" class="up-label">Xóa ảnh cũ hơn</span>
                <div class="app-chips" role="group" :aria-labelledby="`up-${store.key}-age`">
                    <button v-for="c in store.cutoffs" :key="c.months" type="button" class="app-chip" :class="{ 'is-on': pick === c.months }" :aria-pressed="pick === c.months" @click="pick = c.months">{{ c.months }} tháng</button>
                    <button type="button" class="app-chip" :class="{ 'is-on': pick === CUSTOM }" :aria-pressed="pick === CUSTOM" @click="pick = CUSTOM">Tự chọn ngày</button>
                </div>
            </div>
            <div v-if="pick === CUSTOM" class="field up-date">
                <label :for="`up-${store.key}-date`">Trước ngày</label>
                <DateInput v-model="custom" :inputId="`up-${store.key}-date`" :max="store.today" />
            </div>

            <div class="up-foot">
                <p class="up-found" role="status">
                    <template v-if="!found">Chọn ngày để xem sẽ giải phóng bao nhiêu.</template>
                    <template v-else-if="found.count">
                        <strong>Giải phóng {{ fileSize(found.bytes) }}</strong> · {{ foundText }}
                    </template>
                    <template v-else>Không có ảnh {{ store.scope }} trước ngày {{ formatYmd(before) }}.</template>
                </p>
                <Button label="Xóa ảnh cũ" icon="pi pi-trash" severity="danger" outlined :loading="busy" :disabled="!found?.count" @click="clean" />
            </div>
        </div>
    </section>
</template>

<style>
.up-total { margin: 0; color: var(--app-muted); font-size: 0.9rem; }
.up-total strong { color: var(--app-text); }
.up-body { display: grid; gap: var(--app-gap-md); }
.up-pick { display: grid; gap: var(--app-gap-sm); min-width: 0; }
.up-label { font-size: 0.9rem; font-weight: 600; }
.up-pick .app-chips { flex-wrap: wrap; overflow: visible; }
.up-pick .app-chip { min-height: 2.75rem; }
.up-date { max-width: 16rem; margin-bottom: 0; }
.up-foot { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--app-gap-sm); }
.up-found { flex: 1 1 18rem; min-width: 0; margin: 0; font-size: 0.92rem; line-height: 1.5; }
.up-foot .p-button { min-height: 2.75rem; }
@media (max-width: 639px) {
    .up-date { max-width: none; }
    .up-foot .p-button { width: 100%; }
}
</style>
