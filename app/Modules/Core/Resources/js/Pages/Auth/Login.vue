<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import Button from 'primevue/button';
import Checkbox from 'primevue/checkbox';
import InputText from 'primevue/inputtext';
import Password from 'primevue/password';
import BrandMark from '@/Components/BrandMark.vue';
import { useBranding } from '@/composables/useBranding';
import { openedAppKey } from '@/composables/useInstallApp';

const props = defineProps({
    status: { type: String, default: '' },
    app: { type: Object, default: null }, // app riêng (vd. Chấm công) đang mở trang đăng nhập
});

const { branding } = useBranding();

// Trong app riêng (mở từ biểu tượng trên màn hình chính): bật sẵn Ghi nhớ đăng nhập, đăng nhập xong về trang của app
const appKey = props.app?.key ?? openedAppKey();
const form = useForm({ login: '', password: '', remember: !!appKey, app: appKey });

const submit = () => {
    form.post(route('login'), { onFinish: () => form.reset('password') });
};
</script>

<template>
    <Head title="Đăng nhập" />

    <div class="app-auth">
        <div class="app-auth-card glass">
            <div class="app-auth-brand">
                <BrandMark :logo="branding.logo" :name="branding.name" large />
                <span class="app-brand-name">{{ branding.name }}</span>
            </div>

            <h1 class="app-auth-title">Đăng nhập</h1>
            <p class="app-auth-sub">
                <template v-if="app">Đăng nhập để vào app <b>{{ app.name }}</b>. </template>
                Dùng tên đăng nhập, số điện thoại hoặc email.
            </p>

            <p v-if="status" class="app-auth-status" role="status">{{ status }}</p>

            <form @submit.prevent="submit" novalidate>
                <div class="field">
                    <label for="login">Tên đăng nhập, số điện thoại hoặc email <span class="app-req" aria-hidden="true">*</span></label>
                    <InputText
                        id="login"
                        v-model="form.login"
                        autocomplete="username"
                        autocapitalize="none"
                        spellcheck="false"
                        autofocus
                        fluid
                        :invalid="!!form.errors.login"
                    />
                    <small v-if="form.errors.login" class="field-error" role="alert">{{ form.errors.login }}</small>
                </div>

                <div class="field">
                    <label for="password">Mật khẩu <span class="app-req" aria-hidden="true">*</span></label>
                    <Password
                        v-model="form.password"
                        inputId="password"
                        :feedback="false"
                        toggleMask
                        autocomplete="current-password"
                        fluid
                        :invalid="!!form.errors.password"
                    />
                    <small v-if="form.errors.password" class="field-error" role="alert">{{ form.errors.password }}</small>
                </div>

                <label class="app-auth-remember">
                    <Checkbox v-model="form.remember" binary inputId="remember" />
                    <span>Ghi nhớ đăng nhập</span>
                </label>

                <Button type="submit" label="Đăng nhập" icon="pi pi-sign-in" :loading="form.processing" fluid />
            </form>
        </div>
    </div>
</template>
