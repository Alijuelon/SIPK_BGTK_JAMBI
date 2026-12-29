<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';

const props = defineProps<{
    labels: string[];
    values: number[];
    title: string;
    color?: string;
}>();

const el = ref<HTMLDivElement | null>(null);
let chart: any = null;
let echarts: any = null;
let observer: ResizeObserver | null = null;

const cssVar = (name: string, fallback: string) => {
    const value = getComputedStyle(document.documentElement).getPropertyValue(name).trim();
    return value || fallback;
};

const withAlpha = (color: string, alpha: number) => {
    if (/^#[0-9a-f]{6}$/i.test(color)) {
        const a = Math.round(alpha * 255)
            .toString(16)
            .padStart(2, '0');
        return `${color}${a}`;
    }
    return color;
};

const render = () => {
    if (!el.value || !echarts) return;
    if (!chart) chart = echarts.init(el.value);

    const base = props.color ?? cssVar('--ds-chart-active', '#5b8def');
    const muted = cssVar('--ds-text-muted', '#6b7893');
    const text = cssVar('--ds-text', '#17233c');
    const border = cssVar('--ds-border', '#e3eaf6');
    const surface = cssVar('--ds-surface', '#ffffff');
    const background = cssVar('--ds-chart-inactive', '#d6e4fb');

    chart.setOption({
        animationDuration: 600,
        animationEasing: 'cubicOut',
        grid: { left: 4, right: 44, top: 4, bottom: 4, containLabel: true },
        tooltip: {
            trigger: 'axis',
            axisPointer: { type: 'none' },
            backgroundColor: surface,
            borderColor: border,
            borderWidth: 1,
            padding: [8, 12],
            textStyle: { color: text, fontSize: 12 },
            extraCssText: 'border-radius: 12px; box-shadow: 0 10px 24px rgb(23 35 60 / 12%);',
            formatter: (params: any[]) => {
                const item = params[0];
                return `<div style="font-weight:600;margin-bottom:2px">${item.name}</div><div style="color:${muted}">${item.value}</div>`;
            },
        },
        xAxis: {
            type: 'value',
            minInterval: 1,
            axisLine: { show: false },
            axisTick: { show: false },
            axisLabel: { color: muted, fontSize: 10 },
            splitLine: { lineStyle: { color: border, type: 'dashed' } },
        },
        yAxis: {
            type: 'category',
            inverse: true,
            data: props.labels,
            axisLine: { show: false },
            axisTick: { show: false },
            axisLabel: {
                color: text,
                fontSize: 11,
                formatter: (value: string) => (value.length > 18 ? `${value.slice(0, 17)}…` : value),
            },
        },
        series: [
            {
                name: 'Jumlah',
                type: 'bar',
                data: props.values,
                barWidth: 14,
                showBackground: true,
                backgroundStyle: { color: withAlpha(background, 0.55), borderRadius: 99 },
                itemStyle: {
                    borderRadius: 99,
                    color: {
                        type: 'linear',
                        x: 0,
                        y: 0,
                        x2: 1,
                        y2: 0,
                        colorStops: [
                            { offset: 0, color: withAlpha(base, 0.55) },
                            { offset: 1, color: base },
                        ],
                    },
                },
                label: {
                    show: true,
                    position: 'right',
                    color: muted,
                    fontSize: 10,
                    fontWeight: 600,
                },
            },
        ],
    });
};

onMounted(async () => {
    echarts = await import('echarts');
    render();
    observer = new ResizeObserver(() => chart?.resize());
    if (el.value) observer.observe(el.value);
});

watch(
    () => [props.labels, props.values, props.color],
    () => render(),
    { deep: true },
);

onBeforeUnmount(() => {
    observer?.disconnect();
    chart?.dispose();
});
</script>

<template>
    <div class="item-surface p-3">
        <p class="mb-2 text-small font-semibold text-ink-secondary">{{ title }}</p>
        <div
            ref="el"
            class="w-full"
            :style="{ height: `${Math.min(340, Math.max(168, labels.length * 32 + 24))}px` }"
            role="img"
            :aria-label="title"
        />
    </div>
</template>
