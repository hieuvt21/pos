<script setup>
import { computed, reactive } from 'vue';
import { router } from '@inertiajs/vue3';
import { useToast } from 'primevue/usetoast';
import Button from 'primevue/button';
import Tag from 'primevue/tag';
import Textarea from 'primevue/textarea';
import AppDialog from '@/Components/AppDialog.vue';
import { formatYmd, parseYmd } from '@/utils/date';
import { REQUEST_SEVERITY, WEEKDAY_SHORT } from '../attendance';

/**
 * Một yêu cầu sửa giờ: giờ xin đổi, lý do, trạng thái. Quản lý duyệt / không duyệt (bắt buộc lý do);
 * người gửi hủy được khi còn chờ duyệt.
 */
const props = defineProps({
    request: { type: Object, required: true },
    showName: { type: Boolean, default: false },
    canManage: { type: Boolean, default: false },
    own: { type: Boolean, default: false },
});

const q = computed(() => props.request);
const pending = computed(() => q.value.status === 'pending');
const day = computed(() => `${WEEKDAY_SHORT[((parseYmd(q.value.date).getDay() + 6) % 7) + 1]} ${formatYmd(q.value.date).slice(0, 5)}`);
const times = (t) => `${t.shift_name ? `${t.shift_name}, ` : ''}${t.out ? `${t.in} → ${t.out}` : t.in}`;

const toast = useToast();
const state = reactive({ busy: false, open: false, note: '', error: '' });
const opts = {
    preserveScroll: true,
    preserveState: true,
    onError: (e) => toast.add({ severity: 'error', summary: Object.values(e)[0] ?? 'Không thực hiện được.', life: 6000 }),
    onFinish: () => (state.busy = false),
};

function approve() {
    state.busy = true;
    router.post(route('attendance.requests.approve', q.value.id), {}, opts);
}
function reject() {
    state.busy = true;
    router.post(route('attendance.requests.reject', q.value.id), { note: state.note }, {
        ...opts,
        onSuccess: () => (state.open = false),
        onError: (e) => (state.error = e.note ?? Object.values(e)[0] ?? ''),
    });
}
function cancel() {
    state.busy = true;
    router.delete(route('attendance.requests.cancel', q.value.id), opts);
}
function askReject() {
    Object.assign(state, { open: true, note: '', error: '' });
}
</script>

<template>
    <div class="cc-req" :class="`is-${q.status}`">
        <div class="cc-req-main">
            <p v-if="showName" class="cc-rec-who"><strong>{{ q.user_name }}</strong><span>{{ day }}</span></p>
            <p class="cc-req-what">
                {{ q.kind === 'add' ? 'Xin thêm công' : 'Xin sửa giờ' }}<template v-if="!showName"> ngày {{ day }}</template>:
                <strong>{{ times({ shift_name: q.shift_name, in: q.check_in, out: q.check_out }) }}</strong>
                <span v-if="q.old" class="cc-muted"> (đang ghi {{ times(q.old) }}{{ q.old.rejected ? ', bị từ chối' : '' }})</span>
            </p>
            <p class="cc-req-reason"><i class="pi pi-comment" aria-hidden="true" /> {{ q.reason }}</p>
            <p class="cc-req-meta">
                <Tag :severity="REQUEST_SEVERITY[q.status]" :value="q.status_label" />
                <span>Gửi {{ q.sent_at }}</span>
                <span v-if="q.reviewer_name">· {{ q.reviewer_name }} {{ q.reviewed_at }}</span>
            </p>
            <p v-if="q.review_note && q.status !== 'cancelled'" class="cc-rec-review">
                <i class="pi pi-comment" aria-hidden="true" /> {{ q.status === 'rejected' ? 'Lý do không duyệt' : 'Quản lý ghi' }}: {{ q.review_note }}
            </p>
        </div>
        <div v-if="pending && (canManage || own)" class="cc-req-actions">
            <template v-if="canManage">
                <Button label="Duyệt" icon="pi pi-check" size="small" :loading="state.busy && !state.open" @click="approve" />
                <Button label="Không duyệt" size="small" severity="danger" text :disabled="state.busy" @click="askReject" />
            </template>
            <Button v-else label="Hủy yêu cầu" size="small" severity="secondary" text :loading="state.busy" @click="cancel" />
        </div>

        <AppDialog v-if="canManage" v-model:visible="state.open" header="Không duyệt yêu cầu" :style="{ width: '26rem' }">
            <form class="cc-form" @submit.prevent="reject">
                <div class="field">
                    <label :for="`rq-note-${q.id}`">Lý do<span class="app-req" aria-hidden="true">*</span></label>
                    <Textarea
                        :id="`rq-note-${q.id}`"
                        v-model="state.note"
                        rows="2"
                        maxlength="250"
                        autoResize
                        fluid
                        placeholder="Ví dụ: Hôm đó camera ghi nhận vào lúc 9 giờ"
                        :invalid="!!state.error"
                    />
                    <small v-if="state.error" class="field-error">{{ state.error }}</small>
                </div>
            </form>
            <template #footer>
                <div class="dialog-actions">
                    <Button label="Hủy" severity="secondary" text @click="state.open = false" />
                    <Button label="Không duyệt" severity="danger" :loading="state.busy" @click="reject" />
                </div>
            </template>
        </AppDialog>
    </div>
</template>
