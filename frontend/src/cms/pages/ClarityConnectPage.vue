<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3'
import { askDelete } from '../components/ui/ask-confirm'
import UiAlert from '../components/ui/UiAlert.vue'
import UiButton from '../components/ui/UiButton.vue'
import UiCard from '../components/ui/UiCard.vue'
import UiField from '../components/ui/UiField.vue'
import UiInput from '../components/ui/UiInput.vue'
import UiPageHeader from '../components/ui/UiPageHeader.vue'

/** Takes the token with which the website reads the figures of Microsoft Clarity. */
const props = defineProps<{
  path: string
  figuresPath: string
  measuringPath: string
  connected: boolean
  /** Whether Clarity measures the site at all. */
  measures: boolean
}>()

const form = useForm({ token: '' })

function save(): void {
  form.post(props.path, {
    preserveScroll: true,
    onSuccess: () => {
      form.reset()
    },
  })
}

async function remove(): Promise<void> {
  if (await askDelete('Koppeling')) router.delete(props.path)
}
</script>

<template>
  <Head title="Microsoft Clarity" />
  <UiPageHeader
    title="Microsoft Clarity"
    subtitle="Toont in het beheer waar bezoekers vastlopen. De website haalt elke nacht de cijfers op."
  />
  <UiAlert v-if="connected" tone="success"
    >Gekoppeld. <Link :href="figuresPath">Bekijk de cijfers</Link></UiAlert
  >
  <UiAlert v-if="!measures" tone="warning"
    >Clarity meet de website nog niet. Vul eerst het project-ID in bij
    <Link :href="measuringPath">Statistieken</Link>.</UiAlert
  >
  <UiCard title="Token van Clarity">
    <p>
      Open je project in
      <a href="https://clarity.microsoft.com/projects" target="_blank" rel="noopener noreferrer"
        >Clarity</a
      >
      en ga naar Settings, Data Export, Generate new API token. Geef het een naam zonder spaties,
      bijvoorbeeld website-beheer. Alleen een beheerder van het project kan dit.
    </p>
    <form novalidate @submit.prevent="save">
      <UiField
        v-slot="field"
        label="Token"
        :hint="
          connected
            ? 'Er is een token opgeslagen, versleuteld. Een nieuw token komt ervoor in de plaats.'
            : 'Wordt versleuteld bewaard en is hier niet meer te lezen.'
        "
        :error="form.errors.token"
      >
        <UiInput
          :id="field.id"
          v-model="form.token"
          type="password"
          autocomplete="off"
          :described-by="field.describedBy"
          :invalid="field.invalid"
        />
      </UiField>
      <UiButton type="submit" variant="primary" :busy="form.processing" :disabled="!form.token"
        >Koppelen</UiButton
      >
    </form>
    <p class="hint">Elke poging telt mee voor de tien keer per dag dat Clarity cijfers geeft.</p>
  </UiCard>
  <UiButton v-if="connected" class="remove" variant="danger" @click="remove"
    >Koppeling verwijderen</UiButton
  >
</template>

<style scoped>
.remove {
  align-self: flex-end;
  justify-self: end;
}
</style>
