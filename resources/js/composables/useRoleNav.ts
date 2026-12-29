import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import {
    helpItem,
    panitiaPositions,
    roleLabels,
    roleMenus,
    utilityGroups,
    type MenuGroup,
    type MenuItem,
} from '@/config/role-menu';

const internal = [
    'super_admin',
    'admin_bgtk',
    'panitia',
    'fasilitator',
    'pimpinan',
];

export function useRoleNav() {
    const page = usePage();
    const roles = computed<string[]>(() => page.props.auth?.roles ?? ['peserta']);
    const activeRole = computed(() => {
        const preferred = page.props.auth?.active_role;
        if (preferred && roles.value.includes(preferred)) {
            return preferred;
        }
        return roles.value[0] ?? 'peserta';
    });
    const panitiaPosition = computed<string | null>(() => {
        const positions = page.props.auth?.panitia_positions ?? [];
        const preferred = page.props.auth?.panitia_position;
        if (preferred && positions.includes(preferred)) {
            return preferred;
        }
        const valid = positions.find((p) => (panitiaPositions as readonly string[]).includes(p));
        return valid ?? null;
    });
    const currentUrl = computed(() => page.url.split('?')[0]);
    const currentPath = computed(() => currentUrl.value.split('#')[0]);
    const currentQuery = computed(() => page.url.split('#')[0].split('?')[1] ?? '');
    const pathPanitiaPosition = computed<string | null>(() => {
        const match = currentPath.value.match(/^\/panitia\/(pj|ketua|anggota|keuangan)(?:\/|$)/);
        if (!match) {
            return null;
        }
        const positions = page.props.auth?.panitia_positions ?? [];
        return positions.includes(match[1]) ? match[1] : null;
    });
    const menuKey = computed(() => {
        if (activeRole.value === 'panitia') {
            const position = pathPanitiaPosition.value ?? panitiaPosition.value;
            return position ? `panitia:${position}` : 'panitia';
        }
        return activeRole.value;
    });
    const homeHref = computed(
        () => roleMenus[menuKey.value]?.[0]?.items[0]?.href ?? '/dashboard',
    );
    const menuGroups = computed<MenuGroup[]>(
        () => roleMenus[menuKey.value] ?? roleMenus.peserta,
    );
    const navItems = computed<MenuItem[]>(() =>
        menuGroups.value.flatMap((group) => group.items),
    );
    const isInternal = computed(() =>
        roles.value.some((role) => internal.includes(role)),
    );
    const roleLabel = computed(
        () =>
            roles.value.map((role) => roleLabels[role] ?? role).join(' · ') ||
            'Peserta GTK',
    );
    const switchableRoles = computed(() => {
        const visibleRoles = roles.value.filter(
            (role) =>
                role !== 'fasilitator' ||
                roles.value.length === 1 ||
                page.props.auth?.has_facilitator_assignment === true,
        );
        return visibleRoles.map((role) => ({
            role,
            label: roleLabels[role] ?? role,
            href: roleMenus[role]?.[0]?.items[0]?.href ?? '/dashboard',
        }));
    });
    const unreadCount = computed(
        () => page.props.notifications?.unread_count ?? 0,
    );
    const rootPaths = [
        '/dashboard',
        '/panitia',
        '/panitia/pj',
        '/panitia/ketua',
        '/panitia/anggota',
        '/panitia/keuangan',
        '/fasilitator',
        '/keuangan',
        '/pimpinan',
        '/admin-bgtk',
        '/super-admin',
    ];
    const isActive = (href?: string) => {
        if (!href) return false;
        // Detail kelas yang dibuka dari Riwayat Mengajar tetap milik menu Riwayat.
        if (
            currentPath.value.startsWith('/fasilitator/kelas/') &&
            new URLSearchParams(currentQuery.value).get('dari') === 'riwayat'
        ) {
            return href === '/fasilitator/riwayat';
        }
        if (href.includes('#')) {
            const [path, hash] = href.split('#');
            return currentPath.value === path && currentUrl.value.endsWith(`#${hash}`);
        }
        const [path, query] = href.split('?');
        if (query) {
            if (currentPath.value !== path) return false;
            const want = new URLSearchParams(query);
            const have = new URLSearchParams(currentQuery.value);
            return [...want.entries()].every(([k, v]) => have.get(k) === v);
        }
        if (href === currentPath.value) {
            if (!currentQuery.value) return true;
            const claimed = navItems.value.some(
                (item) =>
                    item.href &&
                    item.href.startsWith(`${href}?`) &&
                    item.href.slice(href.length + 1) === currentQuery.value,
            );
            return !claimed;
        }
        if (rootPaths.includes(href)) return false;
        return currentPath.value.startsWith(`${href}/`);
    };

    return {
        activeRole,
        navItems,
        menuGroups,
        utilityGroups,
        helpItem,
        homeHref,
        roleLabel,
        isInternal,
        switchableRoles,
        unreadCount,
        isActive,
    };
}
