import { onBeforeUnmount, ref } from 'vue';

/** Theo dõi một khổ màn hình: `const wide = useMedia('(min-width: 1024px)')` → ref true/false, tự đổi khi xoay máy. */
export function useMedia(query) {
    const mq = window.matchMedia(query);
    const on = ref(mq.matches);
    const update = (e) => (on.value = e.matches);
    mq.addEventListener('change', update);
    onBeforeUnmount(() => mq.removeEventListener('change', update));
    return on;
}
