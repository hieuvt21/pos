<script setup>
import { computed, reactive, ref, watch } from 'vue';
import AutoComplete from 'primevue/autocomplete';
import Button from 'primevue/button';
import Checkbox from 'primevue/checkbox';
import DatePicker from 'primevue/datepicker';
import InputText from 'primevue/inputtext';
import Textarea from 'primevue/textarea';
import AppDialog from '@/Components/AppDialog.vue';
import AvatarPicker from '@/Components/AvatarPicker.vue';
import FieldLabel from '@/Components/FieldLabel.vue';
import FieldStatus from '@/Components/FieldStatus.vue';
import HelpTip from '@/Components/HelpTip.vue';
import PhoneInput from '@/Components/PhoneInput.vue';
import TierBadge from '@/Components/TierBadge.vue';
import { useMoney } from '@/composables/useMoney';
import { useUniqueCheck } from '@/composables/useUniqueCheck';
import { parseYmd, toYmd } from '@/utils/date';

/**
 * Hộp thêm / sửa khách hàng đầy đủ thông tin, dùng chung cho trang Khách hàng và ô tìm khách của trang Bán hàng
 * (server: Customers\Services\CustomerForm).
 */
const props = defineProps({
    customer: { type: Object, default: null }, // khách đang sửa, null = thêm mới
    prefill: { type: Object, default: () => ({}) }, // thêm mới: điền sẵn { name, phone }
    options: { type: Object, default: () => ({}) }, // CustomerForm::options()
    save: { type: Function, required: true }, // (dữ liệu) => Promise; lỗi nhập liệu: reject({ errors: { ô: câu báo } })
    submitLabel: { type: String, default: 'Thêm khách hàng' },
});
const visible = defineModel('visible', { type: Boolean, default: false });

const { money } = useMoney();

const form = reactive({
    name: '',
    gender: null,
    phone: '',
    address: '',
    occupation: '',
    note: '',
    birth: null, // Date (hoặc 1/1 của năm khi chỉ chọn năm)
    avatar_file: null,
    avatar_preset: null,
    remove_avatar: false,
});
const errors = ref({});
const saving = ref(false);
const yearOnly = ref(false); // true: chỉ chọn năm sinh
const today = new Date();

/* ---------- Giới tính -> ảnh đại diện mặc định ---------- */
const GENDER_OPTIONS = [
    { label: 'Nam', value: 'male', icon: 'pi-mars' },
    { label: 'Nữ', value: 'female', icon: 'pi-venus' },
];
const GENDER_PRESET = { male: 'nam', female: 'nu' };
const DEFAULT_KEYS = Object.values(GENDER_PRESET);

// Bấm lại giới tính đang chọn thì bỏ chọn. Chỉ tự đổi ảnh khi người dùng chưa tự chọn ảnh khác.
function setGender(value) {
    form.gender = form.gender === value ? null : value;
    if (form.avatar_file) return;
    if (!form.gender) {
        if (DEFAULT_KEYS.includes(form.avatar_preset)) form.avatar_preset = null; // ảnh nam / nữ vừa tự gán
        return;
    }
    const current = props.customer?.avatar;
    const currentKey = current?.startsWith('preset:') ? current.slice(7) : null;
    const hasOwn = form.avatar_preset ? !DEFAULT_KEYS.includes(form.avatar_preset) : current && !DEFAULT_KEYS.includes(currentKey);
    if (!hasOwn) {
        form.avatar_preset = GENDER_PRESET[form.gender];
        form.remove_avatar = false;
    }
}

/* ---------- Kiểm tra trùng số điện thoại ---------- */
const phoneCheck = useUniqueCheck('phone', () => form.phone, {
    ignoreId: () => props.customer?.id ?? null,
    original: () => props.customer?.phone,
    url: () => route('customers.check'),
});
const phoneInvalid = computed(() => ['taken', 'invalid'].includes(phoneCheck.status));

/* ---------- Mở hộp: điền dữ liệu ---------- */
watch(
    visible,
    (open) => {
        if (!open) return;
        const c = props.customer;
        const gender = c ? (c.gender ?? null) : (props.options.defaultGender ?? null);
        Object.assign(form, {
            name: c?.name ?? props.prefill.name ?? '',
            gender,
            phone: c?.phone ?? props.prefill.phone ?? '',
            address: c?.address ?? '',
            occupation: c?.occupation ?? '',
            note: c?.note ?? '',
            birth: c?.birth_date ? parseYmd(c.birth_date) : c?.birth_year ? new Date(c.birth_year, 0, 1) : null,
            avatar_file: null,
            avatar_preset: c ? null : (GENDER_PRESET[gender] ?? null),
            remove_avatar: false,
        });
        yearOnly.value = !!c && !c.birth_date && !!c.birth_year;
        errors.value = {};
        saving.value = false;
        phoneCheck.reset();
    },
    { immediate: true },
);
// Đã có tên điền sẵn thì con trỏ vào ô số điện thoại, còn lại vào ô họ tên
function focusField() {
    const field = document.getElementById(!props.customer && form.name ? 'c-phone' : 'c-name');
    field?.setAttribute('autofocus', ''); // PrimeVue tự đặt con trỏ vào phần tử có thuộc tính này
    requestAnimationFrame(() => field?.focus());
}

// Sửa ô nào thì bỏ câu báo lỗi cũ của ô đó
const clearError = (...keys) => keys.forEach((k) => delete errors.value[k]);
watch(() => form.name, () => clearError('name'));
watch(() => form.phone, () => clearError('phone'));
watch(() => form.birth, () => clearError('birth_date', 'birth_year'));
watch(() => form.avatar_file, () => clearError('avatar_file'));

// Đổi giữa "đủ ngày" và "chỉ năm" thì giữ lại năm đã chọn
function onYearOnly() {
    if (form.birth) form.birth = new Date(form.birth.getFullYear(), 0, 1);
}

/* ---------- Gợi ý nghề nghiệp ---------- */
const DEFAULT_OCCUPATIONS = [
    'Giáo viên', 'Giảng viên', 'Học sinh', 'Sinh viên', 'Nhân viên văn phòng', 'Công nhân', 'Kỹ sư',
    'Bác sĩ', 'Y tá / Điều dưỡng', 'Dược sĩ', 'Kế toán', 'Luật sư', 'Lập trình viên', 'Thiết kế',
    'Nhân viên bán hàng', 'Nhân viên ngân hàng', 'Buôn bán / Kinh doanh', 'Kinh doanh online', 'Tiểu thương',
    'Chủ cửa hàng', 'Chủ doanh nghiệp', 'Nội trợ', 'Nông dân', 'Tài xế', 'Tài xế công nghệ', 'Shipper',
    'Thợ xây', 'Thợ điện', 'Thợ may', 'Đầu bếp', 'Bảo vệ', 'Công an', 'Bộ đội', 'Cán bộ / Công chức',
    'Viên chức', 'Nhà báo', 'Nghệ sĩ', 'Lao động tự do', 'Freelancer', 'Hưu trí',
];

// bỏ dấu, viết thường: "Giáo" -> "giao"
const plain = (s) =>
    String(s ?? '')
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .replace(/[đĐ]/g, 'd')
        .toLowerCase();

// Nghề đã dùng trong cửa hàng xếp trước, rồi tới danh sách mặc định
const occupationPool = computed(() => {
    const seen = new Set();
    return [...(props.options.occupations ?? []), ...DEFAULT_OCCUPATIONS].filter((o) => {
        const k = plain(o);
        if (!k || seen.has(k)) return false;
        seen.add(k);
        return true;
    });
});

const occupationHints = ref([]);
function suggestOccupation(e) {
    const q = plain(e.query).trim();
    if (!q) {
        occupationHints.value = [...occupationPool.value];
        return;
    }
    const scored = [];
    for (const o of occupationPool.value) {
        const p = plain(o);
        const score = p.startsWith(q) ? 0 : p.split(/[\s/]+/).some((w) => w.startsWith(q)) ? 1 : q.length >= 2 && p.includes(q) ? 2 : -1;
        if (score >= 0) scored.push([score, o]);
    }
    occupationHints.value = scored.sort((a, b) => a[0] - b[0]).map((x) => x[1]).slice(0, 8);
}

/* ---------- Lưu ---------- */
async function submit() {
    if (saving.value || phoneInvalid.value) return;
    saving.value = true;
    errors.value = {};
    try {
        await props.save({
            name: form.name,
            gender: form.gender,
            phone: form.phone,
            address: form.address,
            occupation: form.occupation,
            note: form.note,
            birth_date: form.birth && !yearOnly.value ? toYmd(form.birth) : null,
            birth_year: form.birth && yearOnly.value ? form.birth.getFullYear() : null,
            avatar_file: form.avatar_file,
            avatar_preset: form.avatar_preset,
            remove_avatar: form.remove_avatar,
        });
        visible.value = false;
    } catch (e) {
        errors.value = { ...(e?.errors ?? { general: 'Không lưu được khách hàng. Vui lòng thử lại.' }) };
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <AppDialog
        v-model:visible="visible"
        :header="customer ? 'Sửa khách hàng' : 'Thêm khách hàng'"
        :focusFirst="false"
        class="cf-dialog"
        :style="{ width: '34rem' }"
        :breakpoints="{ '640px': '94vw' }"
        @show="focusField"
    >
        <form id="c-form" novalidate @submit.prevent="submit">
            <AvatarPicker
                v-model:file="form.avatar_file"
                v-model:preset="form.avatar_preset"
                v-model:remove="form.remove_avatar"
                :name="form.name"
                :currentUrl="customer?.avatar_url ?? null"
                :presets="options.avatarPresets ?? []"
            />
            <small v-if="errors.avatar_file" class="field-error" style="display: block; margin: -0.5rem 0 1rem">{{ errors.avatar_file }}</small>

            <div class="field">
                <div class="field-label">
                    <span class="cf-gender-label" id="c-gender-l">Giới tính</span>
                    <HelpTip>Chọn giới tính để tự gán ảnh đại diện nam / nữ, vẫn đổi được ảnh khác. Giới tính chọn sẵn khi thêm khách đặt ở Cài đặt bán hàng.</HelpTip>
                </div>
                <div class="cf-gender" role="group" aria-labelledby="c-gender-l">
                    <button
                        v-for="g in GENDER_OPTIONS"
                        :key="g.value"
                        type="button"
                        class="cf-gender-btn"
                        :class="{ 'is-on': form.gender === g.value }"
                        :aria-pressed="form.gender === g.value"
                        @click="setGender(g.value)"
                    >
                        <i :class="['pi', g.icon]" aria-hidden="true" /> {{ g.label }}
                    </button>
                </div>
            </div>

            <div class="field">
                <label for="c-name">Họ tên <span class="app-req" aria-hidden="true">*</span></label>
                <InputText id="c-name" v-model="form.name" data-cap="words" maxlength="255" autocomplete="off" aria-required="true" fluid :invalid="!!errors.name" />
                <small v-if="errors.name" class="field-error">{{ errors.name }}</small>
            </div>

            <div class="field">
                <FieldLabel for="c-phone">Số điện thoại
                    <template #help>Gồm 10 số.</template>
                </FieldLabel>
                <PhoneInput id="c-phone" v-model="form.phone" :invalid="!!errors.phone || phoneInvalid" @blur="phoneCheck.check()" />
                <small v-if="errors.phone" class="field-error">{{ errors.phone }}</small>
                <FieldStatus v-else :status="phoneCheck.status" :message="phoneCheck.message" />
            </div>

            <div class="field">
                <label for="c-birth">Ngày sinh</label>
                <DatePicker
                    :key="yearOnly ? 'year' : 'date'"
                    v-model="form.birth"
                    inputId="c-birth"
                    :view="yearOnly ? 'year' : 'date'"
                    :dateFormat="yearOnly ? 'yy' : 'dd/mm/yy'"
                    :placeholder="yearOnly ? 'Chọn năm sinh' : 'dd/mm/yyyy'"
                    :maxDate="today"
                    showIcon
                    showButtonBar
                    fluid
                    :invalid="!!(errors.birth_date || errors.birth_year)"
                />
                <div class="cf-toggle">
                    <Checkbox v-model="yearOnly" binary inputId="c-yearonly" @change="onYearOnly" />
                    <label for="c-yearonly">Chỉ biết năm sinh</label>
                </div>
                <small v-if="errors.birth_date || errors.birth_year" class="field-error">{{ errors.birth_date || errors.birth_year }}</small>
            </div>

            <div class="field">
                <label for="c-job">Nghề nghiệp</label>
                <AutoComplete
                    v-model="form.occupation"
                    inputId="c-job"
                    :suggestions="occupationHints"
                    dropdown
                    placeholder="Gõ để gợi ý, ví dụ: G"
                    autocomplete="off"
                    fluid
                    :invalid="!!errors.occupation"
                    @complete="suggestOccupation"
                />
                <small v-if="errors.occupation" class="field-error">{{ errors.occupation }}</small>
            </div>

            <div class="field">
                <label for="c-addr">Địa chỉ</label>
                <InputText id="c-addr" v-model="form.address" maxlength="255" autocomplete="off" fluid :invalid="!!errors.address" />
                <small v-if="errors.address" class="field-error">{{ errors.address }}</small>
            </div>

            <div class="field">
                <label for="c-note">Ghi chú</label>
                <Textarea id="c-note" v-model="form.note" maxlength="2000" rows="3" autoResize fluid :invalid="!!errors.note" />
                <small v-if="errors.note" class="field-error">{{ errors.note }}</small>
            </div>

            <div v-if="customer" class="field">
                <FieldLabel for="c-spent">Chi tiêu
                    <template #help>Tự cộng dồn từ các đơn hàng đã thanh toán, không sửa tay.</template>
                </FieldLabel>
                <div id="c-spent" class="pf-readonly">
                    <i class="pi pi-wallet" aria-hidden="true" />
                    <span>{{ money(customer.total_spent) }}</span>
                    <TierBadge :tier="customer.tier" />
                </div>
            </div>
        </form>

        <!-- Nút nằm ngoài phần cuộn: form dài, trên điện thoại vẫn thấy ngay -->
        <template #footer>
            <small v-if="errors.general" class="field-error cf-general" role="alert">{{ errors.general }}</small>
            <Button type="button" label="Hủy" severity="secondary" outlined @click="visible = false" />
            <Button type="submit" form="c-form" :label="customer ? 'Lưu thay đổi' : submitLabel" :loading="saving" :disabled="phoneInvalid" />
        </template>
    </AppDialog>
</template>

<style scoped>
.cf-toggle { display: flex; align-items: center; gap: 0.7rem; margin-top: 0.5rem; }
.cf-toggle label { font-weight: 400; cursor: pointer; }
.cf-gender-label { display: block; font-size: 0.88rem; font-weight: 500; }
.cf-gender { display: flex; gap: 0.5rem; }
.cf-gender-btn { flex: 1; min-height: 2.75rem; display: inline-flex; align-items: center; justify-content: center; gap: 0.4rem; border: 1px solid var(--app-line); border-radius: 0.7rem; background: rgba(255, 255, 255, 0.7); color: var(--app-text); font: inherit; cursor: pointer; }
.cf-gender-btn.is-on { border-color: var(--app-primary); background: var(--app-primary-soft); color: var(--app-primary); font-weight: 600; }
.cf-gender-btn:focus-visible { outline: 2px solid var(--app-primary); outline-offset: 2px; }
.cf-general { flex: 1; align-self: center; text-align: left; }
</style>

<style>
/* Hộp thoại nằm ngoài component nên không dùng scoped. Nút cố định ở dưới, có vạch ngăn với phần cuộn */
.cf-dialog .p-dialog-footer { padding-top: 0.9rem; border-top: 1px solid var(--app-line); }
</style>
