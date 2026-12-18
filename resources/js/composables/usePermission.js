import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';

export function usePermission() {
    const page = usePage();

    const user = computed(() => page.props.auth?.user ?? null);
    const roles = computed(() => user.value?.roles ?? []);
    const permissions = computed(() => user.value?.permissions ?? []);
    const isAdmin = computed(() => roles.value.includes('admin'));

    // Nhóm quyền của tính năng đang tắt (Loại cửa hàng): không ai có, kể cả quản trị viên, giống Gate ở server
    const blocked = computed(() => page.props.auth?.blocked ?? []);

    const can = (permission) => !blocked.value.includes(permission.split('.')[0]) && (isAdmin.value || permissions.value.includes(permission));
    const hasRole = (role) => roles.value.includes(role);

    return { user, roles, permissions, isAdmin, can, hasRole };
}
