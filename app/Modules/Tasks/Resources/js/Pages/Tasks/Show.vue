<script setup>
import { computed, ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import Button from 'primevue/button';
import Tag from 'primevue/tag';
import AppDialog from '@/Components/AppDialog.vue';
import UserAvatar from '@/Components/UserAvatar.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { formatPhone } from '@/utils/phone';
import { itemText, TASK_SEVERITY, taskWhen } from '@/utils/tasks';
import TaskButtons from './Partials/TaskButtons.vue';
import TaskDialogs from './Partials/TaskDialogs.vue';
import './tasks.css';

/** Chi tiết một việc: thông tin để đi làm ở trên, kết quả và lịch sử thao tác ở dưới. */
const props = defineProps({
    task: { type: Object, required: true }, // TaskQuery::detail
    today: { type: String, required: true },
});

const dlg = ref(null);
const photo = ref(null); // ảnh đang xem lớn
const done = computed(() => props.task.status === 'done');
const stamp = (iso) => (iso ? new Date(iso).toLocaleString('vi-VN', { hour: '2-digit', minute: '2-digit', day: '2-digit', month: '2-digit', year: 'numeric' }) : '');
const day = (iso) => new Date(iso).toLocaleDateString('vi-VN', { day: '2-digit', month: '2-digit', year: 'numeric' });
const staffLabel = (s) => (done.value ? (s.worked ? 'Đã làm' : s.status === 'declined' ? s.label : 'Không tham gia') : s.label);
const staffTone = (s) => (done.value ? (s.worked ? 'success' : 'secondary') : { pending: 'warn', accepted: 'info', declined: 'danger' }[s.status]);

function back() {
    const saved = sessionStorage.getItem('pos.tasks.list');
    router.visit(saved && /^\/task(s|-journal)/.test(saved) ? saved : route('tasks.index'));
}
</script>

<template>
    <Head :title="`Việc ${task.code}`" />

    <AppLayout :title="`Việc ${task.code}`">
        <div class="app-panel tk-doc">
            <header class="tk-doc-head">
                <Button icon="pi pi-arrow-left" label="Về danh sách" severity="secondary" text @click="back" />
                <div class="tk-doc-tags">
                    <Tag v-if="task.late" value="Trễ hẹn" severity="danger" />
                    <Tag :value="task.status_label" :severity="TASK_SEVERITY[task.status]" />
                </div>
            </header>

            <div class="tk-doc-title">
                <h2>{{ task.title }}</h2>
                <p class="tk-when"><i class="pi pi-calendar" aria-hidden="true" /> {{ taskWhen(task, today) }}<template v-if="!task.time"> (chưa hẹn giờ)</template></p>
            </div>

            <p v-if="task.status === 'declined'" class="tk-alert" role="status">Không còn ai nhận việc này.<template v-if="task.can.edit"> Bấm «Chọn người khác» để giao lại.</template></p>
            <p v-if="task.status === 'cancelled'" class="tk-alert" role="status">Đã hủy lúc {{ stamp(task.cancelled_at) }}<template v-if="task.cancelled_by_name"> bởi {{ task.cancelled_by_name }}</template>. Lý do: {{ task.cancel_reason }}</p>

            <dl class="tk-facts">
                <div v-if="task.customer_name"><dt>Khách</dt><dd>{{ task.customer_name }}</dd></div>
                <div v-if="task.customer_phone"><dt>Điện thoại</dt><dd>{{ formatPhone(task.customer_phone) }}</dd></div>
                <div v-if="task.address" class="is-wide"><dt>Địa chỉ</dt><dd>{{ task.address }}</dd></div>
                <div v-if="task.items.length" class="is-wide">
                    <dt>Hàng cần làm</dt>
                    <dd><ul class="tk-items"><li v-for="i in task.items" :key="i.line_id">{{ itemText(i) }}</li></ul></dd>
                </div>
                <div v-if="task.note" class="is-wide"><dt>Ghi chú</dt><dd class="tk-pre">{{ task.note }}</dd></div>
                <div v-if="task.sale_code"><dt>Hóa đơn</dt><dd><Link v-if="task.sale_id" :href="route('sales.show', task.sale_id)" class="tk-a">{{ task.sale_code }}</Link><template v-else>{{ task.sale_code }}</template></dd></div>
                <div><dt>Người giao</dt><dd>{{ task.created_by_name || '—' }}</dd></div>
            </dl>

            <TaskButtons :task="task" :dialogs="dlg" full />

            <section aria-label="Người làm">
                <div class="app-sec-head"><h3>Người làm</h3></div>
                <ul class="tk-people">
                    <li v-for="(s, i) in task.staff" :key="i">
                        <UserAvatar :name="s.name" :url="s.avatar_url" />
                        <div class="tk-people-text"><strong>{{ s.name }}</strong><small v-if="s.reason">Lý do: {{ s.reason }}</small></div>
                        <Tag :value="staffLabel(s)" :severity="staffTone(s)" />
                    </li>
                </ul>
            </section>

            <section v-if="done || task.result_note || task.photos.length || task.photos_deleted_at || task.photos_missing" aria-label="Kết quả">
                <div class="app-sec-head"><h3>{{ done ? 'Kết quả' : 'Kết quả lần trước' }}</h3></div>
                <p v-if="done" class="app-desc">Hoàn thành lúc {{ stamp(task.completed_at) }}<template v-if="task.completed_by_name">, {{ task.completed_by_name }} bấm</template>.</p>
                <p v-if="task.result_note" class="tk-pre">{{ task.result_note }}</p>
                <div v-if="task.photos.length" class="tk-photos">
                    <button v-for="(p, i) in task.photos" :key="p.id" type="button" class="tk-photo" :aria-label="`Xem ảnh ${i + 1}`" @click="photo = p"><img :src="p.url" alt="" loading="lazy" /></button>
                </div>
                <p v-if="task.photos_deleted_at" class="tk-gone"><i class="pi pi-image" aria-hidden="true" /> Ảnh đã xóa ngày {{ day(task.photos_deleted_at) }}</p>
                <p v-if="task.photos_missing" class="tk-gone"><i class="pi pi-image" aria-hidden="true" /> {{ task.photos_missing }} ảnh không còn trên máy chủ</p>
            </section>

            <section aria-label="Lịch sử">
                <div class="app-sec-head"><h3>Lịch sử</h3></div>
                <ol class="tk-log">
                    <li v-for="e in task.events" :key="e.id" :class="`is-${e.type}`">
                        <div class="tk-log-top"><strong>{{ e.label }}</strong> <span>{{ e.by || 'Tài khoản đã xóa' }}</span> <time :datetime="e.at">{{ stamp(e.at) }}</time></div>
                        <p v-for="(c, i) in e.changes" :key="i">
                            {{ c.label }}:
                            <template v-if="c.from && c.to"><s>{{ c.from }}</s> → {{ c.to }}</template>
                            <template v-else-if="c.to">{{ c.to }}</template>
                            <template v-else><s>{{ c.from }}</s></template>
                        </p>
                        <p v-if="e.note">{{ ['declined', 'returned', 'cancelled'].includes(e.type) ? 'Lý do: ' : '' }}{{ e.note }}</p>
                    </li>
                </ol>
            </section>
        </div>

        <AppDialog :visible="!!photo" header="Ảnh" :focusFirst="false" dismissableMask :style="{ width: '60rem', maxWidth: '96vw' }" @update:visible="photo = null">
            <img v-if="photo" :src="photo.url" alt="Ảnh lúc làm xong" class="tk-big" />
        </AppDialog>
        <TaskDialogs ref="dlg" />
    </AppLayout>
</template>
