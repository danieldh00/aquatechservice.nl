<script setup lang="ts">
import { Head, useForm, usePage } from '@inertiajs/vue3'
import type { CmsProps, Connection, FormField } from '../model'
import { showFirstError, valuesOf } from '../values'
import { useUnsavedGuard } from '../unsaved'
import FormSections from '../components/FormSections.vue'
import MicrosoftConnect from '../components/MicrosoftConnect.vue'
import UiAlert from '../components/ui/UiAlert.vue'
import UiButton from '../components/ui/UiButton.vue'
import UiCard from '../components/ui/UiCard.vue'
import UiField from '../components/ui/UiField.vue'
import UiInput from '../components/ui/UiInput.vue'
import UiPageHeader from '../components/ui/UiPageHeader.vue'

const props = defineProps<{
  savePath: string
  testPath: string
  canTest: boolean
  connection: Connection
  fields: FormField[]
}>()

const form = useForm(valuesOf(props.fields))
const test = useForm({ to: usePage<CmsProps>().props.user?.email ?? '' })
useUnsavedGuard(() => form.isDirty)

function save(): void {
  form.post(props.savePath, {
    preserveScroll: 'errors',
    onSuccess: () => {
      form.defaults(valuesOf(props.fields)).reset()
    },
    onError: showFirstError,
  })
}

/** Shows what the connection has saved, and leaves what the user is typing in the other fields. */
function showConnection(): void {
  const saved = valuesOf(props.fields.filter((field) => field.name.startsWith('graph_')))
  form.defaults(saved)
  Object.assign(form, saved)
}

function sendTest(): void {
  test.post(props.testPath, { preserveScroll: 'errors' })
}
</script>

<template>
  <Head title="Instellingen" />
  <UiPageHeader title="Instellingen">
    <template #actions>
      <UiButton variant="primary" :busy="form.processing" @click="save">Opslaan</UiButton>
    </template>
  </UiPageHeader>
  <UiAlert v-if="form.hasErrors" tone="error">Niet opgeslagen: kijk de rode meldingen na.</UiAlert>
  <UiAlert v-if="!canTest" tone="warning"
    >Microsoft 365 is nog niet gekoppeld. Aanvragen komen wel binnen onder Contactformulier, maar
    worden nog niet gemaild.</UiAlert
  >

  <MicrosoftConnect :connection="connection" :connected="canTest" @connected="showConnection" />
  <form class="stack" novalidate @submit.prevent="save">
    <FormSections
      :form="form"
      :fields="fields"
      :closed="['Microsoft 365 met een eigen app-registratie']"
    />
    <div><UiButton type="submit" variant="primary" :busy="form.processing">Opslaan</UiButton></div>
  </form>

  <form novalidate @submit.prevent="sendTest">
    <UiCard title="Koppeling testen">
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="Testmail naar"
        hint="Gebruikt de opgeslagen instellingen."
        :error="test.errors.to"
      >
        <UiInput
          :id="id"
          v-model="test.to"
          type="email"
          :described-by="describedBy"
          :invalid="invalid"
        />
      </UiField>
      <UiButton type="submit" :busy="test.processing" :disabled="!canTest"
        >Testmail sturen</UiButton
      >
    </UiCard>
  </form>
</template>
