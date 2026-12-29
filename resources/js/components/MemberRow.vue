<script setup lang="ts">
import { ChevronDown } from '@lucide/vue';
import { computed } from 'vue';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';

export type MemberRoleOption = { label: string; value: string };

const props = withDefaults(
    defineProps<{
        name: string;
        email?: string;
        src?: string;
        initials?: string;
        roles?: MemberRoleOption[];
        modelValue?: string;
        roleLabel?: string;
    }>(),
    {
        roles: () => [],
    },
);

const emit = defineEmits<{
    (e: 'update:modelValue', value: string): void;
}>();

const initials = computed(() => {
    if (props.initials) return props.initials;
    return props.name
        .split(' ')
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0])
        .join('')
        .toUpperCase();
});

const currentRole = computed(
    () =>
        props.roleLabel ??
        props.roles.find((role) => role.value === props.modelValue)?.label,
);
</script>

<template>
    <div class="item-surface flex flex-wrap items-center gap-3 p-3">
        <Avatar class="size-8 shrink-0">
            <AvatarImage v-if="src" :src="src" :alt="name" />
            <AvatarFallback class="text-tag">
                {{ initials }}
            </AvatarFallback>
        </Avatar>

        <div class="min-w-0 flex-1 basis-40">
            <p class="truncate text-body font-semibold text-ink">{{ name }}</p>
            <p v-if="email" class="truncate text-small text-ink-muted">
                {{ email }}
            </p>
        </div>

        <div class="flex shrink-0 flex-wrap items-center gap-2">
            <slot name="actions" />
            <DropdownMenu v-if="roles.length > 0">
                <DropdownMenuTrigger as-child>
                    <button
                        type="button"
                        class="inline-flex min-h-11 min-w-11 items-center justify-center gap-1 rounded-input border border-border bg-surface px-2.5 text-small font-semibold text-ink-secondary transition-colors hover:bg-surface-soft hover:text-ink focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-primary/35 md:min-h-8 md:min-w-0"
                        :aria-label="`Ubah peran ${name}`"
                    >
                        <span class="max-w-28 truncate">{{ currentRole ?? 'Pilih peran' }}</span>
                        <ChevronDown class="size-3.5 shrink-0" />
                    </button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" class="w-44">
                    <DropdownMenuItem
                        v-for="role in roles"
                        :key="role.value"
                        @select="emit('update:modelValue', role.value)"
                    >
                        {{ role.label }}
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
        </div>
    </div>
</template>
