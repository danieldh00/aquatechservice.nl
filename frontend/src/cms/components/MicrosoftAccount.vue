<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3'
import UiAlert from './ui/UiAlert.vue'
import UiButton from './ui/UiButton.vue'
import UiCard from './ui/UiCard.vue'
import UiField from './ui/UiField.vue'
import UiInput from './ui/UiInput.vue'

/** Links a Microsoft account to the user under Mijn profiel, to sign in with it. */
defineProps<{ ready: boolean; name: string | null }>()
const PATH = '/profiel/microsoft'
const form = useForm({ current_password: '', code: '' })

function link(): void {
  form.post(PATH, {
    onFinish: () => {
      form.reset()
    },
  })
}
</script>

<template>
  <UiCard title="Inloggen met Microsoft">
    <template v-if="name">
      <UiAlert tone="success">Gekoppeld aan {{ name }}.</UiAlert>
      <p>Je wachtwoord met een code blijft ook werken, voor als Microsoft een storing heeft.</p>
      <UiButton @click="router.delete(PATH, { preserveScroll: true })">Ontkoppelen</UiButton>
    </template>
    <p v-else-if="!ready">
      Dit kan zodra Microsoft 365 opnieuw is gekoppeld onder Instellingen, Microsoft 365.
    </p>
    <form v-else class="stack" novalidate @submit.prevent="link">
      <p>
        Koppel je account van Microsoft 365. Daarna log je daarmee in, zonder wachtwoord van deze
        site. Het adres mag anders zijn dan je adres hier.
      </p>
      <UiField v-slot="field" label="Huidig wachtwoord" :error="form.errors.current_password">
        <UiInput
          :id="field.id"
          v-model="form.current_password"
          type="password"
          autocomplete="current-password"
          :described-by="field.describedBy"
          :invalid="field.invalid"
        />
      </UiField>
      <UiField v-slot="field" label="Code uit de app of herstelcode" :error="form.errors.code">
        <UiInput
          :id="field.id"
          v-model="form.code"
          autocomplete="one-time-code"
          :described-by="field.describedBy"
          :invalid="field.invalid"
        />
      </UiField>
      <UiButton type="submit" variant="primary" :busy="form.processing">Koppelen</UiButton>
    </form>
  </UiCard>
</template>

<style scoped>
.stack {
  display: flex;
  flex-direction: column;
  gap: 14px;
}

.stack > p {
  margin: 0;
}

.stack > .ui-button {
  align-self: flex-start;
}
</style>
