<script setup lang="ts">
import { Head, useForm, usePage } from '@inertiajs/vue3'
import type { CmsProps, Connection } from '../model'
import MicrosoftConnect from '../components/MicrosoftConnect.vue'
import UiAlert from '../components/ui/UiAlert.vue'
import UiButton from '../components/ui/UiButton.vue'
import UiCard from '../components/ui/UiCard.vue'
import UiField from '../components/ui/UiField.vue'
import UiInput from '../components/ui/UiInput.vue'
import UiPageHeader from '../components/ui/UiPageHeader.vue'

const props = defineProps<{ testPath: string; canTest: boolean; connection: Connection }>()
const test = useForm({ to: usePage<CmsProps>().props.user?.email ?? '' })

function sendTest(): void {
  test.post(props.testPath, { preserveScroll: 'errors' })
}
</script>

<template>
  <Head title="Microsoft 365 (mail)" />
  <UiPageHeader
    title="Microsoft 365 (mail)"
    subtitle="De site verstuurt mail uit een mailbox van je eigen Microsoft 365."
  />
  <MicrosoftConnect :connection="connection" :connected="canTest" />
  <UiCard title="Inloggen met Microsoft">
    <p>
      Alleen een account van jullie eigen Microsoft 365 dat een gebruiker zelf heeft gekoppeld onder
      Mijn profiel kan inloggen. Gastaccounts en onbekende accounts komen er niet in.
    </p>
    <UiAlert tone="warning"
      >Wie met Microsoft inlogt, krijgt van deze site geen extra code. Zorg daarom dat MFA in
      Microsoft 365 verplicht is voor alle accounts. De site kan dat niet zelf controleren.</UiAlert
    >
    <p>
      Controleren: open
      <a href="https://entra.microsoft.com/" target="_blank" rel="noopener noreferrer"
        >entra.microsoft.com</a
      >, ga naar Entra ID, Overview, Properties en kies Manage security defaults. Dit moet op
      Enabled staan. Gebruiken jullie Conditional Access, dan moet er een policy aan staan die MFA
      vraagt voor alle gebruikers en alle apps.
    </p>
  </UiCard>
  <form novalidate @submit.prevent="sendTest">
    <UiCard title="Testmail">
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="Testmail naar"
        :hint="
          !canTest
            ? 'Kan zodra Microsoft 365 is gekoppeld.'
            : connection.waiting
              ? 'Gaat nog via de oude koppeling, tot de nieuwe actief is.'
              : undefined
        "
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
