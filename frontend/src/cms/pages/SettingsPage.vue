<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3'
import type { FormField } from '../model'
import { showFirstError, valuesOf } from '../values'
import { useUnsavedGuard } from '../unsaved'
import FormSections from '../components/FormSections.vue'
import UiAlert from '../components/ui/UiAlert.vue'
import UiButton from '../components/ui/UiButton.vue'
import UiPageHeader from '../components/ui/UiPageHeader.vue'

/** One screen of settings; which fields it has comes from Laravel. */
const props = defineProps<{
  title: string
  subtitle: string
  savePath: string
  /** Where to connect Microsoft 365, on a screen that needs it while it is not connected. */
  connectPath: string | null
  fields: FormField[]
}>()

const form = useForm(valuesOf(props.fields))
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
</script>

<template>
  <Head :title="title" />
  <UiPageHeader :title="title" :subtitle="subtitle" />
  <UiAlert v-if="connectPath" tone="warning"
    >Microsoft 365 is nog niet gekoppeld. Aanvragen komen wel binnen onder Contactformulier, maar
    worden nog niet gemaild. <Link :href="connectPath">Nu koppelen</Link></UiAlert
  >
  <form class="stack" novalidate @submit.prevent="save">
    <FormSections :form="form" :fields="fields" flat />
    <UiAlert v-if="form.hasErrors" tone="error"
      >Niet opgeslagen: kijk de rode meldingen na.</UiAlert
    >
    <div class="actions">
      <UiButton type="submit" variant="primary" :busy="form.processing">Opslaan</UiButton>
    </div>
  </form>
</template>

<style scoped>
.actions {
  display: flex;
  justify-content: flex-end;
}
</style>
