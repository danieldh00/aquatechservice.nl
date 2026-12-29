<script setup lang="ts">
import { Head, useForm, usePage } from '@inertiajs/vue3'
import type { CmsProps, Connection } from '../model'
import MicrosoftConnect from '../components/MicrosoftConnect.vue'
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
  <form novalidate @submit.prevent="sendTest">
    <UiCard title="Testmail">
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="Testmail naar"
        :hint="canTest ? undefined : 'Kan zodra Microsoft 365 is gekoppeld.'"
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
