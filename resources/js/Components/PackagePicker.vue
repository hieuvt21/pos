<script setup>
import { computed } from 'vue';
import { daysLeftLabel } from '@/utils/validity';

/**
 * Chọn dịch vụ còn buổi trong combo / liệu trình của khách (trang khách yêu cầu đặt lịch và hộp duyệt yêu cầu).
 * v-model: [{ service_id, customer_package_id, service_name, package_name }]. Dịch vụ đã chọn mà gói không còn dùng được
 * thì hiện riêng để bỏ chọn.
 *   <PackagePicker v-model="picked" :packages="packages" />   // packages: AppointmentService::packageOptions
 */
const picked = defineModel({ type: Array, default: () => [] });
const props = defineProps({ packages: { type: Array, default: () => [] } });
const emit = defineEmits(['change']);

const has = (pkg, item) => picked.value.some((p) => p.customer_package_id === pkg.id && p.service_id === item.service_id);
const stale = computed(() => picked.value.filter((p) => !props.packages.some((pk) => pk.id === p.customer_package_id && pk.items.some((i) => i.service_id === p.service_id))));
// "Combo · Combo 10 lần gội": tên gói đã có chữ loại thì khỏi ghi hai lần
const kind = (pk) => {
    const label = pk.type === 'combo' ? 'Combo' : 'Liệu trình';
    return pk.name.toLowerCase().startsWith(label.toLowerCase()) ? '' : `${label} · `;
};
const left = (i) => (i.unlimited ? 'không giới hạn' : `còn ${i.remaining} buổi`);

function set(list) {
    picked.value = list;
    emit('change');
}
const remove = (p) => set(picked.value.filter((x) => x !== p));
function toggle(pkg, item) {
    if (has(pkg, item)) set(picked.value.filter((p) => !(p.customer_package_id === pkg.id && p.service_id === item.service_id)));
    else set([...picked.value, { service_id: item.service_id, customer_package_id: pkg.id, service_name: item.service_name, package_name: pkg.name }]);
}
</script>

<template>
    <div v-if="packages.length || stale.length" class="pkp">
        <div v-for="pk in packages" :key="pk.id" class="pkp-group" role="group" :aria-label="pk.name">
            <span class="pkp-name">{{ kind(pk) }}{{ pk.name }}<template v-if="pk.days_left !== null"> · {{ daysLeftLabel(pk.days_left) }}</template></span>
            <div class="pkp-chips">
                <button v-for="i in pk.items" :key="i.service_id" type="button" class="pkp-chip" :aria-pressed="has(pk, i)" @click="toggle(pk, i)">
                    <i :class="has(pk, i) ? 'pi pi-check-circle' : 'pi pi-circle'" aria-hidden="true" />
                    <span>{{ i.service_name }} <small>({{ left(i) }})</small></span>
                </button>
            </div>
        </div>
        <div v-if="stale.length" class="pkp-chips">
            <button v-for="(p, idx) in stale" :key="idx" type="button" class="pkp-chip is-stale" aria-pressed="true" :aria-label="`Bỏ ${p.service_name}`" @click="remove(p)">
                <i class="pi pi-times" aria-hidden="true" />
                <span>{{ p.service_name }} <small>({{ p.package_name }}, gói không còn dùng được)</small></span>
            </button>
        </div>
    </div>
</template>

<style>
.pkp { display: grid; gap: var(--app-gap-sm); padding: 0.75rem; border: 1px solid var(--app-line); border-radius: 0.8rem; background: var(--app-fill, rgba(255, 255, 255, 0.5)); }
.pkp-group { display: grid; gap: var(--app-gap-xs); min-width: 0; }
.pkp-name { color: var(--app-muted); font-size: 0.86rem; overflow-wrap: anywhere; }
.pkp-chips { display: flex; flex-wrap: wrap; gap: var(--app-gap-xs); }
.pkp-chip { display: inline-flex; align-items: center; gap: 0.45rem; min-height: 2.75rem; padding: 0.4rem 0.9rem; border: 1px solid #cfd8dc; border-radius: 1.4rem; background: #fff; color: var(--app-text); font: inherit; font-size: 0.92rem; text-align: left; cursor: pointer; }
.pkp-chip small { color: var(--app-muted); }
.pkp-chip:hover { border-color: var(--app-primary); }
.pkp-chip[aria-pressed='true'] { border-color: var(--app-primary); background: var(--app-primary-soft); color: var(--app-primary); font-weight: 600; }
.pkp-chip:focus-visible { outline: 2px solid var(--app-primary); outline-offset: 2px; }
.pkp-chip.is-stale { border-color: #f59e0b; background: #fef6e7; color: #92400e; }
</style>
