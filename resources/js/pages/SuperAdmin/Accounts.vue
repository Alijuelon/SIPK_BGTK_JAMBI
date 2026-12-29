<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import {
    Filter,
    KeyRound,
    LifeBuoy,
    Lock,
    LockOpen,
    Mail,
    Plus,
    RefreshCw,
    RotateCcw,
    Search,
    ShieldCheck,
    Trash2,
    UserCog,
    UserRound,
    Users,
    UsersRound,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import CardHeader from '@/components/CardHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import FormField from '@/components/FormField.vue';
import FormModal from '@/components/FormModal.vue';
import InputIcon from '@/components/InputIcon.vue';
import MemberRow from '@/components/MemberRow.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import PasswordInput from '@/components/PasswordInput.vue';
import StatusPill from '@/components/StatusPill.vue';
import { panitiaPositionLabels, roleLabels } from '@/config/role-menu';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

type AccountUser = {
    id: string;
    name: string;
    email: string;
    is_active: boolean;
    must_change_password: boolean;
    two_factor_enabled: boolean;
    invited_at: string | null;
    roles: string[];
    positions: string[];
    tipe_user: string | null;
};

const props = defineProps<{
    users: AccountUser[];
    availableRoles: string[];
    filters: { role: string; status: string; q: string };
    passwordMin: number;
}>();

const roleBadgeLabel = (user: AccountUser, role: string): string => {
    if (role === 'panitia' && user.positions?.length) {
        return `Panitia — ${user.positions.map((p) => panitiaPositionLabels[p] ?? p).join(', ')}`;
    }

    return roleLabels[role] ?? role;
};

const page = usePage();
const generated = computed(() => (page.props.flash as any)?.generated_password as { email: string; password: string } | undefined);

const filterRole = ref(props.filters.role ?? '');
const filterStatus = ref(props.filters.status ?? '');
const filterQ = ref(props.filters.q ?? '');
const hasFilter = computed(() => Boolean(filterRole.value || filterStatus.value || filterQ.value));

const applyFilter = () => {
    const query: Record<string, string> = {};
    if (filterRole.value) query.role = filterRole.value;
    if (filterStatus.value) query.status = filterStatus.value;
    if (filterQ.value) query.q = filterQ.value;
    router.get('/super-admin/accounts', query, { preserveState: true, preserveScroll: true, replace: true });
};

const resetFilter = () => {
    filterRole.value = '';
    filterStatus.value = '';
    filterQ.value = '';
    router.get('/super-admin/accounts', {}, { preserveState: true, preserveScroll: true, replace: true });
};

const name = ref('');
const email = ref('');
const roles = ref<string[]>(['panitia']);
const tipeUser = ref<'internal' | 'eksternal'>('internal');
const createOpen = ref(false);
const creating = ref(false);
const createErrors = ref<Record<string, string>>({});

const roleOpen = ref(false);
const roleTarget = ref<AccountUser | null>(null);
const roleDraft = ref<string[]>([]);
const roleTipe = ref<'internal' | 'eksternal'>('internal');
const roleErrors = ref<Record<string, string>>({});
const savingRoles = ref(false);

const passwordTarget = ref<{ user: AccountUser; mode: 'reset' | 'recover' } | null>(null);
const passwordValue = ref('');
const passwordConfirmation = ref('');
const passwordErrors = ref<Record<string, string>>({});
const passwordProcessing = ref(false);

const toggleTarget = ref<AccountUser | null>(null);
const toggleProcessing = ref(false);

const deleteTarget = ref<AccountUser | null>(null);
const deleteProcessing = ref(false);

const toggleRole = (list: string[], role: string): string[] =>
    list.includes(role) ? list.filter((r) => r !== role) : [...list, role];

const setCreateTipe = (value: string) => {
    tipeUser.value = value === 'eksternal' ? 'eksternal' : 'internal';
    if (tipeUser.value === 'eksternal') roles.value = ['fasilitator'];
};

const toggleCreateRole = (role: string) => {
    if (tipeUser.value === 'eksternal' && role !== 'fasilitator') return;
    roles.value = toggleRole(roles.value, role);
    if (!roles.value.includes('fasilitator')) tipeUser.value = 'internal';
};

const setRoleTipe = (value: string) => {
    roleTipe.value = value === 'eksternal' ? 'eksternal' : 'internal';
    if (roleTipe.value === 'eksternal') roleDraft.value = ['fasilitator'];
};

const toggleRoleDraft = (role: string) => {
    if (roleTipe.value === 'eksternal' && role !== 'fasilitator') return;
    roleDraft.value = toggleRole(roleDraft.value, role);
    if (!roleDraft.value.includes('fasilitator')) roleTipe.value = 'internal';
};

const openCreate = () => {
    name.value = '';
    email.value = '';
    roles.value = [filterRole.value && props.availableRoles.includes(filterRole.value) ? filterRole.value : 'panitia'];
    tipeUser.value = 'internal';
    createErrors.value = {};
    createOpen.value = true;
};

const save = () => {
    creating.value = true;
    createErrors.value = {};
    router.post('/super-admin/accounts', {
        name: name.value,
        email: email.value,
        roles: roles.value,
        tipe_user: roles.value.includes('fasilitator') ? tipeUser.value : null,
    }, {
        preserveScroll: true,
        onSuccess: () => {
            name.value = '';
            email.value = '';
            roles.value = ['panitia'];
            createOpen.value = false;
        },
        onError: (errors) => {
            createErrors.value = errors as Record<string, string>;
        },
        onFinish: () => {
            creating.value = false;
        },
    });
};

const openRoles = (user: AccountUser) => {
    roleTarget.value = user;
    roleDraft.value = [...user.roles];
    roleTipe.value = user.tipe_user === 'eksternal' ? 'eksternal' : 'internal';
    roleErrors.value = {};
    roleOpen.value = true;
};

const saveRoles = () => {
    const user = roleTarget.value;
    if (!user) return;
    savingRoles.value = true;
    router.patch(`/super-admin/accounts/${user.id}/roles`, {
        roles: roleDraft.value,
        tipe_user: roleDraft.value.includes('fasilitator') ? roleTipe.value : null,
    }, {
        preserveScroll: true,
        onSuccess: () => {
            roleOpen.value = false;
            roleTarget.value = null;
        },
        onError: (errors) => {
            roleErrors.value = errors as Record<string, string>;
        },
        onFinish: () => {
            savingRoles.value = false;
        },
    });
};

const openPasswordModal = (user: AccountUser, mode: 'reset' | 'recover') => {
    passwordTarget.value = { user, mode };
    passwordValue.value = '';
    passwordConfirmation.value = '';
    passwordErrors.value = {};
};

const submitPassword = () => {
    if (!passwordTarget.value) return;
    passwordProcessing.value = true;
    passwordErrors.value = {};

    const url = passwordTarget.value.mode === 'recover'
        ? `/super-admin/users/${passwordTarget.value.user.id}/recover`
        : `/super-admin/accounts/${passwordTarget.value.user.id}/reset-password`;

    router.post(url, {
        password: passwordValue.value,
        password_confirmation: passwordConfirmation.value,
    }, {
        preserveScroll: true,
        onSuccess: () => {
            passwordTarget.value = null;
            passwordValue.value = '';
            passwordConfirmation.value = '';
        },
        onError: (errors) => {
            passwordErrors.value = errors as Record<string, string>;
        },
        onFinish: () => {
            passwordProcessing.value = false;
        },
    });
};

const toggle = (user: AccountUser) => {
    if (user.is_active) {
        toggleTarget.value = user;
        return;
    }
    router.patch(`/super-admin/accounts/${user.id}/toggle`, {}, { preserveScroll: true });
};

const confirmToggle = () => {
    if (!toggleTarget.value) return;
    toggleProcessing.value = true;
    router.patch(`/super-admin/accounts/${toggleTarget.value.id}/toggle`, {}, {
        preserveScroll: true,
        onSuccess: () => {
            toggleTarget.value = null;
        },
        onFinish: () => {
            toggleProcessing.value = false;
        },
    });
};

const confirmDelete = () => {
    if (!deleteTarget.value) return;
    deleteProcessing.value = true;
    router.delete(`/super-admin/accounts/${deleteTarget.value.id}`, {
        preserveScroll: true,
        onSuccess: () => {
            deleteTarget.value = null;
        },
        onFinish: () => {
            deleteProcessing.value = false;
        },
    });
};
</script>

<template>
    <Head title="Kelola Akun" />
    <div class="space-y-3">
        <PageHeader
            title="Kelola Akun"
            description="Kelola akun Admin BGTK dan akun operasional beserta peran, status aktif, dan pemulihan akses."
            :icon="Users"
        >
            <Button type="button" data-test="add-account-button" @click="openCreate">
                <Plus class="size-4" stroke-width="1.75" aria-hidden="true" />
                Tambah akun
            </Button>
        </PageHeader>

        <Panel v-if="generated">
            <div class="card-surface border border-warning/40 bg-tag-amber-bg">
                <CardHeader title="Kata sandi sementara (tampil sekali)" subtitle="Salin dan serahkan kepada pengguna. Pengguna wajib mengganti sandi saat login." :icon="KeyRound" />
                <p class="text-body text-ink">Email: <span class="font-semibold">{{ generated.email }}</span></p>
                <p class="mt-1 text-body text-ink">Sandi: <span class="font-mono text-tag font-semibold">{{ generated.password }}</span></p>
            </div>
        </Panel>

        <FormModal
            :open="createOpen"
            title="Tambah akun pengguna"
            description="Pilih satu atau lebih peran (termasuk Admin BGTK atau peran operasional). Super Admin tidak dapat dibuat dari sini."
            form-id="account-create-form"
            submit-label="Buat akun"
            :processing="creating"
            :submit-disabled="!roles.length"
            @update:open="createOpen = $event"
        >
            <form id="account-create-form" class="grid gap-3 sm:grid-cols-2" @submit.prevent="save">
                <FormField label="Nama" for-id="account-name" required :error="createErrors.name">
                    <Input id="account-name" v-model="name" required placeholder="Nama lengkap" :icon="UserRound" />
                </FormField>
                <FormField label="Email" for-id="account-email" required :error="createErrors.email">
                    <Input id="account-email" v-model="email" type="email" required placeholder="nama@bgtk.go.id" :icon="Mail" />
                </FormField>
                <div class="sm:col-span-2">
                    <p class="mb-2 flex items-center gap-1.5 text-small font-semibold text-ink">
                        <UsersRound class="size-3.5 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                        Peran
                    </p>
                    <div class="flex flex-wrap gap-3">
                        <label v-for="r in availableRoles" :key="r" class="flex items-center gap-2 text-body text-ink">
                            <input
                                type="checkbox"
                                class="size-4"
                                :checked="roles.includes(r)"
                                :disabled="tipeUser === 'eksternal' && r !== 'fasilitator'"
                                @change="toggleCreateRole(r)"
                            />
                            {{ roleLabels[r] ?? r }}
                        </label>
                    </div>
                    <div v-if="roles.includes('fasilitator')" class="mt-3 rounded-inner border border-border bg-surface-soft p-3">
                        <p class="mb-2 text-small font-semibold text-ink">Tipe Fasilitator</p>
                        <div class="flex flex-wrap gap-4">
                            <label class="flex items-center gap-2 text-body text-ink">
                                <input type="radio" name="create-fasilitator-type" value="internal" :checked="tipeUser === 'internal'" @change="setCreateTipe('internal')" />
                                Internal (pegawai BGTK)
                            </label>
                            <label class="flex items-center gap-2 text-body text-ink">
                                <input type="radio" name="create-fasilitator-type" value="eksternal" :checked="tipeUser === 'eksternal'" @change="setCreateTipe('eksternal')" />
                                Eksternal (hanya mode Fasilitator)
                            </label>
                        </div>
                        <p v-if="createErrors.tipe_user || createErrors.roles" class="mt-1 text-small text-danger">
                            {{ createErrors.tipe_user || createErrors.roles }}
                        </p>
                    </div>
                </div>
            </form>
        </FormModal>

        <FormModal
            :open="roleOpen"
            :title="`Ubah peran ${roleTarget?.name ?? ''}`"
            :description="roleTarget?.email ?? ''"
            form-id="account-role-form"
            :processing="savingRoles"
            @update:open="roleOpen = $event"
        >
            <form id="account-role-form" class="space-y-3" @submit.prevent="saveRoles">
                <div class="flex flex-wrap gap-3 rounded-inner border border-border bg-surface-soft p-3">
                    <label v-for="r in props.availableRoles" :key="r" class="flex items-center gap-2 text-body text-ink">
                        <input
                            type="checkbox"
                            class="size-4"
                            :checked="roleDraft.includes(r)"
                            :disabled="roleTipe === 'eksternal' && r !== 'fasilitator'"
                            @change="toggleRoleDraft(r)"
                        />
                        {{ roleLabels[r] ?? r }}
                    </label>
                </div>
                <div v-if="roleDraft.includes('fasilitator')" class="rounded-inner border border-border bg-surface-soft p-3">
                    <p class="mb-2 text-small font-semibold text-ink">Tipe Fasilitator</p>
                    <div class="flex flex-wrap gap-4">
                        <label class="flex items-center gap-2 text-body text-ink">
                            <input type="radio" name="role-fasilitator-type" value="internal" :checked="roleTipe === 'internal'" @change="setRoleTipe('internal')" />
                            Internal (pegawai BGTK)
                        </label>
                        <label class="flex items-center gap-2 text-body text-ink">
                            <input type="radio" name="role-fasilitator-type" value="eksternal" :checked="roleTipe === 'eksternal'" @change="setRoleTipe('eksternal')" />
                            Eksternal (hanya mode Fasilitator)
                        </label>
                    </div>
                    <p v-if="roleErrors.tipe_user || roleErrors.roles" class="mt-1 text-small text-danger">
                        {{ roleErrors.tipe_user || roleErrors.roles }}
                    </p>
                </div>
            </form>
        </FormModal>

        <FormModal
            :open="passwordTarget !== null"
            :title="passwordTarget?.mode === 'recover' ? `Pulihkan Akses ${passwordTarget?.user.name ?? ''}` : `Reset Sandi ${passwordTarget?.user.name ?? ''}`"
            :description="passwordTarget?.mode === 'recover'
                ? `2FA untuk ${passwordTarget?.user.email} akan direset, akun diaktifkan kembali, dan pengguna wajib mengganti sandi saat login.`
                : `Tetapkan kata sandi baru untuk ${passwordTarget?.user.email}. Pengguna wajib menggantinya saat login.`"
            form-id="account-password-form"
            :submit-label="passwordTarget?.mode === 'recover' ? 'Pulihkan akses' : 'Simpan sandi baru'"
            :processing="passwordProcessing"
            @update:open="passwordTarget = $event ? passwordTarget : null"
        >
            <form id="account-password-form" class="space-y-3" @submit.prevent="submitPassword">
                <FormField
                    label="Kata sandi baru"
                    for-id="account-new-password"
                    required
                    :hint="`Minimal ${props.passwordMin} karakter.`"
                    :error="passwordErrors.password"
                >
                    <PasswordInput
                        id="account-new-password"
                        v-model="passwordValue"
                        required
                        autocomplete="new-password"
                        placeholder="Masukkan kata sandi baru"
                    />
                </FormField>
                <FormField
                    label="Konfirmasi kata sandi baru"
                    for-id="account-new-password-confirmation"
                    required
                    :error="passwordErrors.password_confirmation"
                >
                    <PasswordInput
                        id="account-new-password-confirmation"
                        v-model="passwordConfirmation"
                        required
                        autocomplete="new-password"
                        placeholder="Ulangi kata sandi baru"
                    />
                </FormField>
            </form>
        </FormModal>

        <FormModal
            :open="toggleTarget !== null"
            title="Nonaktifkan akun pengguna?"
            :description="`Akun ${toggleTarget?.name ?? ''} (${toggleTarget?.email ?? ''}) tidak akan dapat masuk ke sistem sampai diaktifkan kembali.`"
            form-id="account-toggle-form"
            submit-label="Ya, nonaktifkan"
            processing-label="Menonaktifkan..."
            destructive
            :processing="toggleProcessing"
            @update:open="toggleTarget = $event ? toggleTarget : null"
        >
            <form id="account-toggle-form" @submit.prevent="confirmToggle" />
        </FormModal>

        <FormModal
            :open="deleteTarget !== null"
            title="Hapus akun permanen?"
            :description="`Akun ${deleteTarget?.name ?? ''} (${deleteTarget?.email ?? ''}) akan dihapus permanen. Aksi ini tidak dapat dibatalkan dan ditolak jika akun sudah memiliki riwayat data.`"
            form-id="account-delete-form"
            submit-label="Hapus permanen"
            processing-label="Menghapus..."
            destructive
            :processing="deleteProcessing"
            @update:open="deleteTarget = $event ? deleteTarget : null"
        >
            <form id="account-delete-form" @submit.prevent="confirmDelete" />
        </FormModal>

        <Panel>
            <div class="card-surface">
                <CardHeader title="Saring akun" subtitle="Filter berdasarkan peran, status aktif, atau nama/email." :icon="Filter" />
                <form class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4 lg:items-end" @submit.prevent="applyFilter">
                    <FormField label="Peran" for-id="account-filter-role">
                        <InputIcon :icon="UsersRound">
                            <select
                                id="account-filter-role"
                                v-model="filterRole"
                                class="h-11 w-full rounded-input border border-input-border bg-surface px-3 text-body text-ink"
                                @change="applyFilter"
                            >
                                <option value="">Semua peran</option>
                                <option v-for="r in props.availableRoles" :key="r" :value="r">{{ roleLabels[r] ?? r }}</option>
                            </select>
                        </InputIcon>
                    </FormField>
                    <FormField label="Status" for-id="account-filter-status">
                        <InputIcon :icon="ShieldCheck">
                            <select
                                id="account-filter-status"
                                v-model="filterStatus"
                                class="h-11 w-full rounded-input border border-input-border bg-surface px-3 text-body text-ink"
                                @change="applyFilter"
                            >
                                <option value="">Semua status</option>
                                <option value="active">Aktif</option>
                                <option value="inactive">Nonaktif</option>
                            </select>
                        </InputIcon>
                    </FormField>
                    <FormField label="Kata kunci" for-id="account-filter-q">
                        <Input
                            id="account-filter-q"
                            v-model="filterQ"
                            placeholder="Nama atau email..."
                            :icon="Search"
                            @keyup.enter="applyFilter"
                        />
                    </FormField>
                    <div class="flex flex-wrap gap-2">
                        <Button type="submit" size="sm" class="min-h-11">
                            <Search class="size-4" stroke-width="1.75" aria-hidden="true" />
                            Saring
                        </Button>
                        <Button v-if="hasFilter" type="button" variant="secondary" size="sm" class="min-h-11" @click="resetFilter">
                            <RotateCcw class="size-4" stroke-width="1.75" aria-hidden="true" />
                            Reset
                        </Button>
                    </div>
                </form>
            </div>
        </Panel>

        <Panel>
            <div class="card-surface">
                <CardHeader title="Daftar akun" :subtitle="`${props.users.length} akun`" :icon="Users" />
                <EmptyState
                    v-if="!props.users.length"
                    bare
                    :title="hasFilter ? 'Tidak ada akun sesuai saringan' : 'Belum ada akun pengguna'"
                    :description="hasFilter ? 'Ubah pilihan peran, status, atau kata kunci pencarian.' : 'Tambahkan akun pertama melalui tombol Tambah akun.'"
                    :icon="UserCog"
                />
                <div v-else class="space-y-3">
                    <MemberRow
                        v-for="user in props.users"
                        :key="user.id"
                        :name="user.name"
                        :email="user.email"
                        class="!items-start"
                    >
                        <template #actions>
                            <div class="w-full space-y-2">
                                <div class="flex flex-wrap items-center justify-end gap-2">
                                    <StatusPill :label="user.is_active ? 'Aktif' : 'Nonaktif'" :tone="user.is_active ? 'green' : 'slate'" />
                                    <StatusPill v-if="user.must_change_password" label="Wajib ganti sandi" tone="amber" />
                                    <StatusPill :label="user.two_factor_enabled ? '2FA aktif' : '2FA belum aktif'" :tone="user.two_factor_enabled ? 'green' : 'amber'" />
                                    <span v-for="r in user.roles" :key="r" class="rounded-pill bg-tag-blue-bg px-2.5 py-1 text-tag text-tag-blue-text">{{ roleBadgeLabel(user, r) }}</span>
                                    <span
                                        v-if="user.tipe_user && user.roles.includes('fasilitator')"
                                        class="rounded-pill bg-tag-amber-bg px-2.5 py-1 text-tag text-tag-amber-text"
                                    >
                                        {{ user.tipe_user === 'eksternal' ? 'Fasilitator eksternal' : 'Fasilitator internal' }}
                                    </span>
                                </div>
                                <div class="flex flex-wrap justify-end gap-2">
                                    <Button type="button" variant="secondary" size="sm" @click="openPasswordModal(user, 'reset')">
                                        <RefreshCw class="size-4" stroke-width="1.75" aria-hidden="true" />
                                        Reset sandi
                                    </Button>
                                    <Button type="button" variant="secondary" size="sm" @click="openPasswordModal(user, 'recover')">
                                        <LifeBuoy class="size-4" stroke-width="1.75" aria-hidden="true" />
                                        Pulihkan akses
                                    </Button>
                                    <Button type="button" variant="ghost" size="sm" class="text-primary" @click="toggle(user)">
                                        <component
                                            :is="user.is_active ? Lock : LockOpen"
                                            class="size-4"
                                            stroke-width="1.75"
                                            aria-hidden="true"
                                        />
                                        {{ user.is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                    </Button>
                                    <Button type="button" variant="secondary" size="sm" @click="openRoles(user)">
                                        <UserCog class="size-4" stroke-width="1.75" aria-hidden="true" />
                                        Ubah peran
                                    </Button>
                                    <Button type="button" variant="destructive" size="sm" @click="deleteTarget = user">
                                        <Trash2 class="size-4" stroke-width="1.75" aria-hidden="true" />
                                        Hapus
                                    </Button>
                                </div>
                            </div>
                        </template>
                    </MemberRow>
                </div>
            </div>
        </Panel>
    </div>
</template>
