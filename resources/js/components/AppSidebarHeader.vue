<script setup lang="ts">
import {
    Bell,
    CalendarDays,
    ChevronsUpDown,
    PanelLeftClose,
    PanelLeftOpen,
    Search,
} from '@lucide/vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import Breadcrumbs from '@/components/Breadcrumbs.vue';
import Modal from '@/components/Modal.vue';
import LogoutConfirmModal from '@/components/LogoutConfirmModal.vue';
import Panel from '@/components/Panel.vue';
import UserMenuContent from '@/components/UserMenuContent.vue';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { useSidebar } from '@/components/ui/sidebar';
import { useInitials } from '@/composables/useInitials';
import { useRoleNav } from '@/composables/useRoleNav';
import { pageTitle } from '@/lib/pageTitle';
import { roleLabels } from '@/config/role-menu';
import type { BreadcrumbItem } from '@/types';

const props = withDefaults(
    defineProps<{ breadcrumbs?: BreadcrumbItem[] }>(),
    { breadcrumbs: () => [] },
);
const page = usePage();
const user = computed(() => page.props.auth?.user);
const roles = computed(() => page.props.auth?.roles ?? []);
const { getInitials } = useInitials();
const { activeRole, switchableRoles, unreadCount } = useRoleNav();
const { state, toggleSidebar } = useSidebar();
const query = ref('');
const searchOpen = ref(false);
const logoutOpen = ref(false);

const notifItems = computed(() => page.props.notifications?.items ?? []);

const currentTitle = computed(
    () =>
        props.breadcrumbs.at(-1)?.title ||
        (pageTitle.value.trim() ? pageTitle.value : 'Dashboard'),
);

const markRead = (id: number) => {
    router.post(`/notifikasi/${id}/baca`, {}, { preserveScroll: true });
};

const markAllRead = () => {
    router.post('/notifikasi/baca-semua', {}, { preserveScroll: true });
};

const roleName = (role: string) => roleLabels[role] ?? role;

const formattedDate = new Intl.DateTimeFormat('id-ID', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
    timeZone: 'Asia/Jakarta',
}).format(new Date());

const submitSearch = () => {
    const value = query.value.trim();
    if (!value) return;
    router.get('/program', { q: value });
    searchOpen.value = false;
};

const focusSearch = () => {
    void nextTick(() => {
        document.getElementById('global-search')?.focus();
    });
};

watch(searchOpen, (open) => {
    if (open) focusSearch();
});

const onKey = (event: KeyboardEvent) => {
    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
        event.preventDefault();
        searchOpen.value = true;
    }
};

onMounted(() => {
    window.addEventListener('keydown', onKey);
});

onUnmounted(() => {
    window.removeEventListener('keydown', onKey);
});
</script>

<template>
    <header class="sticky top-3 z-30">
        <Panel>
            <div class="card-surface flex h-14 items-center gap-2 px-3 py-0 sm:gap-3">
                <div class="flex min-w-0 items-center gap-2 sm:gap-3">
                    <button
                        type="button"
                        class="btn-icon hidden shrink-0 md:inline-flex"
                        aria-label="Buka atau ciutkan navigasi"
                        :aria-expanded="state === 'expanded'"
                        @click="toggleSidebar"
                    >
                        <PanelLeftClose
                            v-if="state === 'expanded'"
                            class="size-4"
                            stroke-width="1.75"
                        />
                        <PanelLeftOpen
                            v-else
                            class="size-4"
                            stroke-width="1.75"
                        />
                    </button>
                    <div class="shrink-0 md:hidden">
                        <AppLogo compact />
                    </div>
                    <div class="min-w-0">
                        <p class="truncate text-body font-bold text-ink">
                            {{ currentTitle }}
                        </p>
                        <Breadcrumbs
                            v-if="props.breadcrumbs.length > 1"
                            :breadcrumbs="props.breadcrumbs"
                        />
                    </div>
                </div>

                <button
                    type="button"
                    class="mx-auto hidden h-10 min-w-0 max-w-xl flex-1 items-center gap-2 rounded-input bg-surface-soft px-4 text-left text-body text-ink-muted transition-colors hover:bg-tag-blue-bg lg:flex"
                    aria-label="Pencarian global"
                    @click="searchOpen = true"
                >
                    <Search class="size-4 shrink-0" stroke-width="1.75" />
                    <span class="truncate">Cari program, kegiatan, atau peserta...</span>
                    <kbd
                        class="ml-auto shrink-0 rounded-input border border-border bg-surface px-2 py-0.5 text-tag font-semibold text-ink-secondary"
                    >
                        Ctrl K
                    </kbd>
                </button>

                <div
                    v-if="user"
                    class="ml-auto flex min-w-0 shrink-0 items-center gap-1.5 sm:gap-2"
                >
                    <button
                        type="button"
                        class="btn-icon lg:hidden"
                        aria-label="Pencarian global"
                        @click="searchOpen = true"
                    >
                        <Search class="size-4" stroke-width="1.75" />
                    </button>

                    <div
                        class="hidden items-center gap-2 rounded-pill border border-border bg-surface px-3 py-2 text-small font-medium text-ink shadow-item xl:flex"
                    >
                        <CalendarDays class="size-4 text-primary" stroke-width="1.75" />
                        {{ formattedDate }} WIB
                    </div>

                    <DropdownMenu v-if="switchableRoles.length > 1">
                        <DropdownMenuTrigger as-child>
                            <button
                                type="button"
                                class="hidden h-9 items-center gap-1.5 rounded-pill border border-border bg-surface px-3 text-small font-semibold text-ink shadow-item transition-colors hover:bg-surface-soft sm:inline-flex"
                                aria-label="Pilih peran"
                            >
                                {{ roleName(activeRole) }}
                                <ChevronsUpDown class="size-3.5" stroke-width="1.75" />
                            </button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end" class="w-48">
                            <DropdownMenuLabel class="text-tag font-semibold text-ink-muted">
                                Pilih peran
                            </DropdownMenuLabel>
                            <DropdownMenuItem
                                v-for="item in switchableRoles"
                                :key="item.role"
                                class="flex min-h-11 w-full cursor-pointer items-center"
                                @select="router.post('/pilih-peran', { role: item.role })"
                            >
                                {{ item.label }}
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>

                    <DropdownMenu>
                        <DropdownMenuTrigger as-child>
                            <button
                                type="button"
                                class="btn-icon relative"
                                aria-label="Notifikasi"
                            >
                                <Bell class="size-4" stroke-width="1.75" />
                                <span
                                    v-if="unreadCount > 0"
                                    class="absolute top-2 right-2 size-2 rounded-pill bg-danger ring-2 ring-surface"
                                />
                            </button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end" class="w-80 max-w-[calc(100vw-2rem)] p-2">
                            <DropdownMenuLabel class="px-2 py-1.5 text-small font-bold text-ink">
                                Notifikasi
                            </DropdownMenuLabel>
                            <div v-if="notifItems.length" class="space-y-1.5">
                                <component
                                    :is="n.read_at ? 'div' : 'button'"
                                    v-for="n in notifItems"
                                    :key="n.id"
                                    type="button"
                                    class="soft-inner block w-full px-3 py-2 text-left text-small"
                                    :class="{ 'opacity-70': n.read_at }"
                                    @click="!n.read_at && markRead(n.id)"
                                >
                                    <p class="font-semibold text-ink">{{ n.title }}</p>
                                    <p v-if="n.body" class="mt-0.5 text-ink-secondary">
                                        {{ n.body }}
                                    </p>
                                </component>
                                <button
                                    v-if="unreadCount > 0"
                                    type="button"
                                    class="flex min-h-11 w-full items-center justify-center text-small font-semibold text-primary"
                                    @click="markAllRead"
                                >
                                    Tandai semua dibaca
                                </button>
                            </div>
                            <p v-else class="px-2 py-3 text-small text-ink-muted">
                                Belum ada notifikasi terbaru.
                            </p>
                            <DropdownMenuSeparator />
                            <DropdownMenuItem as-child>
                                <Link
                                    href="/notifikasi"
                                    class="flex min-h-11 w-full cursor-pointer items-center justify-center text-small font-semibold text-primary"
                                >
                                    Lihat semua
                                </Link>
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>

                    <DropdownMenu>
                        <DropdownMenuTrigger as-child>
                            <button
                                type="button"
                                class="inline-flex min-h-11 min-w-11 items-center justify-center gap-2 rounded-pill border border-border bg-surface p-1 text-ink shadow-item transition-colors hover:bg-surface-soft sm:justify-start sm:pr-3 md:min-h-9"
                                aria-label="Menu akun pengguna"
                            >
                                <Avatar class="size-8 rounded-pill">
                                    <AvatarImage
                                        v-if="user.avatar"
                                        :src="user.avatar"
                                        :alt="user.name"
                                    />
                                    <AvatarFallback class="text-small font-semibold">
                                        {{ getInitials(user.name) }}
                                    </AvatarFallback>
                                </Avatar>
                                <span
                                    class="hidden max-w-36 truncate text-small font-semibold text-ink sm:block"
                                >
                                    {{ user.name }}
                                </span>
                            </button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent class="w-56" align="end" :side-offset="8">
                            <UserMenuContent
                                :user="user"
                                @logout="logoutOpen = true"
                            />
                        </DropdownMenuContent>
                    </DropdownMenu>
                </div>
            </div>
        </Panel>
    </header>

    <Modal
        v-model:open="searchOpen"
        title="Pencarian"
        description="Cari program, kegiatan, atau peserta."
    >
        <form class="flex flex-col gap-2 sm:flex-row" @submit.prevent="submitSearch">
            <div class="relative flex-1">
                <Search
                    class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-ink-muted"
                    stroke-width="1.75"
                />
                <label class="sr-only" for="global-search">Cari</label>
                <Input
                    id="global-search"
                    v-model="query"
                    type="search"
                    class="pl-9"
                    placeholder="Cari program atau kegiatan..."
                />
            </div>
            <Button type="submit">Cari</Button>
        </form>
    </Modal>
    <LogoutConfirmModal v-model:open="logoutOpen" />
</template>
