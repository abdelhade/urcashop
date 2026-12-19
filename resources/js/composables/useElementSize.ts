import { onBeforeUnmount, onMounted, ref, type Ref } from 'vue';

/**
 * Tracks the pixel size of an element so SVG charts can fill their container exactly.
 */
export function useElementSize(el: Ref<HTMLElement | null>) {
    const width = ref(0);
    const height = ref(0);
    let observer: ResizeObserver | null = null;

    onMounted(() => {
        if (!el.value) {
            return;
        }

        const rect = el.value.getBoundingClientRect();
        width.value = rect.width;
        height.value = rect.height;

        observer = new ResizeObserver((entries) => {
            const box = entries[0]?.contentRect;
            if (box) {
                width.value = box.width;
                height.value = box.height;
            }
        });
        observer.observe(el.value);
    });

    onBeforeUnmount(() => observer?.disconnect());

    return { width, height };
}
