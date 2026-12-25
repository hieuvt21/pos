<script setup>
import { ref, watch } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import ToggleSwitch from 'primevue/toggleswitch';
import HelpTip from '@/Components/HelpTip.vue';
import PeriodBar from '@/Components/PeriodBar.vue';
import UserAvatar from '@/Components/UserAvatar.vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { periodQuery, rememberList } from './journal';
import './tasks.css';

/** Nhật ký công việc: danh sách nhân viên kèm số việc trong kỳ, bấm một người để xem từng ngày (TaskJournal::people). */
const props = defineProps({
    people: { type: Array, required: true }, // [{ key, id, name, avatar_url, done, doing, cancelled, sales }]
    period: { type: Object, required: true },
    today: { type: String, required: true },
    maxDays: { type: Number, default: 366 },
    canShare: { type: Boolean, default: false }, // quản lý: được bật / tắt "xem của nhau"
    shared: { type: Boolean, default: false },
});

const page = usePage();
watch(() => page.url, rememberList, { immediate: true });
const visit = (p) => router.get(route('task_journal.index'), periodQuery(p), { preserveState: true, preserveScroll: true, replace: true });

const share = ref(props.shared);
const saving = ref(false);
function saveShare(on) {
    share.value = on;
    router.put(route('task_journal.share'), { shared: on }, {
        preserveScroll: true,
        preserveState: true,
        onStart: () => (saving.value = true),
        onFinish: () => ((saving.value = false), (share.value = props.shared)), // lưu không được thì nút về như cũ
    });
}
const idle = (p) => !(p.done + p.doing + p.cancelled);
</script>

<template>
    <Head title="Nhật ký công việc" />

    <AppLayout title="Nhật ký công việc">
        <div class="tk-wrap">
            <section class="app-panel tk-bar">
                <div class="tk-bar-row">
                    <PeriodBar :period="period" :today="today" :maxDays="maxDays" idPrefix="tj" @change="visit" />
                    <div v-if="canShare" class="tj-share">
                        <label for="tj-share">Cho nhân viên xem nhật ký của nhau</label>
                        <HelpTip>Tắt: mỗi nhân viên chỉ xem được nhật ký của mình. Bật: xem được của mọi người nhưng chỉ xem, không mở được việc của người khác và không thấy địa chỉ khách. Quản lý luôn xem được tất cả.</HelpTip>
                        <ToggleSwitch :modelValue="share" inputId="tj-share" :disabled="saving" @update:modelValue="saveShare" />
                    </div>
                </div>
            </section>

            <div v-if="!people.length" class="app-panel tk-empty">
                <i class="pi pi-book" aria-hidden="true" />
                <p>Chưa có nhân viên nào nhận việc hoặc bán hàng.</p>
            </div>

            <ul v-else class="tj-people" aria-label="Số việc của từng nhân viên">
                <li v-for="p in people" :key="p.key">
                    <Link :href="route('task_journal.show', { person: p.key, ...periodQuery(period) })" class="app-panel tj-person" :class="{ 'is-idle': idle(p) }">
                        <span class="tj-who"><UserAvatar :name="p.name" :url="p.avatar_url" /> <strong>{{ p.name }}</strong> <i class="pi pi-angle-right" aria-hidden="true" /></span>
                        <span v-if="idle(p)" class="tj-nums">Chưa có việc trong kỳ</span>
                        <span v-else class="tj-nums">
                            <span class="is-done"><b>{{ p.done }}</b> xong</span>
                            <span class="is-doing"><b>{{ p.doing }}</b> đang làm</span>
                            <span><b>{{ p.cancelled }}</b> hủy</span>
                        </span>
                        <small v-if="p.sales">trong đó {{ p.sales }} hóa đơn tự bán</small>
                    </Link>
                </li>
            </ul>
        </div>
    </AppLayout>
</template>
