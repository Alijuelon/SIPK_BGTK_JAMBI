<script setup lang="ts">
import { Form, Head, usePage } from '@inertiajs/vue3';
import { Ticket } from '@lucide/vue';
import { computed } from 'vue';
import FormField from '@/components/FormField.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

const props = defineProps<{ activity: { id: number; title: string } }>();

const page = usePage();
const errors = computed(() => (page.props.errors as Record<string, string | undefined>) ?? {});

defineOptions({ layout: { title: 'Kode Undangan', description: 'Masukkan kode undangan dari panitia' } });
</script>

<template>
    <Head title="Kode Undangan" />

    <div class="mx-auto max-w-xl space-y-3">
        <div class="panel-surface p-4">
            <h1 class="flex items-center gap-2 text-card-title text-ink">
                <Ticket class="size-4 shrink-0 text-ink-muted" stroke-width="1.75" aria-hidden="true" />
                Kegiatan Tertutup — {{ props.activity.title }}
            </h1>
            <p class="mt-1 text-body text-ink-secondary">
                Pendaftaran kegiatan ini hanya untuk peserta yang diundang. Masukkan kode undangan yang diberikan panitia.
            </p>

            <Form
                :action="`/kegiatan/${props.activity.id}/kode-undangan`"
                method="post"
                class="mt-4 space-y-3"
                v-slot="{ processing }"
            >
                <FormField label="Kode undangan" for-id="invitation-code" :error="errors.code">
                    <Input id="invitation-code" name="code" required placeholder="Kode dari panitia" :icon="Ticket" />
                    <InputError :message="errors.code" />
                </FormField>

                <Button type="submit" :disabled="processing">
                    <Ticket class="size-4" stroke-width="1.75" aria-hidden="true" />
                    {{ processing ? 'Memeriksa...' : 'Gunakan Kode' }}
                </Button>
            </Form>
        </div>
    </div>
</template>
