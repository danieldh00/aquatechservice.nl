<script setup lang="ts">
import { Head, useForm, usePage } from '@inertiajs/vue3'
import type { CmsProps } from '../model'
import UiButton from '../components/ui/UiButton.vue'
import UiCard from '../components/ui/UiCard.vue'
import UiField from '../components/ui/UiField.vue'
import UiInput from '../components/ui/UiInput.vue'
import UiPageHeader from '../components/ui/UiPageHeader.vue'

const user = usePage<CmsProps>().props.user
const form = useForm({
  name: user?.name ?? '',
  email: user?.email ?? '',
  password: '',
  password_confirmation: '',
  current_password: '',
})

const fields = [
  { name: 'name', label: 'Naam', type: 'text', autocomplete: 'name', hint: undefined },
  { name: 'email', label: 'E-mailadres', type: 'email', autocomplete: 'email', hint: undefined },
  {
    name: 'password',
    label: 'Nieuw wachtwoord',
    type: 'password',
    autocomplete: 'new-password',
    hint: 'Minstens 12 tekens. Laat leeg om je wachtwoord te houden.',
  },
  {
    name: 'password_confirmation',
    label: 'Nieuw wachtwoord herhalen',
    type: 'password',
    autocomplete: 'new-password',
    hint: undefined,
  },
  {
    name: 'current_password',
    label: 'Huidig wachtwoord',
    type: 'password',
    autocomplete: 'current-password',
    hint: 'Nodig om iets te wijzigen.',
  },
] as const

function save(): void {
  form.post('/profiel', {
    onFinish: () => {
      form.reset('password', 'password_confirmation', 'current_password')
    },
  })
}
</script>

<template>
  <Head title="Mijn profiel" />
  <UiPageHeader title="Mijn profiel" />
  <form class="account-form" novalidate @submit.prevent="save">
    <UiCard>
      <UiField
        v-for="field in fields"
        :key="field.name"
        v-slot="{ id, describedBy, invalid }"
        :label="field.label"
        :hint="field.hint"
        :error="form.errors[field.name]"
      >
        <UiInput
          :id="id"
          v-model="form[field.name]"
          :type="field.type"
          :autocomplete="field.autocomplete"
          :described-by="describedBy"
          :invalid="invalid"
        />
      </UiField>
      <UiButton type="submit" variant="primary" :busy="form.processing">Opslaan</UiButton>
    </UiCard>
  </form>
</template>

<style scoped>
.account-form {
  max-width: 480px;
}
</style>
