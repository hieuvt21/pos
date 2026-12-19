import { usePage } from '@inertiajs/vue3';

/**
 * Route của trang đang hiện, tính theo `page.url` của Inertia (không theo window.location).
 * Khung app (AppShell) giữ nguyên khi đổi trang nên cần giá trị tự cập nhật theo trang.
 *   const { current } = useCurrentRoute();  current() → 'users.index'; current('users.*') → true/false
 */
export function useCurrentRoute() {
    const page = usePage();
    const current = (pattern) => {
        const { host, pathname, search } = new URL(page.url, window.location.origin);
        // `Ziggy` là hằng toàn cục do @routes in ra (không nằm trong window)
        return route(undefined, undefined, undefined, { ...Ziggy, location: { host, pathname, search } }).current(pattern);
    };
    return { current };
}
