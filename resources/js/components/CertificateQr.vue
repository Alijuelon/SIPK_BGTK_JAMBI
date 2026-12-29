<script setup lang="ts">
import QRCode from 'qrcode';
import { ref, watch } from 'vue';

const props = defineProps<{ value: string; size?: number }>();
const src = ref('');

const render = async () => {
    if (!props.value) {
        src.value = '';
        return;
    }
    try {
        src.value = await QRCode.toDataURL(props.value, { width: props.size ?? 128, margin: 1 });
    } catch {
        src.value = '';
    }
};

watch(() => props.value, render, { immediate: true });
</script>

<template>
    <img
        v-if="src"
        :src="src"
        alt="QR verifikasi sertifikat"
        class="rounded-input bg-surface p-1"
        :style="{ width: `${props.size ?? 128}px`, height: `${props.size ?? 128}px` }"
    />
</template>
