<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import Button from 'primevue/button';
import InputText from 'primevue/inputtext';
import SelectButton from 'primevue/selectbutton';
import ToggleSwitch from 'primevue/toggleswitch';
import AppLayout from '@/Layouts/AppLayout.vue';
import BrandMark from '@/Components/BrandMark.vue';
import { applyTheme, currentDevice, isTooLight, useBranding } from '@/composables/useBranding';
import { useFeatures } from '@/composables/useFeatures';
import { usePermission } from '@/composables/usePermission';
import { useUiSettings } from '@/composables/useUiSettings';
import FieldLabel from '@/Components/FieldLabel.vue';
import HelpTip from '@/Components/HelpTip.vue';
import ImageInput from '@/Components/ImageInput.vue';

const props = defineProps({
    itemImages: { type: Object, default: () => ({}) },
    themes: { type: Array, default: () => [] },
    icons: { type: Array, default: () => [] },
    shopNameMax: { type: Number, default: 12 },
});

const THEME_LABELS = {
    teal: 'Xanh ngọc',
    emerald: 'Lục bảo',
    green: 'Xanh lá',
    lime: 'Xanh chanh',
    cyan: 'Lơ',
    sky: 'Xanh da trời',
    blue: 'Xanh dương',
    indigo: 'Chàm',
    violet: 'Tím than',
    purple: 'Tím',
    fuchsia: 'Hồng tím',
    pink: 'Hồng',
    rose: 'Hồng đào',
    red: 'Đỏ',
    orange: 'Cam',
    amber: 'Hổ phách',
    slate: 'Xám xanh',
};

const { can } = usePermission();
const { branding } = useBranding();
const { settings, backgrounds } = useUiSettings();

const canEdit = computed(() => can('settings.manage'));

const form = useForm({
    shop_name: branding.value.name,
    theme: branding.value.theme,
    theme_custom: branding.value.theme_custom ?? '#0f766e',
    logo_type: branding.value.logo.type,
    logo_icon: branding.value.logo.icon,
    logo_file: null,
});

const modes = [
    { label: 'Cố định', value: 'pinned' },
    { label: 'Tự động', value: 'hover' },
];

// ---- logo ----
const fileInput = ref();
const filePreview = ref(null);
const fileError = ref('');

const logoPreview = computed(() => ({
    type: form.logo_type,
    icon: form.logo_icon,
    image_url: filePreview.value ?? branding.value.logo.image_url,
}));

function revokePreview() {
    if (filePreview.value) URL.revokeObjectURL(filePreview.value);
    filePreview.value = null;
}

function pickFile(e) {
    const f = e.target.files?.[0];
    e.target.value = '';
    if (!f) return;
    if (!['image/jpeg', 'image/png', 'image/webp'].includes(f.type)) {
        fileError.value = 'Logo phải là ảnh JPG, PNG hoặc WebP.';
        return;
    }
    if (f.size > 1024 * 1024) {
        fileError.value = 'Ảnh logo tối đa 1 MB.';
        return;
    }
    fileError.value = '';
    revokePreview();
    filePreview.value = URL.createObjectURL(f);
    form.logo_file = f;
    form.logo_type = 'image';
}

function chooseIcon(key) {
    form.logo_icon = key;
    form.logo_type = 'icon';
}

const HEX = /^#[0-9a-fA-F]{6}$/;
const customValid = computed(() => HEX.test(form.theme_custom));
const customTooLight = computed(() => customValid.value && isTooLight(form.theme_custom));

function chooseTheme(key) {
    form.theme = key; // đổi màu xem thử ngay, lưu mới có hiệu lực cho mọi người
    applyTheme(key, form.theme_custom);
}

// Gõ mã màu: tự thêm dấu # ở đầu, chỉ nhận ký tự hex
function setCustom(value) {
    const hex = '#' + String(value).replace(/[^0-9a-fA-F]/g, '').slice(0, 6).toLowerCase();
    form.theme_custom = hex;
    form.theme = 'custom';
    if (HEX.test(hex)) applyTheme('custom', hex);
}

function save() {
    form.post(route('appearance.branding'), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            form.logo_file = null;
            revokePreview();
        },
    });
}

onBeforeUnmount(revokePreview);

/* ---------- Bật / tắt màu nền theo loại thiết bị (cả cửa hàng, bấm là lưu ngay) ---------- */
const DEVICES = [
    { key: 'pc', label: 'PC', icon: 'pi-desktop' },
    { key: 'tablet', label: 'Máy tính bảng', icon: 'pi-tablet' },
    { key: 'phone', label: 'Điện thoại', icon: 'pi-mobile' },
];
const device = currentDevice();
const bgOn = ref({ ...branding.value.background_on });
const bgSaving = ref(false);
watch(() => branding.value.background_on, (v) => (bgOn.value = { ...v }));
function setBackgroundOn(key, on) {
    bgOn.value = { ...bgOn.value, [key]: on };
    router.put(route('appearance.background'), bgOn.value, {
        preserveScroll: true,
        onStart: () => (bgSaving.value = true),
        onError: () => (bgOn.value = { ...branding.value.background_on }),
        onFinish: () => (bgSaving.value = false),
    });
}

/* ---------- Ảnh mặc định mặt hàng (hiện khi mặt hàng chưa có ảnh riêng) ---------- */
const { on } = useFeatures();
const ITEM_KINDS = [
    { key: 'product', label: 'Sản phẩm' },
    { key: 'service', label: 'Dịch vụ' },
    // Tắt Combo & liệu trình thì ẩn hai ô này (ảnh đã đặt vẫn giữ)
    ...(on('packages') ? [{ key: 'combo', label: 'Combo' }, { key: 'course', label: 'Liệu trình' }] : []),
];
const imgForm = useForm({
    product_file: null, remove_product: false,
    service_file: null, remove_service: false,
    combo_file: null, remove_combo: false,
    course_file: null, remove_course: false,
});
const imgDirty = computed(() => ITEM_KINDS.some((k) => imgForm[`${k.key}_file`] || imgForm[`remove_${k.key}`]));
function saveImages() {
    imgForm
        .transform((d) => Object.fromEntries(Object.entries(d).filter(([, v]) => v)))
        .post(route('appearance.item_images'), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => imgForm.reset(),
        });
}
</script>

<template>
    <Head title="Giao diện" />

    <AppLayout title="Giao diện">
        <div class="ap-grid">
            <!-- Thương hiệu cửa hàng: dùng chung cho mọi người -->
            <section class="app-panel">
                <div class="app-toolbar">
                    <p class="app-toolbar-note"><strong>Thương hiệu cửa hàng</strong> · áp dụng cho mọi tài khoản</p>
                </div>
                <form class="ap-body" @submit.prevent="save">
                    <p v-if="!canEdit" class="ap-note">Chỉ tài khoản có quyền Cài đặt mới thay đổi được phần này.</p>

                    <fieldset class="ap-fieldset" :disabled="!canEdit">
                        <div class="field">
                            <FieldLabel for="shop-name">Tên hiển thị <span class="app-req" aria-hidden="true">*</span>
                                <template #help>
                                    Hiện trên thanh bên và tab trình duyệt, tối đa {{ shopNameMax }} ký tự ({{ form.shop_name.length }}/{{ shopNameMax }}). Tên đầy đủ in hóa đơn nhập ở trang Thiết lập cửa hàng.
                                </template>
                            </FieldLabel>
                            <div class="ap-name-row">
                                <BrandMark :logo="logoPreview" :name="form.shop_name" large />
                                <InputText id="shop-name" v-model="form.shop_name" :maxlength="shopNameMax" autocomplete="off" fluid :invalid="!!form.errors.shop_name" />
                            </div>
                            <small v-if="form.errors.shop_name" class="field-error">{{ form.errors.shop_name }}</small>
                        </div>

                        <div class="set-block">
                            <h3 class="set-title">Logo <HelpTip>JPG, PNG hoặc WebP, tối đa 1 MB. Nên dùng ảnh vuông.</HelpTip></h3>
                            <div class="icon-grid" role="group" aria-label="Biểu tượng logo có sẵn">
                                <button
                                    v-for="key in icons"
                                    :key="key"
                                    type="button"
                                    class="icon-opt"
                                    :class="{ 'is-on': form.logo_type === 'icon' && form.logo_icon === key }"
                                    :aria-pressed="form.logo_type === 'icon' && form.logo_icon === key"
                                    :aria-label="key === 'letter' ? 'Chữ cái đầu của tên cửa hàng' : `Biểu tượng ${key.replace('pi-', '')}`"
                                    @click="chooseIcon(key)"
                                >
                                    <span v-if="key === 'letter'">{{ (form.shop_name || 'A').trim().charAt(0).toUpperCase() }}</span>
                                    <i v-else :class="['pi', key]" aria-hidden="true" />
                                </button>
                            </div>

                            <div class="logo-upload">
                                <Button
                                    type="button"
                                    label="Tải logo lên"
                                    icon="pi pi-upload"
                                    size="small"
                                    severity="secondary"
                                    outlined
                                    @click="fileInput.click()"
                                />
                                <input ref="fileInput" type="file" accept="image/png,image/jpeg,image/webp" hidden @change="pickFile" />
                            </div>
                            <small v-if="fileError || form.errors.logo_file" class="field-error" role="alert">
                                {{ fileError || form.errors.logo_file }}
                            </small>
                        </div>

                        <div class="set-block">
                            <h3 class="set-title">Màu chủ đề <HelpTip>Màu này dùng cho nút bấm và điểm nhấn, các sắc nhạt/đậm được tạo tự động.</HelpTip></h3>
                            <div class="theme-grid" role="group" aria-label="Màu chủ đề">
                                <button
                                    v-for="t in themes"
                                    :key="t"
                                    type="button"
                                    class="theme-opt"
                                    :class="{ 'is-on': form.theme === t }"
                                    :aria-pressed="form.theme === t"
                                    @click="chooseTheme(t)"
                                >
                                    <span class="theme-dot" :style="{ background: `var(--p-${t}-600)` }">
                                        <i v-if="form.theme === t" class="pi pi-check" aria-hidden="true" />
                                    </span>
                                    <span>{{ THEME_LABELS[t] ?? t }}</span>
                                </button>

                                <button
                                    type="button"
                                    class="theme-opt"
                                    :class="{ 'is-on': form.theme === 'custom' }"
                                    :aria-pressed="form.theme === 'custom'"
                                    @click="setCustom(form.theme_custom)"
                                >
                                    <span class="theme-dot" :style="{ background: customValid ? form.theme_custom : '#94a3b8' }">
                                        <i v-if="form.theme === 'custom'" class="pi pi-check" aria-hidden="true" />
                                        <i v-else class="pi pi-palette" aria-hidden="true" />
                                    </span>
                                    <span>Tự chọn</span>
                                </button>
                            </div>

                            <div v-if="form.theme === 'custom'" class="color-row">
                                <input
                                    type="color"
                                    class="color-native"
                                    :value="customValid ? form.theme_custom : '#0f766e'"
                                    aria-label="Chọn màu"
                                    @input="setCustom($event.target.value)"
                                />
                                <InputText
                                    :modelValue="form.theme_custom"
                                    maxlength="7"
                                    placeholder="#0f766e"
                                    autocomplete="off"
                                    spellcheck="false"
                                    aria-label="Mã màu"
                                    :invalid="!customValid || !!form.errors.theme_custom"
                                    @update:modelValue="setCustom"
                                />
                                <small v-if="form.errors.theme_custom" class="field-error">{{ form.errors.theme_custom }}</small>
                                <small v-else-if="customTooLight" class="field-hint">Màu hơi sáng: chữ trắng trên nút bấm có thể khó đọc, nên chọn màu đậm hơn.</small>
                            </div>
                        </div>

                        <div class="dialog-actions" style="margin-top: 0">
                            <Button type="submit" label="Lưu thương hiệu" icon="pi pi-check" :loading="form.processing" />
                        </div>
                    </fieldset>
                </form>
            </section>

            <!-- Ảnh mặc định mặt hàng: dùng chung cho mọi người -->
            <section class="app-panel">
                <div class="app-toolbar">
                    <p class="app-toolbar-note">
                        <strong>Ảnh mặc định mặt hàng</strong> · áp dụng cho mọi tài khoản
                        <HelpTip>Hiện trên thẻ ở màn Bán hàng khi {{ on('packages') ? 'sản phẩm, dịch vụ, combo hoặc liệu trình' : 'sản phẩm hoặc dịch vụ' }} chưa có ảnh riêng. Chưa đặt thì hiện biểu tượng màu theo loại.</HelpTip>
                    </p>
                </div>
                <form class="ap-body" @submit.prevent="saveImages">
                    <p v-if="!canEdit" class="ap-note">Chỉ tài khoản có quyền Cài đặt mới thay đổi được phần này.</p>
                    <fieldset class="ap-fieldset" :disabled="!canEdit">
                        <div class="ap-items">
                            <div v-for="k in ITEM_KINDS" :key="k.key" class="ap-item">
                                <ImageInput
                                    v-model:file="imgForm[`${k.key}_file`]"
                                    v-model:remove="imgForm[`remove_${k.key}`]"
                                    :url="props.itemImages[k.key]"
                                    size="5.5rem"
                                    :label="`ảnh mặc định ${k.label}`"
                                    :error="imgForm.errors[`${k.key}_file`]"
                                />
                                <span>{{ k.label }}</span>
                            </div>
                        </div>
                        <div class="dialog-actions" style="margin-top: 0">
                            <Button type="submit" label="Lưu ảnh mặc định" icon="pi pi-check" :loading="imgForm.processing" :disabled="!imgDirty" />
                        </div>
                    </fieldset>
                </form>
            </section>

            <!-- Cá nhân hóa: lưu trên trình duyệt của từng người -->
            <section class="app-panel">
                <div class="app-toolbar">
                    <p class="app-toolbar-note"><strong>Cá nhân hóa</strong> · chỉ áp dụng trên thiết bị này</p>
                </div>
                <div class="ap-body">
                    <div class="set-block">
                        <h3 class="set-title">
                            Thanh bên
                            <HelpTip><strong>Cố định:</strong> luôn mở rộng.<br /><strong>Tự động:</strong> thu gọn thành cột biểu tượng, mở ra khi rê chuột vào.</HelpTip>
                        </h3>
                        <SelectButton
                            v-model="settings.sidebarMode"
                            :options="modes"
                            optionLabel="label"
                            optionValue="value"
                            :allowEmpty="false"
                            aria-label="Chế độ thanh bên"
                        />
                    </div>

                    <div class="set-block">
                        <h3 class="set-title">Màu nền</h3>
                        <div class="bg-grid" :class="{ 'is-dim': !bgOn[device] }">
                            <button
                                v-for="b in backgrounds"
                                :key="b.key"
                                type="button"
                                class="bg-opt"
                                :class="{ 'is-on': settings.background === b.key }"
                                :aria-pressed="settings.background === b.key"
                                @click="settings.background = b.key"
                            >
                                <span class="bg-swatch" :style="{ background: b.preview }" />
                                <span>{{ b.label }}</span>
                            </button>
                        </div>
                    </div>

                    <div class="set-block">
                        <h3 class="set-title">
                            Bật / tắt màu nền (áp dụng cho mọi tài khoản)
                            <HelpTip>Tắt thì nền thành xám nhạt, thanh bên, thanh trên và các khung thành trắng, không còn lớp màu phủ lên giao diện. Màu chủ đề của nút bấm giữ nguyên.</HelpTip>
                        </h3>
                        <p v-if="!canEdit" class="ap-note">Chỉ tài khoản có quyền Cài đặt mới thay đổi được phần này.</p>
                        <div class="ap-devices">
                            <label v-for="d in DEVICES" :key="d.key" class="ap-device" :for="`bg-${d.key}`">
                                <i :class="['pi', d.icon]" aria-hidden="true" />
                                <span>{{ d.label }}<small v-if="d.key === device"> (máy này)</small></span>
                                <ToggleSwitch
                                    :inputId="`bg-${d.key}`"
                                    :modelValue="!!bgOn[d.key]"
                                    :disabled="!canEdit || bgSaving"
                                    @update:modelValue="(v) => setBackgroundOn(d.key, v)"
                                />
                            </label>
                        </div>
                        <p v-if="!bgOn[device]" class="ap-note">Màu nền đang tắt trên loại máy này nên chọn màu ở trên chưa thấy thay đổi.</p>
                    </div>
                </div>
            </section>
        </div>
    </AppLayout>
</template>

<style scoped>
.ap-items { display: grid; grid-template-columns: repeat(auto-fill, minmax(6.5rem, 1fr)); gap: 1rem; margin-bottom: 1rem; }
.bg-grid.is-dim { opacity: 0.55; }
.ap-devices { display: flex; flex-direction: column; border: 1px solid var(--app-line); border-radius: 0.9rem; overflow: hidden; }
.ap-device { display: flex; align-items: center; gap: 0.7rem; min-height: 2.9rem; padding: 0.35rem 0.9rem; cursor: pointer; }
.ap-device + .ap-device { border-top: 1px solid var(--app-line); }
.ap-device > span { flex: 1; }
.ap-device small { color: var(--app-muted); }
.ap-item { display: flex; flex-direction: column; align-items: center; gap: 0.4rem; font-size: 0.88rem; text-align: center; }
</style>
