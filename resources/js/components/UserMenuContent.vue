<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { IdCard, LogOut, Settings, ShieldCheck } from '@lucide/vue';
import {
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
} from '@/components/ui/dropdown-menu';
import UserInfo from '@/components/UserInfo.vue';
import { edit } from '@/routes/profile';
import type { User } from '@/types';

defineProps<{ user: User }>();
const emit = defineEmits<{
    (e: 'logout'): void;
}>();
</script>

<template>
    <DropdownMenuLabel class="p-0 font-normal">
        <div class="flex items-center gap-2 px-1 py-1.5 text-left text-body">
            <UserInfo :user="user" :show-email="true" />
        </div>
    </DropdownMenuLabel>
    <DropdownMenuSeparator />
    <DropdownMenuGroup>
        <DropdownMenuItem :as-child="true">
            <Link class="flex min-h-11 w-full cursor-pointer items-center" :href="edit()" prefetch>
                <Settings class="mr-2 h-4 w-4" />
                Pengaturan Profil
            </Link>
        </DropdownMenuItem>
        <DropdownMenuItem :as-child="true">
            <Link class="flex min-h-11 w-full cursor-pointer items-center" href="/settings/master-profile" prefetch>
                <IdCard class="mr-2 h-4 w-4" />
                Profil Master GTK
            </Link>
        </DropdownMenuItem>
        <DropdownMenuItem :as-child="true">
            <Link class="flex min-h-11 w-full cursor-pointer items-center" href="/settings/security" prefetch>
                <ShieldCheck class="mr-2 h-4 w-4" />
                Keamanan Akun
            </Link>
        </DropdownMenuItem>
    </DropdownMenuGroup>
    <DropdownMenuSeparator />
    <DropdownMenuItem :as-child="true">
        <button
            type="button"
            class="flex min-h-11 w-full cursor-pointer items-center text-danger"
            data-test="logout-button"
            @click="emit('logout')"
        >
            <LogOut class="mr-2 h-4 w-4" />
            Keluar
        </button>
    </DropdownMenuItem>
</template>
