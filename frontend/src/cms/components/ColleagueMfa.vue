<script setup lang="ts">
import { useForm } from '@inertiajs/vue3'
import OwnerCheck from './OwnerCheck.vue'
import UiButton from './ui/UiButton.vue'
import UiCard from './ui/UiCard.vue'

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
      <OwnerCheck
        v-model:password="form.own_password"
        v-model:code="form.code"
        :errors="form.errors"
      />
      <UiButton type="submit" variant="danger" :busy="form.processing">MFA uitzetten</UiButton>
    </UiCard>
  </form>
</template>
