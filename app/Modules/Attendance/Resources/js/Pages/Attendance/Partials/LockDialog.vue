<script setup>
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { useToast } from 'primevue/usetoast';
import Button from 'primevue/button';
import AppDialog from '@/Components/AppDialog.vue';
import { num } from '../attendance';

/**
 * Chốt công của nhân viên trên trang Chấm công (quyết định #95, #96): hai hộp dùng chung cho nút ở đầu lịch, dải vàng đầu trang
 * và lời nhắc sau khi chấm công.
 * - `remind()`: "Bạn chưa chốt công tháng M" với Chốt ngay / Để sau.
 * - `confirm()`: xác nhận chốt, ghi Công / Muộn / Vắng của tháng đó; còn yêu cầu chờ duyệt thì không chốt được.
 */
const props = defineProps({
    offer: { type: Object, default: null }, // { month, label, deadline, summary, pending, remind }
    mode: { type: String, default: 'daily' }, // theo giờ thì ghi Giờ làm thay cho Công
});
const toast = useToast();
const step = ref(null); // null | 'remind' | 'confirm'
const busy = ref(false);

const monthNo = computed(() => (props.offer ? Number(props.offer.month.slice(5)) : 0));
const stats = computed(() => {
    const x = props.offer?.summary ?? {};
    return [
        props.mode === 'hours' ? { label: 'Giờ làm', value: `${num(Math.round((x.minutes ?? 0) / 6) / 10)}h` } : { label: 'Công', value: num(x.workdays ?? 0) },
        { label: 'Muộn', value: x.late_count ?? 0 },
        { label: 'Vắng', value: x.absent ?? 0, bad: !!x.absent },
    ];
});

const close = () => (step.value = null);
function save() {
    if (busy.value || !props.offer || props.offer.pending) return;
    busy.value = true;
    router.post(route('attendance.lock'), { month: props.offer.month }, {
        preserveScroll: true,
        onSuccess: close,
        onError: (e) => toast.add({ severity: 'error', summary: e.month ?? Object.values(e)[0] ?? 'Không chốt được.', life: 6000 }),
        onFinish: () => (busy.value = false),
    });
}

defineExpose({ remind: () => props.offer && (step.value = 'remind'), confirm: () => props.offer && (step.value = 'confirm') });
</script>

<template>
    <AppDialog
        :visible="step === 'remind' && !!offer"
        :header="`Bạn chưa chốt công tháng ${monthNo}`"
        class="cc-cal-sheet cc-lock-dialog"
        :style="{ width: '26rem' }"
        @update:visible="(v) => !v && close()"
    >
        <template v-if="offer">
            <p v-if="offer.pending" class="cc-lock-warn">
                <i class="pi pi-exclamation-triangle" aria-hidden="true" />
                Bạn còn {{ offer.pending }} yêu cầu sửa chờ duyệt, quản lý duyệt xong mới chốt được.
            </p>
            <p class="cc-lock-text"><i class="pi pi-clock" aria-hidden="true" /> Chốt trước hết ngày {{ offer.deadline }}, sau đó app tự chốt.</p>
        </template>
        <template #footer>
            <div class="dialog-actions">
                <Button :label="offer?.pending ? 'Đã hiểu' : 'Để sau'" severity="secondary" text @click="close" />
                <Button v-if="!offer?.pending" label="Chốt ngay" icon="pi pi-lock" @click="step = 'confirm'" />
            </div>
        </template>
    </AppDialog>

    <AppDialog
        :visible="step === 'confirm' && !!offer"
        :header="offer ? `Chốt công ${offer.label.toLowerCase()}` : ''"
        class="cc-cal-sheet cc-lock-dialog"
        :style="{ width: '26rem' }"
        @update:visible="(v) => !v && close()"
    >
        <template v-if="offer">
            <dl class="cc-nums">
                <div v-for="x in stats" :key="x.label"><dt>{{ x.label }}</dt><dd :class="{ 'is-bad': x.bad }">{{ x.value }}</dd></div>
            </dl>
            <p v-if="offer.pending" class="cc-lock-warn" role="alert">
                <i class="pi pi-exclamation-triangle" aria-hidden="true" />
                Còn {{ offer.pending }} yêu cầu sửa đang chờ duyệt. Chờ quản lý duyệt hoặc hủy yêu cầu rồi mới chốt được.
            </p>
            <p class="cc-lock-text"><i class="pi pi-lock" aria-hidden="true" /> Sau khi chốt không xin sửa được nữa.</p>
        </template>
        <template #footer>
            <div class="dialog-actions">
                <Button label="Hủy" severity="secondary" text @click="close" />
                <Button label="Chốt" icon="pi pi-lock" :loading="busy" :disabled="!!offer?.pending" @click="save" />
            </div>
        </template>
    </AppDialog>
</template>
