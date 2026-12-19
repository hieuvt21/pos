import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { useCurrentRoute } from '@/composables/useCurrentRoute';
import { useAppMode } from '@/composables/useInstallApp';

// Menu do server tính sẵn từ file module.php của từng module (đã lọc theo quyền và route tồn tại).
// Mở trong app riêng (vd. app Chấm công) thì chỉ còn các mục của app đó.
// Thêm module mới KHÔNG cần sửa file này.
export function useNavigation() {
    const page = usePage();
    const { scope, inScope } = useAppMode();
    const { current } = useCurrentRoute();

    const groups = computed(() => {
        const all = page.props.navigation ?? [];
        if (!scope.value) return all;
        return all.map((g) => ({ ...g, items: g.items.filter((i) => inScope(i.route)) })).filter((g) => g.items.length);
    });
    const isActive = (item) => current(item.match ?? item.route);

    return { groups, isActive };
}
