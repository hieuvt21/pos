<script setup>
import { ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { useToast } from 'primevue/usetoast';
import Button from 'primevue/button';
import Password from 'primevue/password';
import AppDialog from '@/Components/AppDialog.vue';
import FieldLabel from '@/Components/FieldLabel.vue';
import { gate, syncFresh } from '@/composables/usePasswordGate';
import { postJson } from '@/utils/postJson';

/*
 * Hộp hỏi mật khẩu trước thao tác quan trọng (composables/usePasswordGate.js), gắn một lần ở AppShell.
 * Gửi POST /password/confirm; đúng thì server nhớ 10 phút trên máy này. Sai 5 lần thì server khóa 1 phút.
 */
const page = usePage();
const toast = useToast();
const password = ref('');
const error = ref('');
const busy = ref(false);

// Số giây còn lại đi kèm mỗi lần tải trang
watch(() => page.props.auth, (auth) => syncFresh(auth?.password_fresh ?? 0), { immediate: true });
// Hết hạn giữa chừng (server từ chối): báo để bấm lại, lần sau sẽ hỏi mật khẩu
watch(
    () => page.props.errors?.password_confirm,
    (msg) => msg && toast.add({ severity: 'warn', summary: msg, life: 6000 }),
);
watch(
    () => gate.open,
    (open) => {
        if (!open) return;
        password.value = '';
        error.value = '';
    },
);
watch(password, (v) => v && (error.value = ''));

function finish(ok) {
    const resolve = gate.resolve;
    gate.resolve = null;
    gate.open = false;
    resolve?.(ok);
}

async function submit() {
    if (!password.value || busy.value) return;
    busy.value = true;
    const r = await postJson(route('password.confirm'), { password: password.value });
    busy.value = false;
    if (r.ok) {
        syncFresh(r.fresh ?? 0);
        finish(true);
        return;
    }
    error.value = r.errors?.password ?? r.message ?? 'Không kiểm tra được mật khẩu. Thử lại.';
    password.value = '';
}
</script>

<template>
    <AppDialog
        :visible="gate.open"
        :header="gate.header"
        :style="{ width: '26rem' }"
        :closable="!busy"
        :closeOnEscape="!busy"
        @update:visible="(v) => !v && finish(false)"
    >
        <form novalidate class="pg-form" @submit.prevent="submit">
            <p v-if="gate.message" class="pg-message">{{ gate.message }}</p>
            <div class="field">
                <FieldLabel for="pg-password">
                    Mật khẩu của bạn <span class="app-req" aria-hidden="true">*</span>
                    <template #help>Đây là việc quan trọng nên cần nhập lại mật khẩu đăng nhập của bạn. Nhập đúng thì 10 phút tới không hỏi lại trên máy này.</template>
                </FieldLabel>
                <Password
                    v-model="password"
                    inputId="pg-password"
                    :feedback="false"
                    toggleMask
                    autocomplete="current-password"
                    fluid
                    :disabled="busy"
                    :invalid="!!error"
                />
                <small v-if="error" class="field-error" role="alert">{{ error }}</small>
            </div>

            <div class="dialog-actions">
                <Button type="button" label="Hủy" severity="secondary" outlined :disabled="busy" @click="finish(false)" />
                <Button type="submit" :label="gate.acceptLabel" :severity="gate.danger ? 'danger' : undefined" :loading="busy" :disabled="!password" />
            </div>
        </form>
    </AppDialog>
</template>

<style>
.pg-form { display: grid; gap: var(--app-gap-md); }
.pg-form .field, .pg-form .dialog-actions { margin: 0; }
.pg-message { margin: 0; line-height: 1.5; }
</style>
