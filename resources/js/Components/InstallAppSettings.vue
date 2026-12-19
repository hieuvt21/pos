<script setup>
import { computed, onBeforeUnmount, ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import Button from 'primevue/button';
import InputText from 'primevue/inputtext';
import FieldLabel from '@/Components/FieldLabel.vue';
import NotifyBadgeField from '@/Components/NotifyBadgeField.vue';
import { isSvg, svgToPng } from '@/utils/svgToPng';

/*
 * Tên + ảnh biểu tượng của app cài lên màn hình chính (app chính và app riêng, vd. Chấm công).
 * Dùng ở Hệ thống → Cài đặt app; `app` lấy từ InstallableApps::settings('<key>').
 * Kèm biểu tượng nhỏ trên thông báo (NotifyBadgeField, `badgeGroups` = các nhóm hình có sẵn).
 * Chọn SVG thì đổi thành PNG ngay trên máy, máy chủ chỉ nhận PNG.
 */
const props = defineProps({ app: { type: Object, required: true }, badgeGroups: { type: Array, default: () => [] } });

const saved = () => ({
    name: props.app.custom_name ?? '',
    image: null,
    remove_image: false,
    badge_type: props.app.badge?.type ?? null,
    badge_icon: props.app.badge?.icon ?? null,
    badge_image: null,
});
const form = useForm(saved());
const fileInput = ref();
const preview = ref(null);
const converting = ref(false);
let picked = 0; // lượt chọn ảnh mới nhất: đổi SVG xong mà đã chọn ảnh khác / bỏ ảnh thì thôi

function clearPreview() {
    if (preview.value) URL.revokeObjectURL(preview.value);
    preview.value = null;
    if (fileInput.value) fileInput.value.value = '';
}
onBeforeUnmount(clearPreview);

async function pick(e) {
    let file = e.target.files?.[0];
    e.target.value = ''; // chọn lại đúng file vừa sửa vẫn nhận
    if (!file) return;
    const turn = ++picked;
    form.clearErrors('image');

    if (isSvg(file)) {
        converting.value = true;
        try {
            file = await svgToPng(file);
        } catch (err) {
            if (turn === picked) form.setError('image', err?.message || 'Không đổi được SVG sang ảnh. Hãy dùng ảnh PNG.');
            return;
        } finally {
            if (turn === picked) converting.value = false;
        }
        if (turn !== picked) return;
    } else {
        converting.value = false;
    }

    clearPreview();
    form.image = file;
    form.remove_image = false;
    preview.value = URL.createObjectURL(file);
}

function useDefault() {
    picked++;
    converting.value = false;
    clearPreview();
    form.clearErrors('image');
    form.image = null;
    form.remove_image = props.app.has_image;
}

// Đang xem: ảnh vừa chọn, biểu tượng hiện tại, hoặc biểu tượng mặc định (khi bỏ ảnh)
const iconSrc = computed(() => preview.value ?? (form.remove_image ? props.app.default_image : props.app.icon));
const defaultLetter = computed(() => (props.app.default_name || 'A').trim().charAt(0).toUpperCase() || 'A');
const showDefault = computed(() => !!form.image || (props.app.has_image && !form.remove_image));

function save() {
    form.post(route('apps.update', props.app.key), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            clearPreview();
            form.defaults(saved()); // props đã là dữ liệu mới
            form.reset();
        },
    });
}
</script>

<template>
    <form class="app-iapp" @submit.prevent="save">
        <div class="app-iapp-icon">
            <img v-if="iconSrc" :src="iconSrc" :alt="`Biểu tượng app ${app.name}`" width="72" height="72" />
            <span v-else class="app-iapp-default" role="img" :aria-label="`Biểu tượng mặc định của app ${app.name}`">
                <span v-if="app.glyph === 'letter'" class="app-iapp-letter" aria-hidden="true">{{ defaultLetter }}</span>
                <i v-else :class="['pi', app.glyph]" aria-hidden="true" />
            </span>
            <div class="app-iapp-btns">
                <Button type="button" label="Đổi ảnh" icon="pi pi-image" size="small" outlined :loading="converting" @click="fileInput.click()" />
                <Button v-if="showDefault" type="button" label="Dùng mặc định" size="small" text severity="secondary" @click="useDefault" />
            </div>
            <input ref="fileInput" type="file" accept="image/png,image/jpeg,image/webp,image/svg+xml,.svg" hidden @change="pick" />
        </div>

        <div class="app-iapp-fields">
            <div class="field">
                <FieldLabel :for="`iapp-${app.key}`">
                    Tên app
                    <template #help>
                        Tên hiện dưới biểu tượng trên màn hình chính, nên ngắn (khoảng 12 ký tự) để không bị cắt. Để trống thì dùng “{{ app.default_name }}”{{
                            app.key === 'main' ? ' (tên ở trang Giao diện)' : ''
                        }}.
                    </template>
                </FieldLabel>
                <InputText :id="`iapp-${app.key}`" v-model="form.name" :placeholder="app.default_name" :maxlength="app.name_max" fluid :invalid="!!form.errors.name" />
                <small v-if="form.errors.name" class="field-error">{{ form.errors.name }}</small>
            </div>
            <small v-if="form.errors.image" class="field-error">{{ form.errors.image }}</small>
            <small class="app-iapp-hint">
                Ảnh JPG, PNG, WebP hoặc SVG, tối đa 2 MB, nên vuông 512 × 512 px (tối thiểu 192 × 192). SVG có chữ thì chuyển chữ thành nét trước để đúng kiểu chữ.
                Máy đã cài: Android tự cập nhật sau ít lâu, iPhone cần xóa rồi thêm lại.
            </small>
        </div>

        <NotifyBadgeField v-if="app.badge" class="app-iapp-badge" :app="app" :groups="badgeGroups" :form="form" :iconSrc="iconSrc" />

        <div class="app-iapp-actions">
            <Button type="submit" label="Lưu" icon="pi pi-check" :loading="form.processing" :disabled="!form.isDirty || converting" />
        </div>
    </form>
</template>

<style>
.app-iapp { display: grid; gap: 1rem; }
.app-iapp-icon { display: flex; align-items: center; gap: 0.9rem; }
.app-iapp-icon img,
.app-iapp-default { flex: none; width: 4.5rem; height: 4.5rem; border-radius: 1rem; object-fit: cover; box-shadow: 0 4px 12px rgba(28, 58, 68, 0.18); }
.app-iapp-default { display: grid; place-items: center; background: linear-gradient(135deg, var(--p-primary-500), var(--p-primary-700)); color: #fff; }
.app-iapp-default .pi { font-size: 2rem; }
.app-iapp-letter { font-size: 2rem; font-weight: 700; line-height: 1; }
.app-iapp-btns { display: flex; flex-wrap: wrap; gap: 0.25rem 0.5rem; }
.app-iapp-fields { display: grid; gap: 0.35rem; }
.app-iapp-fields .field { margin: 0; }
.app-iapp-hint { color: var(--app-muted); line-height: 1.45; }
.app-iapp-actions { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: 0.5rem; }
@media (min-width: 768px) {
    .app-iapp { grid-template-columns: auto minmax(0, 1fr); align-items: start; column-gap: 1.5rem; }
    .app-iapp-icon { flex-direction: column; align-items: flex-start; }
    .app-iapp-badge, .app-iapp-actions { grid-column: 1 / -1; }
}
</style>
