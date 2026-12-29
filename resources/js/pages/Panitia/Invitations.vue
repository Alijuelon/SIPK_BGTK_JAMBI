<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Building2, IdCard, Mail, MailPlus, Plus, Trash2, UserRound, Users } from '@lucide/vue';
import { reactive, ref } from 'vue';
import CardHeader from '@/components/CardHeader.vue';
import EmptyState from '@/components/EmptyState.vue';
import FormField from '@/components/FormField.vue';
import FormModal from '@/components/FormModal.vue';
import PageHeader from '@/components/PageHeader.vue';
import Panel from '@/components/Panel.vue';
import StatusPill from '@/components/StatusPill.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { useActivityBack } from '@/lib/back';
import { confirmAction } from '@/lib/confirm';

const activityBack = useActivityBack();

type Invitation = {
    id: number;
    name: string;
    email: string | null;
    identifier: string | null;
    institution: string | null;
    quota: number;
    used_count: number;
    status: string;
    used_at: string | null;
};

const props = defineProps<{
    activity: { id: number; title: string; registration_mode: string; quota: number; status: string };
    invitations: Invitation[];
    invitedCount: number;
}>();

const form = reactive({
    name: '',
    email: '',
    identifier: '',
    institution: '',
    quota: 1,
});
const formOpen = ref(false);
const processing = ref(false);

const resetForm = () => {
    form.name = '';
    form.email = '';
    form.identifier = '';
    form.institution = '';
    form.quota = 1;
};

const openForm = () => {
    resetForm();
    formOpen.value = true;
};

const setFormOpen = (open: boolean) => {
    formOpen.value = open;
    if (!open) resetForm();
};

const submit = () => {
    processing.value = true;
    router.post(
        `/kegiatan/${props.activity.id}/undangan`,
        {
            name: form.name,
            email: form.email || null,
            identifier: form.identifier || null,
            institution: form.institution || null,
            quota: Number(form.quota) || 1,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                resetForm();
                formOpen.value = false;
            },
            onFinish: () => {
                processing.value = false;
            },
        },
    );
};

const remove = async (row: Invitation) => {
    if (
        !(await confirmAction({
            title: 'Hapus undangan?',
            description: `Undangan untuk ${row.name} akan dihapus permanen.`,
            confirmLabel: 'Hapus',
            variant: 'destructive',
        }))
    )
        return;
    router.delete(`/kegiatan/${props.activity.id}/undangan/${row.id}`, { preserveScroll: true });
};
</script>

<template>
    <Head :title="`Undangan — ${activity.title}`" />
    <div>
        <PageHeader
            :back-href="activityBack(activity.id, 'undangan')"
            :icon="MailPlus"
            :title="`Undangan Peserta — ${activity.title}`"
            :description="`Mode pendaftaran: ${activity.registration_mode === 'invitation' ? 'Undangan' : 'Umum'}. Kuota kegiatan ${activity.quota}; undangan aktif ${invitedCount}.`"
        >
            <Button type="button" @click="openForm">
                <Plus class="size-4" stroke-width="1.75" aria-hidden="true" />
                Tambah Undangan
            </Button>
        </PageHeader>

        <FormModal
            :open="formOpen"
            title="Tambah Undangan"
            description="Diisi by-name atau kuota per instansi. Peserta hanya dapat mendaftar bila email/akunnya terdaftar pada undangan."
            form-id="invitation-form"
            size="lg"
            submit-label="Tambah Undangan"
            :processing="processing"
            @update:open="setFormOpen"
        >
            <form id="invitation-form" class="grid gap-3 sm:grid-cols-2" @submit.prevent="submit">
                <FormField label="Nama" for-id="inv-name" required>
                    <Input id="inv-name" v-model="form.name" :icon="UserRound" required maxlength="255" />
                </FormField>
                <FormField label="Email" for-id="inv-email">
                    <Input id="inv-email" v-model="form.email" type="email" :icon="Mail" maxlength="255" />
                </FormField>
                <FormField label="NIP/NIK/Identitas" for-id="inv-identifier">
                    <Input id="inv-identifier" v-model="form.identifier" :icon="IdCard" maxlength="100" />
                </FormField>
                <FormField label="Instansi" for-id="inv-institution">
                    <Input id="inv-institution" v-model="form.institution" :icon="Building2" maxlength="255" />
                </FormField>
                <FormField label="Kuota" for-id="inv-quota">
                    <Input id="inv-quota" v-model.number="form.quota" type="number" :icon="Users" min="1" max="500" />
                </FormField>
            </form>
        </FormModal>

        <Panel>
            <div class="card-surface">
                <CardHeader title="Daftar Undangan" :icon="MailPlus" />
                <EmptyState
                    v-if="!invitations.length"
                    bare
                    :icon="MailPlus"
                    title="Belum ada undangan"
                    description="Tambahkan peserta atau kuota Dinas yang diundang."
                />
                <div v-else class="space-y-3">
                    <div
                        v-for="row in invitations"
                        :key="row.id"
                        class="item-surface flex flex-wrap items-center justify-between gap-3 p-4"
                    >
                        <div class="min-w-0">
                            <p class="flex items-center gap-1.5 font-semibold text-ink">
                                <UserRound class="size-3.5 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                {{ row.name }}
                            </p>
                            <p class="mt-1 text-small text-ink-muted">
                                <Mail class="mr-1 inline size-3.5 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                                {{ row.email || row.identifier || '-' }}
                                <span v-if="row.institution">
                                    · <Building2 class="mr-1 inline size-3.5 text-ink-muted" stroke-width="1.75" aria-hidden="true" />{{ row.institution }}
                                </span>
                                <span v-if="row.quota > 1">
                                    · <Users class="mr-1 inline size-3.5 text-ink-muted" stroke-width="1.75" aria-hidden="true" />Kuota {{ row.used_count }}/{{ row.quota }}
                                </span>
                            </p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <StatusPill :status="row.status" />
                            <Button
                                v-if="row.status !== 'used'"
                                type="button"
                                size="sm"
                                variant="destructive"
                                @click="remove(row)"
                            >
                                <Trash2 class="size-4" stroke-width="1.75" aria-hidden="true" />
                                Hapus
                            </Button>
                        </div>
                    </div>
                </div>
            </div>
        </Panel>
    </div>
</template>
