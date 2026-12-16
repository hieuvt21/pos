<script setup>
import { computed, onBeforeUnmount, ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import Button from 'primevue/button';
import InputText from 'primevue/inputtext';
import FieldLabel from '@/Components/FieldLabel.vue';
import { useInstallApp } from '@/composables/useInstallApp';

/*
 * Tên + ảnh biểu tượng của app riêng cài lên màn hình chính (vd. app Chấm công).
 * Đặt trong trang cài đặt của module; `app` lấy từ InstallableApps::settings('<key>').
 */
const props = defineProps({ app: { type: Object, required: true } });

const { app: pageApp, standalone, install } = useInstallApp();

const form = useForm({ name: props.app.custom_name ?? '', image: null, remove_image: false });
const fileInput = ref();
const preview = ref(null);

function clearPreview() {
    if (preview.value) URL.revokeObjectURL(preview.value);
    preview.value = null;
    if (fileInput.value) fileInput.value.value = '';
}
onBeforeUnmount(clearPreview);

function pick(e) {
    const file = e.target.files?.[0];
    if (!file) return;
    clearPreview();
    form.image = file;
    form.remove_image = false;
    form.clearErrors('image');
    preview.value = URL.createObjectURL(file);
}

function useDefault() {
    clearPreview();
    form.image = null;
    form.remove_image = props.app.has_image;
}

// Đang xem: ảnh vừa chọn, biểu tượng hiện tại, hoặc biểu tượng mặc định (khi bỏ ảnh)
const iconSrc = computed(() => preview.value ?? (form.remove_image ? null : props.app.icon));
const showDefault = computed(() => !!form.image || (props.app.has_image && !form.remove_image));

function save() {
    form.post(route('apps.update', props.app.key), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            clearPreview();
            form.image = null;
            form.remove_image = false;
            form.defaults({ name: form.name, image: null, remove_image: false });
        },
    });
}
</script>

<template>
    <form class="app-iapp" @submit.prevent="save">
        <div class="app-iapp-icon">
            <img v-if="iconSrc" :src="iconSrc" :alt="`Biểu tượng app ${app.name}`" width="72" height="72" />
            <span v-else class="app-iapp-default" role="img" :aria-label="`Biểu tượng mặc định của app ${app.name}`">
                <i :class="['pi', app.glyph]" aria-hidden="true" />
            </span>
            <div class="app-iapp-btns">
                <Button type="button" label="Đổi ảnh" icon="pi pi-image" size="small" outlined @click="fileInput.click()" />
                <Button v-if="showDefault" type="button" label="Dùng mặc định" size="small" text severity="secondary" @click="useDefault" />
            </div>
            <input ref="fileInput" type="file" accept="image/png,image/jpeg,image/webp" hidden @change="pick" />
        </div>

        <div class="app-iapp-fields">
            <div class="field">
                <FieldLabel :for="`iapp-${app.key}`">
                    Tên app
                    <template #help>Tên hiện dưới biểu tượng trên màn hình chính. Để trống thì dùng “{{ app.default_name }}”.</template>
                </FieldLabel>
                <InputText :id="`iapp-${app.key}`" v-model="form.name" :placeholder="app.default_name" :maxlength="app.name_max" fluid :invalid="!!form.errors.name" />
                <small v-if="form.errors.name" class="field-error">{{ form.errors.name }}</small>
            </div>
            <small v-if="form.errors.image" class="field-error">{{ form.errors.image }}</small>
            <small class="app-iapp-hint">
                Ảnh vuông, tối thiểu 192 × 192 px (nên 512 × 512), JPG, PNG hoặc WebP, tối đa 2 MB. Máy đã cài: Android tự cập nhật sau ít lâu, iPhone cần xóa
                rồi thêm lại.
            </small>
        </div>

        <div class="app-iapp-actions">
            <Button
                v-if="!standalone && pageApp?.key === app.key"
                type="button"
                label="Cài app trên máy này"
                icon="pi pi-download"
                severity="secondary"
                outlined
                @click="install"
            />
            <Button type="submit" label="Lưu" icon="pi pi-check" :loading="form.processing" :disabled="!form.isDirty" />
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
.app-iapp-btns { display: flex; flex-wrap: wrap; gap: 0.25rem 0.5rem; }
.app-iapp-fields { display: grid; gap: 0.35rem; }
.app-iapp-fields .field { margin: 0; }
.app-iapp-hint { color: var(--app-muted); line-height: 1.45; }
.app-iapp-actions { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: 0.5rem; }
@media (min-width: 768px) {
    .app-iapp { grid-template-columns: auto minmax(0, 1fr); align-items: start; column-gap: 1.5rem; }
    .app-iapp-icon { flex-direction: column; align-items: flex-start; }
    .app-iapp-actions { grid-column: 1 / -1; }
}
</style>
