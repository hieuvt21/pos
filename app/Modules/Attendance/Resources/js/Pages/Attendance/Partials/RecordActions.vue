<script setup>
import { computed, reactive, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { useToast } from 'primevue/usetoast';
import Button from 'primevue/button';
import Menu from 'primevue/menu';
import Select from 'primevue/select';
import Textarea from 'primevue/textarea';
import AppDialog from '@/Components/AppDialog.vue';
import TimeSelect from '@/Components/TimeSelect.vue';
import { formatYmd } from '@/utils/date';

/**
 * Thao tác của quản lý trên một lượt chấm công: xác nhận, đổi nơi làm việc, sửa giờ, từ chối / bỏ từ chối.
 * Đổi nơi làm việc, sửa giờ, từ chối đều bắt buộc lý do (lưu vào lịch sử của lượt).
 */
const props = defineProps({
    record: { type: Object, required: true },
    shifts: { type: Array, default: () => [] },
    quick: { type: Boolean, default: false }, // hiện sẵn nút "Xác nhận" cho lượt cần xem
});
const emit = defineEmits(['done']);
const toast = useToast();

const r = computed(() => props.record);
const menu = ref();
const dialog = reactive({ open: false, type: '', action: '', title: '', note: '', check_in: '', check_out: '', shift_id: null, errors: {}, busy: false });

const items = computed(() => {
    if (r.value.status === 'rejected') return [{ label: 'Bỏ từ chối', icon: 'pi pi-undo', command: () => send('restore') }];
    const list = [];
    if (r.value.place !== 'office') list.push({ label: 'Chuyển thành tại cửa hàng', icon: 'pi pi-building', command: () => ask('office', 'Chuyển thành tại cửa hàng') });
    if (r.value.place !== 'away') list.push({ label: 'Chuyển thành công tác', icon: 'pi pi-car', command: () => ask('away', 'Chuyển thành công tác') });
    list.push({ label: 'Sửa giờ', icon: 'pi pi-clock', command: openEdit });
    if (r.value.needs_review) list.push({ label: 'Đánh dấu đã xem', icon: 'pi pi-check', command: () => send('confirm') });
    list.push({ separator: true }, { label: 'Từ chối lượt này', icon: 'pi pi-times', class: 'cc-danger', command: () => ask('reject', 'Từ chối lượt chấm công') });
    return list;
});

const confirmLabel = computed(() => (r.value.place === 'away' ? 'Đúng, công tác' : r.value.state === 'missing_out' ? 'Sửa giờ ra' : 'Đã xem'));

function quickAction() {
    if (r.value.state === 'missing_out' && r.value.place === 'office') openEdit();
    else send('confirm');
}

function reset(extra) {
    Object.assign(dialog, { open: true, note: '', errors: {}, busy: false, check_in: '', check_out: '', shift_id: null }, extra);
}
function ask(action, title) {
    reset({ type: 'reason', action, title });
}
function openEdit() {
    reset({
        type: 'edit',
        action: 'edit',
        title: `Sửa giờ: ${r.value.user_name}, ${formatYmd(r.value.date)}`,
        check_in: r.value.in.at,
        check_out: r.value.out?.at ?? '',
        shift_id: r.value.shift_id,
    });
}

const opts = (onError) => ({
    preserveScroll: true,
    preserveState: true,
    onSuccess: () => {
        dialog.open = false;
        emit('done');
    },
    onError,
    onFinish: () => (dialog.busy = false),
});

// Lỗi không thuộc ô nào trong hộp (vd tháng đã chốt công): báo bằng toast
const FIELDS = ['check_in', 'check_out', 'note', 'reason'];
function onError(e) {
    dialog.errors = e;
    const other = Object.entries(e).find(([k]) => !FIELDS.includes(k));
    if (other) toast.add({ severity: 'error', summary: other[1], life: 6000 });
}

function send(action, note = null) {
    router.post(route('attendance.records.review', r.value.id), { action, note }, opts(onError));
}

function submit() {
    dialog.busy = true;
    if (dialog.type === 'reason') {
        router.post(route('attendance.records.review', r.value.id), { action: dialog.action, note: dialog.note }, opts(onError));
        return;
    }
    router.put(
        route('attendance.records.update', r.value.id),
        { check_in: dialog.check_in, check_out: dialog.check_out || null, shift_id: dialog.shift_id, reason: dialog.note },
        opts(onError),
    );
}
</script>

<template>
    <div class="cc-acts">
        <Button
            v-if="quick && record.needs_review && record.status !== 'rejected'"
            :label="confirmLabel"
            size="small"
            outlined
            @click="quickAction"
        />
        <Button icon="pi pi-ellipsis-h" size="small" text rounded severity="secondary" aria-haspopup="true" :aria-label="`Thao tác với lượt của ${record.user_name}`" @click="(e) => menu.toggle(e)" />
        <Menu ref="menu" :model="items" popup />

        <AppDialog v-model:visible="dialog.open" :focusFirst="dialog.type !== 'edit'" :header="dialog.title" :style="{ width: '28rem' }">
            <form class="cc-form" @submit.prevent="submit">
                <template v-if="dialog.type === 'edit'">
                    <div v-if="record.mode === 'shift' && shifts.length" class="field">
                        <label for="ra-shift">Ca</label>
                        <Select id="ra-shift" v-model="dialog.shift_id" :options="shifts" optionLabel="name" optionValue="id" fluid />
                    </div>
                    <div class="cc-form-row">
                        <div class="field">
                            <label for="ra-in">Giờ vào<span class="app-req" aria-hidden="true">*</span></label>
                            <TimeSelect v-model="dialog.check_in" inputId="ra-in" :start="5" :end="23" :step="5" placeholder="Chọn giờ" :invalid="!!dialog.errors.check_in" />
                            <small v-if="dialog.errors.check_in" class="field-error">{{ dialog.errors.check_in }}</small>
                        </div>
                        <div v-if="record.mode !== 'daily'" class="field">
                            <label for="ra-out">Giờ ra</label>
                            <TimeSelect v-model="dialog.check_out" inputId="ra-out" :start="5" :end="23" :step="5" placeholder="Chọn giờ" :invalid="!!dialog.errors.check_out" />
                            <small v-if="dialog.errors.check_out" class="field-error">{{ dialog.errors.check_out }}</small>
                        </div>
                    </div>
                </template>
                <div class="field">
                    <label for="ra-note">Lý do<span class="app-req" aria-hidden="true">*</span></label>
                    <Textarea
                        id="ra-note"
                        v-model="dialog.note"
                        rows="2"
                        maxlength="250"
                        autoResize
                        fluid
                        :invalid="!!(dialog.errors.note || dialog.errors.reason)"
                        :placeholder="dialog.action === 'reject' ? 'Ví dụ: Bấm nhầm khi chưa tới cửa hàng' : 'Ví dụ: GPS lệch, đã có mặt'"
                    />
                    <small v-if="dialog.errors.note || dialog.errors.reason" class="field-error">{{ dialog.errors.note || dialog.errors.reason }}</small>
                </div>
            </form>
            <template #footer>
                <div class="dialog-actions">
                    <Button label="Hủy" severity="secondary" text @click="dialog.open = false" />
                    <Button
                        :label="dialog.action === 'reject' ? 'Từ chối' : 'Lưu'"
                        :severity="dialog.action === 'reject' ? 'danger' : undefined"
                        :loading="dialog.busy"
                        @click="submit"
                    />
                </div>
            </template>
        </AppDialog>
    </div>
</template>
