<script setup>
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import Button from 'primevue/button';
import Tag from 'primevue/tag';
import { useFeatures } from '@/composables/useFeatures';
import { useMoney } from '@/composables/useMoney';
import { daysLeftLabel } from '@/utils/validity';
import './portal.css';

const props = defineProps({ packages: { type: Array, default: () => [] } });
const { money } = useMoney();
const { on } = useFeatures();

const SEVERITY = { active: 'success', warranty: 'info', expired: 'warn', cancelled: 'danger' };
const usable = computed(() => props.packages.filter((p) => ['active', 'warranty'].includes(p.status)));
const done = computed(() => props.packages.filter((p) => !['active', 'warranty'].includes(p.status)));
const groups = computed(() => [
    { key: 'on', title: 'Đang dùng', rows: usable.value },
    { key: 'off', title: 'Đã xong', rows: done.value },
].filter((g) => g.rows.length));
const leftText = (i) => (i.unlimited ? `đã dùng ${i.used} buổi` : `còn ${i.remaining}/${i.total} buổi`);
const width = (i) => `${i.total ? Math.round((i.remaining / i.total) * 100) : 0}%`;
</script>

<template>
    <Head title="Gói của tôi" />

    <h1 class="pt-h1">Gói của tôi</h1>

    <section v-if="!packages.length" class="app-panel pt-card"><p class="pt-empty">Bạn chưa mua combo hoặc liệu trình nào.</p></section>

    <template v-for="g in groups" :key="g.key">
        <h2 v-if="groups.length > 1" class="set-title" style="margin: 0">{{ g.title }}</h2>
        <div class="pt-pkgs">
            <article v-for="p in g.rows" :key="p.id" class="app-panel pt-card pt-pkg" :class="{ 'is-done': g.key === 'off' }">
                <div class="pt-headrow">
                    <div style="min-width: 0">
                        <h3 class="app-lcard-name">{{ p.name }}</h3>
                        <p class="pt-sub">{{ p.type === 'combo' ? 'Combo' : 'Liệu trình' }} · {{ p.code }}</p>
                    </div>
                    <Tag :value="p.status_label" :severity="SEVERITY[p.status] ?? 'secondary'" />
                </div>

                <ul class="pt-pkg-items">
                    <li v-for="(i, idx) in p.items" :key="idx">
                        <div><span>{{ i.name }}</span><strong>{{ leftText(i) }}</strong></div>
                        <div v-if="!i.unlimited" class="pt-bar" aria-hidden="true"><i :style="{ width: width(i) }" /></div>
                    </li>
                </ul>

                <dl class="pt-info">
                    <div><dt>Ngày mua</dt><dd>{{ p.purchased_at }}</dd></div>
                    <div><dt>Giá gói</dt><dd>{{ money(p.price) }}</dd></div>
                    <div><dt>Hạn dùng</dt><dd>{{ p.expires_on ? p.expires_on : 'Không hạn' }}<template v-if="p.days_left !== null"> ({{ daysLeftLabel(p.days_left) }})</template></dd></div>
                    <div v-if="p.warranty_until || p.warranty_label"><dt>Bảo hành</dt><dd>{{ p.warranty_until ? `Đến ${p.warranty_until}` : `${p.warranty_label} sau khi dùng hết gói` }}</dd></div>
                </dl>

                <details v-if="p.uses.length" class="pt-more">
                    <summary>Các lần đã dùng ({{ p.uses.length }}) <i class="pi pi-chevron-down" aria-hidden="true" /></summary>
                    <ul class="pt-rows">
                        <li v-for="u in p.uses" :key="u.key">
                            <div>
                                <strong>{{ u.title }}</strong>
                                <p class="pt-sub">{{ u.date }}</p>
                            </div>
                            <span v-if="u.left" class="pt-sub">{{ u.left }}</span>
                        </li>
                    </ul>
                </details>

                <Button v-if="p.status === 'active' && on('appointments')" :as="Link" :href="route('portal.bookings', { new: 1 })" label="Yêu cầu đặt lịch" icon="pi pi-calendar-plus" severity="secondary" outlined />
            </article>
        </div>
    </template>
</template>
