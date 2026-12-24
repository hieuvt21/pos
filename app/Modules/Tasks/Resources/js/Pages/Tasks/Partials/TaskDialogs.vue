<script setup>
import { computed, onBeforeUnmount, reactive, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { useConfirm } from 'primevue/useconfirm';
import Button from 'primevue/button';
import Textarea from 'primevue/textarea';
import AppDialog from '@/Components/AppDialog.vue';
import TaskAssignDialog from '@/Components/TaskAssignDialog.vue';
import UserAvatar from '@/Components/UserAvatar.vue';
import { shrinkImage } from '@/utils/shrinkImage';

/**
 * Mọi thao tác trên một việc, dùng ở danh sách và trang chi tiết: gọi qua ref, vd `dlg.accept(task)`, `dlg.complete(task)`.
 * Thao tác xong server quay lại trang đang mở kèm dữ liệu mới. `busy` = id việc đang gửi (khóa nút, tránh bấm đúp).
 */
const MAX_PHOTOS = 5; // TaskService::MAX_PHOTOS
const confirm = useConfirm();
const busy = ref(null);

const send = (name, task, data = {}, options = {}) => {
    if (busy.value) return;
    busy.value = task.id;
    router.post(route(`tasks.${name}`, task.id), data, { preserveScroll: true, preserveState: true, ...options, onFinish: () => (busy.value = null) });
};

const accept = (task) => send('accept', task);
const reopen = (task) =>
    confirm.require({
        header: 'Mở lại việc?',
        message: `Việc ${task.code} sẽ trở lại danh sách cần làm và những người được giao sẽ nhận thông báo.`,
        icon: 'pi pi-replay',
        rejectProps: { label: 'Đóng', severity: 'secondary', outlined: true },
        acceptProps: { label: 'Mở lại' },
        accept: () => send('reopen', task),
    });

/* ---------- Từ chối / trả lại / hủy: cùng một hộp nhập lý do ---------- */
const reason = reactive({ open: false, kind: 'decline', task: null, text: '', error: '' });
const TEXT = {
    decline: { header: 'Từ chối việc', label: 'Lý do từ chối', button: 'Từ chối', note: 'Người giao sẽ nhận được lý do này.' },
    give_back: { header: 'Trả lại việc', label: 'Lý do trả lại', button: 'Trả lại việc', note: 'Bạn sẽ không còn trong việc này. Người giao sẽ nhận được lý do.' },
    cancel: { header: 'Hủy việc', label: 'Lý do hủy', button: 'Hủy việc', note: 'Những người được giao sẽ nhận thông báo kèm lý do.' },
};
const openReason = (kind, task) => Object.assign(reason, { open: true, kind, task, text: '', error: '' });
const decline = (task) => openReason('decline', task);
const giveBack = (task) => openReason('give_back', task);
const cancel = (task) => openReason('cancel', task);
function submitReason() {
    if (!reason.text.trim()) return (reason.error = 'Vui lòng nhập lý do.');
    send(reason.kind === 'cancel' ? 'cancel' : 'decline', reason.task, { reason: reason.text }, {
        onSuccess: () => (reason.open = false),
        onError: (e) => (reason.error = Object.values(e)[0]),
    });
}

/* ---------- Hoàn thành ---------- */
const done = reactive({ open: false, task: null, worked: [], note: '', keep: [], photos: [], reading: false, errors: {} });
function complete(task) {
    clearPhotos();
    Object.assign(done, {
        open: true,
        task,
        worked: task.staff.filter((s) => s.user_id && s.status === 'accepted').map((s) => s.user_id),
        note: task.result_note ?? '',
        keep: task.photos.map((p) => p.id),
        errors: {},
    });
}
const people = computed(() => (done.task?.staff ?? []).filter((s) => s.user_id));
function toggleWorked(id) {
    const i = done.worked.indexOf(id);
    if (i >= 0) done.worked.splice(i, 1);
    else done.worked.push(id);
    delete done.errors.worked;
}
const photoCount = computed(() => done.keep.length + done.photos.length);
const fileInput = ref(null);
async function addPhotos(e) {
    const files = [...e.target.files];
    e.target.value = '';
    delete done.errors.photos;
    const room = MAX_PHOTOS - photoCount.value;
    if (files.length > room) done.errors.photos = `Tối đa ${MAX_PHOTOS} ảnh cho một việc.`;
    done.reading = true;
    for (const file of files.slice(0, Math.max(0, room))) {
        try {
            const small = await shrinkImage(file);
            done.photos.push({ file: small, url: URL.createObjectURL(small) });
        } catch (err) {
            done.errors.photos = err.message;
        }
    }
    done.reading = false;
}
function dropPhoto(i) {
    URL.revokeObjectURL(done.photos[i].url);
    done.photos.splice(i, 1);
    delete done.errors.photos;
}
function clearPhotos() {
    done.photos.forEach((p) => URL.revokeObjectURL(p.url));
    done.photos = [];
}
onBeforeUnmount(clearPhotos);
const photoError = computed(() => Object.entries(done.errors).find(([k]) => k.startsWith('photos'))?.[1]);
function submitDone() {
    if (!done.worked.length) return (done.errors.worked = 'Chọn ít nhất một người đã làm.');
    send('complete', done.task, {
        worked: done.worked,
        note: done.note,
        photos: done.photos.map((p) => p.file),
        keep_all: 0,
        keep_photos: done.keep,
    }, {
        forceFormData: true,
        onSuccess: () => ((done.open = false), clearPhotos()),
        onError: (e) => (done.errors = { ...e }),
    });
}

/* ---------- Giao việc mới / sửa ---------- */
const form = reactive({ open: false, task: null });
const create = () => Object.assign(form, { open: true, task: null });
const edit = (task) => Object.assign(form, { open: true, task });
const reload = () => router.reload({ preserveScroll: true });

defineExpose({ busy, accept, reopen, decline, giveBack, cancel, complete, create, edit });
</script>

<template>
    <TaskAssignDialog v-model:visible="form.open" :task="form.task" @saved="reload" />

    <AppDialog v-model:visible="reason.open" :header="TEXT[reason.kind].header" :style="{ width: '28rem' }" :breakpoints="{ '640px': '96vw' }">
        <form novalidate @submit.prevent="submitReason">
            <p class="app-desc">{{ TEXT[reason.kind].note }}</p>
            <div class="field">
                <label for="tk-reason">{{ TEXT[reason.kind].label }} <span class="app-req" aria-hidden="true">*</span></label>
                <Textarea id="tk-reason" v-model="reason.text" rows="2" autoResize maxlength="500" fluid aria-required="true" :invalid="!!reason.error" @update:modelValue="reason.error = ''" />
                <small v-if="reason.error" class="field-error" role="alert">{{ reason.error }}</small>
            </div>
            <div class="dialog-actions">
                <Button type="button" label="Đóng" severity="secondary" outlined @click="reason.open = false" />
                <Button type="submit" :label="TEXT[reason.kind].button" severity="danger" :loading="!!busy" :disabled="!reason.text.trim()" />
            </div>
        </form>
    </AppDialog>

    <AppDialog v-model:visible="done.open" :focusFirst="false" header="Hoàn thành việc" :style="{ width: '32rem' }" :breakpoints="{ '640px': '96vw' }">
        <form v-if="done.task" novalidate @submit.prevent="submitDone">
            <fieldset class="field tk-fieldset">
                <legend>Ai đã làm việc này? <span class="app-req" aria-hidden="true">*</span></legend>
                <button v-for="s in people" :key="s.user_id" type="button" class="ta-person" :class="{ 'is-on': done.worked.includes(s.user_id) }" :aria-pressed="done.worked.includes(s.user_id)" @click="toggleWorked(s.user_id)">
                    <UserAvatar :name="s.name" :url="s.avatar_url" />
                    <span class="ta-person-text"><strong>{{ s.name }}</strong><small>{{ s.label }}</small></span>
                    <i :class="done.worked.includes(s.user_id) ? 'pi pi-check-circle' : 'pi pi-circle'" aria-hidden="true" />
                </button>
                <small v-if="done.errors.worked" class="field-error" role="alert">{{ done.errors.worked }}</small>
            </fieldset>

            <div class="field">
                <label for="tk-result">Ghi chú kết quả</label>
                <Textarea id="tk-result" v-model="done.note" rows="2" autoResize maxlength="1000" placeholder="Ví dụ: đã lắp xong, khách đã thử nước" fluid :invalid="!!done.errors.note" />
                <small v-if="done.errors.note" class="field-error" role="alert">{{ done.errors.note }}</small>
            </div>

            <div class="field">
                <span class="tk-label">Ảnh <small>{{ photoCount }}/{{ MAX_PHOTOS }}</small></span>
                <div class="tk-photos">
                    <div v-for="p in done.task.photos.filter((x) => done.keep.includes(x.id))" :key="p.id" class="tk-photo">
                        <img :src="p.url" alt="Ảnh lần trước" />
                        <button type="button" aria-label="Bỏ ảnh này" @click="done.keep = done.keep.filter((id) => id !== p.id)"><i class="pi pi-times" aria-hidden="true" /></button>
                    </div>
                    <div v-for="(p, i) in done.photos" :key="p.url" class="tk-photo">
                        <img :src="p.url" alt="Ảnh vừa chọn" />
                        <button type="button" aria-label="Bỏ ảnh này" @click="dropPhoto(i)"><i class="pi pi-times" aria-hidden="true" /></button>
                    </div>
                    <button v-if="photoCount < MAX_PHOTOS" type="button" class="tk-photo-add" :disabled="done.reading" @click="fileInput.click()">
                        <i :class="done.reading ? 'pi pi-spin pi-spinner' : 'pi pi-camera'" aria-hidden="true" />
                        <span>{{ done.reading ? 'Đang xử lý' : 'Thêm ảnh' }}</span>
                    </button>
                </div>
                <input ref="fileInput" type="file" accept="image/*" multiple hidden @change="addPhotos" />
                <small v-if="photoError" class="field-error" role="alert">{{ photoError }}</small>
            </div>

            <div class="dialog-actions">
                <Button type="button" label="Đóng" severity="secondary" outlined @click="done.open = false" />
                <Button type="submit" label="Hoàn thành" icon="pi pi-check" :loading="!!busy" :disabled="!done.worked.length || done.reading" />
            </div>
        </form>
    </AppDialog>
</template>
