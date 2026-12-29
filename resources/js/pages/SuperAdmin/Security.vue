<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { CalendarRange, Clock, History, KeyRound, Lock, Save, ShieldCheck, UsersRound } from '@lucide/vue';
import { ref } from 'vue';
import FormField from '@/components/FormField.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import TagChip from '@/components/TagChip.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { roleLabels } from '@/config/role-menu';

const props = defineProps<{
    security: {
        enforce_2fa: boolean;
        two_factor_roles: string[];
        password_min: number;
        audit_retention_days: number;
        session_lifetime_minutes: number;
        audit_count: number;
    };
    availableRoles: string[];
}>();

const enforce2fa = ref(props.security.enforce_2fa);
const roles = ref<string[]>([...props.security.two_factor_roles]);
const passwordMin = ref(props.security.password_min);
const retention = ref(props.security.audit_retention_days);
const sessionLifetime = ref(props.security.session_lifetime_minutes);

const toggleRole = (role: string) => {
    roles.value = roles.value.includes(role) ? roles.value.filter((r) => r !== role) : [...roles.value, role];
};

const save = () => {
    router.post('/super-admin/security', {
        enforce_2fa: enforce2fa.value,
        two_factor_roles: roles.value,
        password_min: passwordMin.value,
        audit_retention_days: retention.value,
        session_lifetime_minutes: sessionLifetime.value,
    }, { preserveScroll: true });
};
</script>

<template>
    <Head title="Keamanan" />
    <div class="space-y-3">
        <PageHeader
            title="Keamanan"
            description="Kebijakan autentikasi, kata sandi, sesi, dan retensi jejak audit."
            :icon="ShieldCheck"
        />

        <div class="grid gap-3 lg:grid-cols-2">
            <Panel>
                <div class="card-surface">
                    <div class="flex items-center gap-2">
                        <ShieldCheck class="size-5 text-primary" stroke-width="1.75" />
                        <h2 class="text-card-title text-ink">Kebijakan Autentikasi</h2>
                    </div>
                    <form class="mt-4 space-y-3" @submit.prevent="save">
                        <label class="flex items-center justify-between gap-3 rounded-inner border border-border bg-surface-soft p-3">
                            <span class="inline-flex items-center gap-1.5 text-body text-ink">
                                <KeyRound class="size-4 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                Wajib 2FA untuk peran terpilih
                            </span>
                            <input v-model="enforce2fa" type="checkbox" class="size-4" />
                        </label>

                        <div>
                            <p class="mb-2 flex items-center gap-1.5 text-small font-semibold text-ink-secondary">
                                <UsersRound class="size-3.5 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                Peran wajib 2FA
                            </p>
                            <div class="flex flex-wrap gap-3">
                                <label v-for="role in props.availableRoles" :key="role" class="flex items-center gap-2 text-small text-ink">
                                    <input type="checkbox" class="size-4" :checked="roles.includes(role)" @change="toggleRole(role)" />
                                    {{ roleLabels[role] ?? role }}
                                </label>
                            </div>
                        </div>

                        <div class="grid gap-3 sm:grid-cols-2">
                            <FormField label="Minimal panjang sandi" for-id="password-min" required>
                                <Input id="password-min" v-model.number="passwordMin" type="number" min="8" max="64" required :icon="Lock" />
                            </FormField>
                            <FormField label="Masa berlaku sesi (menit)" for-id="session-lifetime" required>
                                <Input id="session-lifetime" v-model.number="sessionLifetime" type="number" min="15" max="480" required :icon="Clock" />
                            </FormField>
                        </div>

                        <FormField label="Retensi audit (hari)" for-id="audit-retention" required>
                            <Input id="audit-retention" v-model.number="retention" type="number" min="30" max="3650" required :icon="History" />
                        </FormField>
                        <p class="text-small text-ink-secondary">
                            Purge hanya berjalan bila dijalankan manual: <code>php artisan audit:purge --force</code> (dry-run secara default).
                        </p>

                        <Button type="submit">
                            <Save class="size-4" stroke-width="1.75" aria-hidden="true" />
                            Simpan kebijakan
                        </Button>
                    </form>
                </div>
            </Panel>

            <Panel>
                <div class="card-surface">
                    <h2 class="flex items-center gap-2 text-card-title text-ink">
                        <History class="size-4 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                        Jejak Audit
                    </h2>
                    <dl class="mt-4 space-y-3">
                        <div class="flex items-center justify-between gap-3">
                            <dt class="inline-flex items-center gap-1.5 text-body text-ink-secondary">
                                <History class="size-3.5 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                Total catatan audit
                            </dt>
                            <dd class="text-body font-semibold text-ink">{{ props.security.audit_count }}</dd>
                        </div>
                        <div class="flex items-center justify-between gap-3">
                            <dt class="inline-flex items-center gap-1.5 text-body text-ink-secondary">
                                <CalendarRange class="size-3.5 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                Retensi aktif
                            </dt>
                            <dd class="text-body font-semibold text-ink">{{ props.security.audit_retention_days }} hari</dd>
                        </div>
                    </dl>
                    <div class="mt-4">
                        <p class="flex items-center gap-1.5 text-small font-semibold text-ink-secondary">
                            <UsersRound class="size-3.5 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                            Peran wajib 2FA saat ini
                        </p>
                        <div class="mt-2 flex flex-wrap gap-1.5">
                            <TagChip v-for="role in props.security.two_factor_roles" :key="role" tone="blue">
                                {{ roleLabels[role] ?? role }}
                            </TagChip>
                        </div>
                    </div>
                </div>
            </Panel>
        </div>
    </div>
</template>
