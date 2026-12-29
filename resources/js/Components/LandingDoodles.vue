<script setup lang="ts">
type Doodle = {
    icon: keyof typeof icons;
    top: string;
    left: string;
    size: number;
    rotate: number;
    dx: number;
    dy: number;
    duration: number;
    delay: number;
};

const icons = {
    bag: 'M7 8h10l1 12H6L7 8Zm2 0V6a3 3 0 0 1 6 0v2',
    cart: 'M4 5h2l2 10h9l2-7H8M9 19.5a1 1 0 1 0 0-2 1 1 0 0 0 0 2Zm8 0a1 1 0 1 0 0-2 1 1 0 0 0 0 2Z',
    box: 'M4 8.5 12 5l8 3.5v9L12 21l-8-3.5v-9Zm0 0 8 3.5 8-3.5M12 12v9',
    tag: 'M4 12V5h7l9 9-7 7-9-9Zm4.2-3.3a1.2 1.2 0 1 0 0-2.4 1.2 1.2 0 0 0 0 2.4Z',
    store: 'M4 10h16v9H4v-9Zm0 0 2-5h12l2 5M9 19v-5h6v5',
    card: 'M4 8h16v9H4V8Zm0 3h16M7 15h4',
    truck: 'M3 8h11v8H3V8Zm11 3h4l3 3v2h-7v-5ZM7 18.5a1.2 1.2 0 1 0 0-2.4 1.2 1.2 0 0 0 0 2.4Zm10 0a1.2 1.2 0 1 0 0-2.4 1.2 1.2 0 0 0 0 2.4Z',
    star: 'm12 4 2.1 4.4 4.9.6-3.6 3.3.9 4.8L12 15.2 7.7 17.1l.9-4.8L5 9l4.9-.6L12 4Z',
    heart: 'M12 19s-7-4.4-7-9a3.8 3.8 0 0 1 7-2 3.8 3.8 0 0 1 7 2c0 4.6-7 9-7 9Z',
    spark: 'M12 3v4M12 17v4M3 12h4M17 12h4M6 6l2.5 2.5M15.5 15.5 18 18M18 6l-2.5 2.5M8.5 15.5 6 18',
    shirt: 'M8 5 5 8l2 2 1-1v10h8V9l1 1 2-2-3-3-2 2h-4L8 5Z',
    percent: 'M7 17 17 7M8.2 9.2a1.6 1.6 0 1 0 0-3.2 1.6 1.6 0 0 0 0 3.2Zm7.6 8.8a1.6 1.6 0 1 0 0-3.2 1.6 1.6 0 0 0 0 3.2Z',
    clock: 'M12 20a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm0-8V8m0 4 3 2',
    receipt: 'M7 4h10v16l-2-1.2L13 20l-2-1.2L9 20l-2-1.2V4Zm3 4h4M10 12h4M10 16h3',
    phone: 'M8 4h8v16H8V4Zm3 13h2',
    pin: 'M12 21s6-5.2 6-10a6 6 0 1 0-12 0c0 4.8 6 10 6 10Zm0-8.2a1.8 1.8 0 1 0 0-3.6 1.8 1.8 0 0 0 0 3.6Z',
} as const;

const doodles: Doodle[] = [
    { icon: 'bag', top: '8%', left: '5%', size: 58, rotate: -14, dx: 18, dy: -26, duration: 7, delay: -1.2 },
    { icon: 'cart', top: '16%', left: '86%', size: 62, rotate: 10, dx: -20, dy: -24, duration: 8, delay: -3.4 },
    { icon: 'box', top: '72%', left: '8%', size: 54, rotate: 8, dx: 16, dy: -28, duration: 7.5, delay: -2.1 },
    { icon: 'tag', top: '78%', left: '88%', size: 50, rotate: -16, dx: -18, dy: -22, duration: 6.5, delay: -0.8 },
    { icon: 'store', top: '42%', left: '3%', size: 56, rotate: -6, dx: 22, dy: -20, duration: 8.5, delay: -4.2 },
    { icon: 'card', top: '58%', left: '92%', size: 52, rotate: 12, dx: -16, dy: -26, duration: 7.2, delay: -1.9 },
    { icon: 'truck', top: '88%', left: '38%', size: 60, rotate: -8, dx: 24, dy: -18, duration: 8, delay: -3.0 },
    { icon: 'star', top: '12%', left: '28%', size: 34, rotate: 18, dx: -14, dy: -22, duration: 5.5, delay: -0.5 },
    { icon: 'heart', top: '28%', left: '74%', size: 36, rotate: -10, dx: 14, dy: -24, duration: 6, delay: -2.6 },
    { icon: 'spark', top: '64%', left: '18%', size: 32, rotate: 8, dx: -16, dy: -20, duration: 5.2, delay: -1.4 },
    { icon: 'shirt', top: '6%', left: '68%', size: 48, rotate: 6, dx: 18, dy: -22, duration: 7.4, delay: -3.8 },
    { icon: 'percent', top: '36%', left: '90%', size: 40, rotate: -12, dx: -20, dy: -24, duration: 6.8, delay: -2.0 },
    { icon: 'clock', top: '84%', left: '62%', size: 44, rotate: 14, dx: 16, dy: -22, duration: 6.4, delay: -4.5 },
    { icon: 'receipt', top: '50%', left: '78%', size: 42, rotate: 9, dx: -18, dy: -26, duration: 7.8, delay: -1.1 },
    { icon: 'phone', top: '24%', left: '14%', size: 40, rotate: -18, dx: 20, dy: -20, duration: 7, delay: -2.9 },
    { icon: 'pin', top: '68%', left: '70%', size: 38, rotate: 5, dx: -14, dy: -24, duration: 6.6, delay: -0.3 },
    { icon: 'bag', top: '46%', left: '18%', size: 30, rotate: 16, dx: 14, dy: -18, duration: 5.8, delay: -3.2 },
    { icon: 'star', top: '90%', left: '16%', size: 28, rotate: -8, dx: -12, dy: -20, duration: 5.4, delay: -1.7 },
    { icon: 'spark', top: '8%', left: '48%', size: 26, rotate: 12, dx: 12, dy: -18, duration: 5, delay: -2.3 },
    { icon: 'heart', top: '92%', left: '78%', size: 30, rotate: 11, dx: -14, dy: -22, duration: 6.2, delay: -3.6 },
];
</script>

<template>
    <div class="landing-doodles pointer-events-none absolute inset-0 overflow-hidden" aria-hidden="true">
        <svg
            v-for="(doodle, i) in doodles"
            :key="i"
            class="landing-doodle"
            viewBox="0 0 24 24"
            fill="none"
            :style="{
                top: doodle.top,
                left: doodle.left,
                width: `${doodle.size}px`,
                height: `${doodle.size}px`,
                '--r': `${doodle.rotate}deg`,
                '--dx': `${doodle.dx}px`,
                '--dy': `${doodle.dy}px`,
                animationDuration: `${doodle.duration}s`,
                animationDelay: `${doodle.delay}s`,
            }"
        >
            <path :d="icons[doodle.icon]" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" />
        </svg>
    </div>
</template>

<style scoped>
.landing-doodles {
    color: var(--color-c-700);
    opacity: 0.22;
}

.landing-doodle {
    position: absolute;
    will-change: transform;
    transform: rotate(var(--r));
    animation-name: doodle-drift;
    animation-timing-function: ease-in-out;
    animation-iteration-count: infinite;
}

@keyframes doodle-drift {
    0%,
    100% {
        transform: translate3d(0, 0, 0) rotate(var(--r)) scale(1);
    }
    33% {
        transform: translate3d(var(--dx), var(--dy), 0) rotate(calc(var(--r) + 10deg)) scale(1.06);
    }
    66% {
        transform: translate3d(calc(var(--dx) * -0.6), calc(var(--dy) * 0.5), 0) rotate(calc(var(--r) - 8deg)) scale(0.96);
    }
}

@media (prefers-reduced-motion: reduce) {
    .landing-doodle {
        animation: none;
    }
}

@media (max-width: 640px) {
    .landing-doodle:nth-child(n + 13) {
        display: none;
    }
}
</style>
