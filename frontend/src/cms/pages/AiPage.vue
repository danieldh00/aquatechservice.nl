<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3'
import type { FormField } from '../model'
import { showFirstError, valuesOf } from '../values'
import { useUnsavedGuard } from '../unsaved'
import { askDelete } from '../components/ui/ask-confirm'
import FormSections from '../components/FormSections.vue'
import UiAlert from '../components/ui/UiAlert.vue'
import UiButton from '../components/ui/UiButton.vue'
import UiCard from '../components/ui/UiCard.vue'
import UiPageHeader from '../components/ui/UiPageHeader.vue'

const props = defineProps<{ path: string; hasKey: boolean; fields: FormField[] }>()

const form = useForm(valuesOf(props.fields))
const test = useForm<{ test?: string }>({})
useUnsavedGuard(() => form.isDirty)

function save(): void {
  form.post(props.path, {
    preserveScroll: 'errors',
    onSuccess: () => {
      form.defaults(valuesOf(props.fields)).reset()
    },
    onError: showFirstError,
  })
}

async function removeKey(): Promise<void> {
  if (await askDelete('Sleutel')) router.delete(props.path)
}
</script>

<template>
  <Head title="AI-voorstellen" />
  <UiPageHeader
    title="AI-voorstellen"
    subtitle="Claude schrijft op verzoek een voorstel bij de SEO-tips van een pagina."
  />
  <UiCard title="Wat er gebeurt">
    <p>
      Alleen als je op de knop drukt, gaat de tekst van die ene pagina naar Anthropic, voor een
      alt-tekst met de foto erbij. Aanvragen van bezoekers gaan er nooit heen. Een voorstel wijzigt
      niets: je vult het zelf in en slaat het op. Je betaalt Anthropic per voorstel; er gaan er
      hooguit 100 per dag uit.
    </p>
  </UiCard>
  <form class="stack" novalidate @submit.prevent="save">
    <UiAlert :tone="hasKey ? 'success' : 'info'">{{
      hasKey
        ? 'Er is een sleutel opgeslagen, versleuteld. Hij is hier niet meer te lezen.'
        : 'Er is nog geen sleutel opgeslagen.'
    }}</UiAlert>
    <FormSections :form="form" :fields="fields" flat />
    <UiAlert v-if="test.errors.test" tone="error">{{ test.errors.test }}</UiAlert>
    <div class="actions">
      <UiButton v-if="hasKey" variant="danger" @click="removeKey">Sleutel verwijderen</UiButton>
      <UiButton
        :disabled="!hasKey || form.isDirty"
        :busy="test.processing"
        @click="test.post(`${path}/test`, { preserveScroll: true })"
        >Opgeslagen sleutel testen</UiButton
      >
      <UiButton type="submit" variant="primary" :busy="form.processing">Opslaan</UiButton>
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
</style>
