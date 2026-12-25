<script setup>
import { ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import Button from 'primevue/button';
import Select from 'primevue/select';
import ToggleSwitch from 'primevue/toggleswitch';
import AppLayout from '@/Layouts/AppLayout.vue';
import FieldLabel from '@/Components/FieldLabel.vue';
import HelpTip from '@/Components/HelpTip.vue';
import { usePermission } from '@/composables/usePermission';
import LayoutPicker from './Partials/LayoutPicker.vue';
import { LAYOUTS, LAYOUT_KEY, readStore, writeStore } from './pos';

/** Bán hàng → Cài đặt bán hàng: dùng chung cho cả cửa hàng (server: Support/SalesSettings.php). */
const props = defineProps({
    settings: { type: Object, required: true },
    tabs: { type: Array, default: () => [] },
    sorts: { type: Array, default: () => [] },
    paymentMethods: { type: Array, default: () => [] },
    defaultGender: { type: String, default: 'none' },
    canAssignStaff: { type: Boolean, default: false }, // cửa hàng đang bật Giao việc
});

const { isAdmin } = usePermission(); // chỉ quản trị viên bật / tắt tính năng ở Loại cửa hàng

const form = useForm({ ...props.settings, default_gender: props.defaultGender });
const save = () => form.put(route('sales-settings.update'), { preserveScroll: true });

// Máy này đang dùng mẫu riêng thì đổi mẫu chung không thấy khác: nói rõ và cho quay về mẫu chung
const own = ref(LAYOUTS.find((l) => l.value === readStore(LAYOUT_KEY, null)) ?? null);
function followStore() {
    writeStore(LAYOUT_KEY, null);
    own.value = null;
}

const GENDERS = [
    { value: 'none', label: 'Không chọn sẵn' },
    { value: 'female', label: 'Nữ' },
    { value: 'male', label: 'Nam' },
];
const SWITCHES = [
    { key: 'assign_staff', label: 'Chỉ định nhân viên thực hiện', needsTasks: true, help: 'Bật thì trang Bán hàng có ô Nhân viên bán và ô Nhân viên thực hiện. Chọn người thực hiện thì thanh toán xong app tự giao việc cho họ. Tắt thì người bán là người thực hiện. Người bán cần quyền Giao việc.' },
    { key: 'edit_price', label: 'Cho phép sửa giá khi bán', help: 'Bật thì bấm vào giá của mặt hàng trong giỏ để nhập giá khác, chỉ tính cho đơn đó. Giá trong danh mục giữ nguyên. Người bán cần quyền Giảm giá khi bán.' },
    { key: 'show_out_of_stock', label: 'Hiện sản phẩm hết hàng', help: 'Tắt thì sản phẩm hết hàng không hiện trong danh sách chọn hàng. Quét mã vạch vẫn ra, kèm cảnh báo hết hàng.' },
    { key: 'auto_print', label: 'Tự in hóa đơn sau khi thanh toán', help: 'Mỗi máy vẫn bật / tắt riêng được bằng nút In hóa đơn ở trang Bán hàng. Máy đã tự chỉnh thì giữ theo máy đó.' },
    { key: 'beep', label: 'Tiếng bíp khi quét mã' },
];
</script>

<template>
    <Head title="Cài đặt bán hàng" />

    <AppLayout title="Cài đặt bán hàng">
        <form class="ps-form" @submit.prevent="save">
            <section class="app-panel">
                <div class="ap-body">
                    <h3 class="set-title">Mẫu giao diện <HelpTip>Mẫu chung cho cả cửa hàng. Từng máy đổi riêng được bằng nút Mẫu giao diện cạnh ô tìm kiếm ở trang Bán hàng.</HelpTip></h3>
                    <LayoutPicker v-model="form.layout" />
                    <small v-if="form.errors.layout" class="field-error">{{ form.errors.layout }}</small>
                    <p v-if="own" class="ap-note ps-own">
                        Máy này đang dùng mẫu riêng: <strong>{{ own.label }}</strong>
                        <Button type="button" label="Dùng theo mẫu chung" size="small" text @click="followStore" />
                    </p>
                </div>
            </section>

            <section class="app-panel">
                <div class="ap-body">
                    <h3 class="set-title">Chọn hàng và thanh toán</h3>
                    <div class="ps-grid">
                        <div class="field">
                            <FieldLabel for="ps-tab">Danh mục mặc định<template #help>Danh mục mở sẵn mỗi khi vào trang Bán hàng.</template></FieldLabel>
                            <Select v-model="form.default_tab" inputId="ps-tab" :options="tabs" optionLabel="label" optionValue="value" fluid />
                            <small v-if="form.errors.default_tab" class="field-error">{{ form.errors.default_tab }}</small>
                        </div>
                        <div class="field">
                            <FieldLabel for="ps-sort">Thứ tự hàng ở mục Tất cả</FieldLabel>
                            <Select v-model="form.sort" inputId="ps-sort" :options="sorts" optionLabel="label" optionValue="value" fluid />
                            <small v-if="form.errors.sort" class="field-error">{{ form.errors.sort }}</small>
                        </div>
                        <div class="field">
                            <FieldLabel for="ps-pay">Hình thức thanh toán mặc định</FieldLabel>
                            <Select v-model="form.payment_method" inputId="ps-pay" :options="paymentMethods" optionLabel="label" optionValue="value" fluid />
                            <small v-if="form.errors.payment_method" class="field-error">{{ form.errors.payment_method }}</small>
                        </div>
                        <div class="field">
                            <FieldLabel for="ps-gender">Giới tính chọn sẵn khi thêm khách<template #help>Áp dụng khi thêm khách hàng ở trang Bán hàng và trang Khách hàng. Lúc nhập vẫn đổi được.</template></FieldLabel>
                            <Select v-model="form.default_gender" inputId="ps-gender" :options="GENDERS" optionLabel="label" optionValue="value" fluid />
                            <small v-if="form.errors.default_gender" class="field-error">{{ form.errors.default_gender }}</small>
                        </div>
                    </div>

                    <div class="ps-switches">
                        <div v-for="s in SWITCHES" :key="s.key" class="ps-switch">
                            <span class="ps-switch-label">
                                <label :for="`ps-${s.key}`">{{ s.label }}</label>
                                <HelpTip v-if="s.help">{{ s.help }}</HelpTip>
                                <small v-if="s.needsTasks && !canAssignStaff" class="ps-need">
                                    Cần bật Giao việc ở
                                    <Link v-if="isAdmin" :href="route('store.edit')">Thiết lập cửa hàng → Loại cửa hàng</Link>
                                    <template v-else>Thiết lập cửa hàng → Loại cửa hàng (nhờ quản trị viên)</template>
                                </small>
                            </span>
                            <ToggleSwitch v-model="form[s.key]" :inputId="`ps-${s.key}`" :disabled="s.needsTasks && !canAssignStaff" />
                        </div>
                    </div>

                    <div class="dialog-actions">
                        <Button type="submit" label="Lưu cài đặt" icon="pi pi-check" :loading="form.processing" :disabled="!form.isDirty" />
                    </div>
                </div>
            </section>
        </form>
    </AppLayout>
</template>

<style scoped>
.ps-form { display: flex; flex-direction: column; gap: var(--app-gap-card); width: 100%; max-width: 64rem; }
.ps-own { display: flex; flex-wrap: wrap; align-items: center; gap: 0 0.5rem; margin: var(--app-gap-sm) 0 0; }
.ps-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 15rem), 1fr)); gap: 0 var(--app-gap-md); }
.ps-switches { border: 1px solid var(--app-line); border-radius: 0.9rem; }
.ps-switch { display: flex; align-items: center; justify-content: space-between; gap: var(--app-gap-sm); min-height: 3rem; padding: 0.3rem 0.9rem; }
.ps-switch + .ps-switch { border-top: 1px solid var(--app-line); }
.ps-switch-label { display: flex; flex-wrap: wrap; align-items: center; gap: 0 0.15rem; min-width: 0; }
.ps-need { flex-basis: 100%; color: #b45309; font-size: 0.86rem; }
.ps-need a { color: inherit; font-weight: 600; }
</style>
