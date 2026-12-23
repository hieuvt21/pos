<script setup>
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import Button from 'primevue/button';
import ProgressBar from 'primevue/progressbar';
import TierBadge from '@/Components/TierBadge.vue';
import UserAvatar from '@/Components/UserAvatar.vue';
import { useFeatures } from '@/composables/useFeatures';
import { useMoney } from '@/composables/useMoney';
import { longDate, relativeDay } from '@/utils/date';
import { formatPhone } from '@/utils/phone';
import { daysLeftLabel } from '@/utils/validity';
import './portal.css';

const props = defineProps({
    profile: { type: Object, required: true },
    store: { type: Object, default: () => ({}) }, // { phone, address } của cửa hàng
    upcoming: { type: Array, default: () => [] },
    packages: { type: Array, default: () => [] },
    today: { type: String, required: true },
});

const { money } = useMoney();
const { on } = useFeatures();

const next = computed(() => props.profile.tier?.next ?? null);
const progress = computed(() => {
    if (!next.value) return 100;
    const from = props.profile.tier.min_spent;
    const span = next.value.min_spent - from;
    return span > 0 ? Math.min(100, Math.max(0, Math.round(((props.profile.total_spent - from) / span) * 100))) : 100;
});
const dayText = (d) => {
    const near = relativeDay(d, props.today);
    return ['Hôm nay', 'Ngày mai'].includes(near) ? `${near}, ${longDate(d)}` : longDate(d);
};
const leftText = (i) => (i.unlimited ? 'không giới hạn' : `còn ${i.remaining}/${i.total} buổi`);
const pkgNote = (p) => (p.status === 'warranty' ? `Bảo hành đến ${p.warranty_until}` : p.expires_on ? `Dùng đến ${p.expires_on}, ${daysLeftLabel(p.days_left)}` : 'Không hạn sử dụng');
</script>

<template>
    <Head title="Trang của tôi" />

    <section class="app-panel pt-card" aria-label="Tài khoản">
        <div class="pt-hello">
            <UserAvatar :name="profile.name" :url="profile.avatar_url" size="xlarge" />
            <div>
                <h1 class="pt-h1">Xin chào, {{ profile.name }}</h1>
                <TierBadge :tier="profile.tier" show-discount />
            </div>
        </div>
        <div class="pt-stats">
            <div class="pt-stat">
                <span>Tổng chi tiêu</span>
                <strong>{{ money(profile.total_spent) }}</strong>
                <template v-if="next">
                    <ProgressBar :value="progress" :showValue="false" :aria-label="`Tiến độ lên hạng ${next.name}`" />
                    <small>Còn {{ money(next.remaining) }} để lên hạng {{ next.name }}</small>
                </template>
            </div>
            <div class="pt-stat">
                <span>Công nợ</span>
                <strong :class="{ 'pt-late': profile.debt > 0 }">{{ money(profile.debt) }}</strong>
                <small>{{ profile.debt > 0 ? 'Bạn còn nợ cửa hàng' : 'Bạn không còn nợ' }}</small>
            </div>
        </div>
    </section>

    <div class="pt-two">
        <section v-if="on('appointments')" class="app-panel pt-card" aria-labelledby="pt-up">
            <div class="app-sec-head">
                <h2 id="pt-up">Lịch hẹn sắp tới</h2>
                <Button :as="Link" :href="route('portal.bookings', { new: 1 })" label="Yêu cầu đặt lịch" icon="pi pi-calendar-plus" size="small" />
            </div>
            <ul v-if="upcoming.length" class="pt-rows">
                <li v-for="a in upcoming" :key="a.id">
                    <div>
                        <strong>{{ dayText(a.date) }}<template v-if="a.time"> lúc {{ a.time }}</template></strong>
                        <p class="pt-sub">{{ a.services }}</p>
                    </div>
                </li>
            </ul>
            <p v-else class="pt-empty">Bạn chưa có lịch hẹn nào.</p>
        </section>

        <section v-if="on('packages')" class="app-panel pt-card" aria-labelledby="pt-pk">
            <div class="app-sec-head">
                <h2 id="pt-pk">Gói đang dùng</h2>
                <Link :href="route('portal.packages')" class="pt-link">Xem tất cả <i class="pi pi-arrow-right" aria-hidden="true" /></Link>
            </div>
            <ul v-if="packages.length" class="pt-rows">
                <li v-for="p in packages" :key="p.id">
                    <div>
                        <strong>{{ p.name }}</strong>
                        <p v-for="(i, idx) in p.items" :key="idx" class="pt-sub">{{ i.name }}: {{ leftText(i) }}</p>
                        <p class="pt-sub">{{ pkgNote(p) }}</p>
                    </div>
                </li>
            </ul>
            <p v-else class="pt-empty">Bạn chưa có gói nào đang dùng.</p>
        </section>

        <section class="app-panel pt-card" aria-labelledby="pt-me">
            <div class="app-sec-head"><h2 id="pt-me">Thông tin của tôi</h2></div>
            <dl class="pt-info">
                <div><dt>Mã khách</dt><dd>{{ profile.code }}</dd></div>
                <div><dt>Điện thoại</dt><dd>{{ formatPhone(profile.phone) }}</dd></div>
                <div v-if="profile.birthday"><dt>Ngày sinh</dt><dd>{{ profile.birthday }}</dd></div>
                <div v-if="profile.address"><dt>Địa chỉ</dt><dd>{{ profile.address }}</dd></div>
            </dl>
        </section>

        <section v-if="store.phone || store.address" class="app-panel pt-card" aria-labelledby="pt-st">
            <div class="app-sec-head"><h2 id="pt-st">Liên hệ cửa hàng</h2></div>
            <dl class="pt-info">
                <div v-if="store.phone"><dt>Điện thoại</dt><dd><a :href="`tel:${store.phone.replace(/[^\d+]/g, '')}`">{{ formatPhone(store.phone) }}</a></dd></div>
                <div v-if="store.address"><dt>Địa chỉ</dt><dd>{{ store.address }}</dd></div>
            </dl>
        </section>
    </div>
</template>
