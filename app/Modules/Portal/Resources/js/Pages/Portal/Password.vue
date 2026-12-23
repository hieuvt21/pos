<script setup>
import { ref } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import Button from 'primevue/button';
import Password from 'primevue/password';
import BrandMark from '@/Components/BrandMark.vue';
import FieldLabel from '@/Components/FieldLabel.vue';
import { useBranding } from '@/composables/useBranding';

// Khách đổi mật khẩu: bắt buộc sau khi vào bằng mật khẩu tạm (forced), hoặc tự đổi từ menu tài khoản
const props = defineProps({ forced: { type: Boolean, default: false } });

const { branding } = useBranding();
const newRef = ref(null);
const form = useForm({ current_password: '', password: '', password_confirmation: '' });

function submit() {
    form.transform(({ current_password, ...data }) => (props.forced ? data : { current_password, ...data })).put(route('portal.password.update'), {
        onError: () => {
            form.reset('password', 'password_confirmation');
            if (!form.errors.current_password) newRef.value?.$el?.querySelector('input')?.focus();
        },
    });
}
const logout = () => router.post(route('portal.logout'));
</script>

<template>
    <Head title="Đổi mật khẩu" />

    <div class="app-auth">
        <div class="app-auth-card glass">
            <div class="app-auth-brand">
                <BrandMark :logo="branding.logo" :name="branding.name" large />
                <span class="app-brand-name">{{ branding.name }}</span>
            </div>

            <h1 class="app-auth-title">{{ forced ? 'Đặt mật khẩu mới' : 'Đổi mật khẩu' }}</h1>
            <p v-if="forced" class="app-auth-sub">Bạn đang dùng mật khẩu tạm. Hãy đặt mật khẩu của riêng bạn để tiếp tục.</p>

            <form novalidate @submit.prevent="submit">
                <div v-if="!forced" class="field">
                    <label for="pp-old">Mật khẩu hiện tại <span class="app-req" aria-hidden="true">*</span></label>
                    <Password v-model="form.current_password" inputId="pp-old" :feedback="false" toggleMask autocomplete="current-password" fluid :invalid="!!form.errors.current_password" />
                    <small v-if="form.errors.current_password" class="field-error" role="alert">{{ form.errors.current_password }}</small>
                </div>
                <div class="field">
                    <FieldLabel for="pp-new">Mật khẩu mới <span class="app-req" aria-hidden="true">*</span>
                        <template #help>Tối thiểu 6 ký tự, khác mật khẩu cũ và khác số điện thoại của bạn.</template>
                    </FieldLabel>
                    <Password ref="newRef" v-model="form.password" inputId="pp-new" :feedback="false" toggleMask autocomplete="new-password" fluid :invalid="!!form.errors.password" />
                    <small v-if="form.errors.password" class="field-error" role="alert">{{ form.errors.password }}</small>
                </div>
                <div class="field">
                    <label for="pp-again">Nhập lại mật khẩu mới <span class="app-req" aria-hidden="true">*</span></label>
                    <Password v-model="form.password_confirmation" inputId="pp-again" :feedback="false" toggleMask autocomplete="new-password" fluid />
                </div>

                <Button type="submit" label="Lưu mật khẩu" icon="pi pi-key" :loading="form.processing" fluid />
                <Button v-if="forced" type="button" label="Đăng xuất" icon="pi pi-sign-out" severity="secondary" text fluid style="margin-top: var(--app-gap-xs)" @click="logout" />
                <Button v-else :as="Link" :href="route('portal.home')" label="Quay lại" icon="pi pi-arrow-left" severity="secondary" text fluid style="margin-top: var(--app-gap-xs)" />
            </form>
        </div>
    </div>
</template>
