<script setup lang="ts">
import { computed, reactive } from 'vue'
import { Head, router, useForm } from '@inertiajs/vue3'
import type { FormField } from '../model'
import { showFirstError } from '../values'
import { useUnsavedGuard } from '../unsaved'
import { askDelete } from '../components/ui/ask-confirm'
import FormSections from '../components/FormSections.vue'
import OwnerCheck from '../components/OwnerCheck.vue'
import UiAlert from '../components/ui/UiAlert.vue'
import UiButton from '../components/ui/UiButton.vue'
import UiCard from '../components/ui/UiCard.vue'
import UiPageHeader from '../components/ui/UiPageHeader.vue'

/** The connection with the AquaTech Hub, where the staff handle the requests. It is tried before it is saved. */
const props = defineProps<{
  path: string
  isOn: boolean
  /** '' when it is off. */
  address: string
  /** Requests that have been waiting for the Hub for more than an hour. */
  late: number
}>()

const field = (name: string, label: string, type: 'text' | 'password'): FormField => ({
  name,
  label,
  type,
  section: '',
  hint: null,
  required: true,
  options: [],
  value: '',
  locked: false,
})
const fields = [field('hub_address', 'Adres', 'text'), field('hub_token', 'Token', 'password')]
const form = useForm<Record<string, string | File | null>>({
  hub_address: props.address,
  hub_token: '',
})
const owner = reactive({ own_password: '', code: '' })
const errors = computed(() => form.errors as Partial<Record<string, string>>)
useUnsavedGuard(() => form.isDirty)

function save(): void {
  form
    .transform((data) => ({ ...data, ...owner }))
    .post(props.path, {
      preserveScroll: 'errors',
      onSuccess: () => {
        form.defaults({ hub_address: form.hub_address, hub_token: '' })
        form.reset()
      },
      onError: showFirstError,
      onFinish: () => {
        Object.assign(owner, { own_password: '', code: '' })
      },
    })
}

async function turnOff(): Promise<void> {
  if (await askDelete('Koppeling')) router.delete(props.path)
}
</script>

<template>
  <Head title="AquaTech Hub" />
  <UiPageHeader
    title="AquaTech Hub"
    subtitle="Aanvragen van bezoekers komen ook in de Hub, bij Aanvragen > Aquatechservice. De bezoekcijfers staan daar bij Websitecijfers."
  />
  <UiAlert :tone="isOn ? 'success' : 'info'">{{
    isOn ? 'De koppeling staat aan.' : 'De koppeling staat uit.'
  }}</UiAlert>
  <UiAlert v-if="late > 0" tone="warning">{{
    late === 1
      ? '1 aanvraag wacht al meer dan een uur op de Hub. De website blijft het proberen.'
      : `${String(late)} aanvragen wachten al meer dan een uur op de Hub. De website blijft het proberen.`
  }}</UiAlert>
  <UiCard title="Zo koppel je de Hub">
    <ol>
      <li>Open in de Hub Beheer &gt; Koppelingen &gt; Websites.</li>
      <li>Klik bij Aquatechservice op Token aanmaken.</li>
      <li>Kopieer het adres en het token hierheen.</li>
    </ol>
    <p>
      Bij opslaan wordt de koppeling eerst geprobeerd. Is de Hub later even weg, dan bewaart de
      website de aanvragen en stuurt ze daarna alsnog door. De mail over een aanvraag blijft komen.
    </p>
  </UiCard>
  <form class="stack" novalidate @submit.prevent="save">
    <FormSections :form="form" :fields="fields" flat />
    <UiCard title="Ter controle">
      <p>Wie de aanvragen nu krijgt, ontvangt een mail over een nieuwe koppeling.</p>
      <OwnerCheck
        v-model:password="owner.own_password"
        v-model:code="owner.code"
        :errors="errors"
      />
    </UiCard>
    <UiAlert v-if="errors.test" tone="error">{{ errors.test }}</UiAlert>
    <div class="actions">
      <UiButton v-if="isOn" variant="danger" @click="turnOff">Uitzetten</UiButton>
      <UiButton type="submit" variant="primary" :busy="form.processing"
        >Proberen en opslaan</UiButton
      >
    </div>
  </form>
</template>

<style scoped>
.actions {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
  justify-content: flex-end;
}

ol {
  padding-left: 20px;
}
</style>
