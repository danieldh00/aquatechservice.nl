<script setup lang="ts">
import { useForm } from '@inertiajs/vue3'
import UiButton from './ui/UiButton.vue'
import UiCard from './ui/UiCard.vue'
import UiField from './ui/UiField.vue'
import UiInput from './ui/UiInput.vue'

/** Takes MFA off for a colleague who lost the phone and the recovery codes. */
const props = defineProps<{ path: string }>()
const form = useForm({ own_password: '', code: '' })

function remove(): void {
  form.delete(props.path, {
    preserveScroll: true,
    onFinish: () => {
      form.reset()
    },
  })
}
</script>

<template>
  <form novalidate @submit.prevent="remove">
    <UiCard title="MFA">
      <p>
        Is deze gebruiker de telefoon én de herstelcodes kwijt? Zet MFA dan uit. Na het inloggen met
        het wachtwoord stelt de gebruiker het opnieuw in. Een gekoppeld Microsoft-account wordt
        ontkoppeld.
      </p>
      <UiField v-slot="field" label="Je eigen wachtwoord" :error="form.errors.own_password">
        <UiInput
          :id="field.id"
          v-model="form.own_password"
          type="password"
          autocomplete="current-password"
          :described-by="field.describedBy"
          :invalid="field.invalid"
        />
      </UiField>
      <UiField
        v-slot="field"
        label="Je eigen code uit de app of herstelcode"
        :error="form.errors.code"
      >
        <UiInput
          :id="field.id"
          v-model="form.code"
          autocomplete="one-time-code"
          :described-by="field.describedBy"
          :invalid="field.invalid"
        />
      </UiField>
      <UiButton type="submit" variant="danger" :busy="form.processing">MFA uitzetten</UiButton>
    </UiCard>
  </form>
</template>
