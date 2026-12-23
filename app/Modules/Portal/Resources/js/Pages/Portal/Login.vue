<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import Button from 'primevue/button';
import Password from 'primevue/password';
import BrandMark from '@/Components/BrandMark.vue';
import PhoneInput from '@/Components/PhoneInput.vue';
import { useBranding } from '@/composables/useBranding';

// Khách đăng nhập bằng số điện thoại; nhân viên có trang riêng (Auth/Login)
defineProps({ status: { type: String, default: '' } });

const { branding } = useBranding();
const form = useForm({ phone: '', password: '' });
const submit = () => form.post(route('portal.login.store'), { onFinish: () => form.reset('password') });
</script>

<template>
    <Head title="Khách hàng đăng nhập" />

    <div class="app-auth">
        <div class="app-auth-card glass">
            <div class="app-auth-brand">
                <BrandMark :logo="branding.logo" :name="branding.name" large />
                <span class="app-brand-name">{{ branding.name }}</span>
            </div>

            <h1 class="app-auth-title">Khách hàng đăng nhập</h1>
            <p class="app-auth-sub">Xem hóa đơn, gói dịch vụ và lịch hẹn của bạn.</p>

            <p v-if="status" class="app-auth-status" role="status">{{ status }}</p>

            <form novalidate @submit.prevent="submit">
                <div class="field">
                    <label for="pl-phone">Số điện thoại <span class="app-req" aria-hidden="true">*</span></label>
                    <PhoneInput id="pl-phone" v-model="form.phone" autocomplete="username" autofocus aria-required="true" :invalid="!!form.errors.phone" />
                    <small v-if="form.errors.phone" class="field-error" role="alert">{{ form.errors.phone }}</small>
                </div>

                <div class="field">
                    <label for="pl-password">Mật khẩu <span class="app-req" aria-hidden="true">*</span></label>
                    <Password v-model="form.password" inputId="pl-password" :feedback="false" toggleMask autocomplete="current-password" fluid :invalid="!!form.errors.password" />
                    <small v-if="form.errors.password" class="field-error" role="alert">{{ form.errors.password }}</small>
                </div>

                <Button type="submit" label="Đăng nhập" icon="pi pi-sign-in" :loading="form.processing" fluid />
            </form>
            <p class="app-desc" style="margin-top: var(--app-gap-md)">Chưa có mật khẩu hoặc quên mật khẩu? Liên hệ cửa hàng để được cấp.</p>
        </div>
    </div>
</template>
