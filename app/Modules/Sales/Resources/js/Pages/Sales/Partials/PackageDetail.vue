<script setup>
import { computed } from 'vue';
import { useMoney } from '@/composables/useMoney';
import { formatYmd } from '@/utils/date';
import { formatPhone } from '@/utils/phone';
import PackageUses from './PackageUses.vue';
import TypeTag from './TypeTag.vue';

// Xem nhanh một gói của khách từ trang Hóa đơn. Dữ liệu từ PackageActivity::detail.
const props = defineProps({
    data: { type: Object, required: true }, // { package, customer, uses }
    activeId: { type: Number, default: null },
});

const { money } = useMoney();
const p = computed(() => props.data.package);
const day = (iso) => (iso ? new Date(iso).toLocaleDateString('vi-VN') : '—');
</script>

<template>
    <div class="sd is-compact">
        <div class="pd-name">
            <strong>{{ p.name }}</strong>
            <TypeTag :tag="p.type" />
        </div>

        <dl class="sd-facts">
            <div>
                <dt>Khách hàng</dt>
                <dd>{{ data.customer?.name ?? '—' }}<small v-if="data.customer?.phone">{{ formatPhone(data.customer.phone) }}</small></dd>
            </div>
            <div><dt>Ngày mua</dt><dd>{{ day(p.purchased_at) }}</dd></div>
            <div><dt>Hạn sử dụng</dt><dd>{{ p.expires_on ? formatYmd(p.expires_on) : 'Không có hạn' }}</dd></div>
            <div><dt>Nhân viên bán</dt><dd>{{ p.sold_by_name || '—' }}</dd></div>
        </dl>

        <section aria-label="Số buổi">
            <h3 class="sd-title">Số buổi</h3>
            <ul class="sd-lines">
                <li v-for="i in p.items" :key="i.id">
                    <span>{{ i.service_name }}</span>
                    <strong class="sd-num">{{ i.unlimited ? `Đã dùng ${i.used_qty}` : `Còn ${i.remaining}/${i.total_qty}` }}</strong>
                </li>
            </ul>
        </section>

        <section aria-label="Các lượt sử dụng">
            <h3 class="sd-title">Đã sử dụng, bảo hành <small>{{ data.uses.length }}</small></h3>
            <PackageUses :uses="data.uses" :activeId="activeId" />
        </section>

        <dl class="sd-totals">
            <div v-if="p.discount_amount > 0"><dt>Giá niêm yết</dt><dd>{{ money(p.list_price) }}</dd></div>
            <div v-if="p.discount_amount > 0"><dt>Giảm giá</dt><dd>-{{ money(p.discount_amount) }}</dd></div>
            <div class="sd-grand"><dt>Giá bán gói</dt><dd>{{ money(p.price) }}</dd></div>
            <div v-if="!p.sale_id && p.paid_amount > 0"><dt>{{ p.method_label || 'Đã thu' }}</dt><dd>{{ money(p.paid_amount) }}</dd></div>
            <div v-if="p.debt_amount > 0" class="sd-debt"><dt>Ghi nợ lúc mua</dt><dd>{{ money(p.debt_amount) }}</dd></div>
        </dl>
    </div>
</template>
