<script setup lang="ts">
import UiField from './ui/UiField.vue'
import UiInput from './ui/UiInput.vue'

/** The own password and a code, before something that an open session alone may not do (App\Domains\Cms\OwnerCheck). */
defineProps<{ errors: { own_password?: string; code?: string } }>()
const password = defineModel<string>('password', { required: true })
const code = defineModel<string>('code', { required: true })
</script>

<template>
  <UiField v-slot="field" label="Je eigen wachtwoord" :error="errors.own_password" required>
    <UiInput
      :id="field.id"
      v-model="password"
      type="password"
      autocomplete="current-password"
      :described-by="field.describedBy"
      :invalid="field.invalid"
    />
  </UiField>
  <UiField
    v-slot="field"
    label="Je eigen code uit de app of herstelcode"
    :error="errors.code"
    required
  >
    <UiInput
      :id="field.id"
      v-model="code"
      autocomplete="one-time-code"
      :described-by="field.describedBy"
      :invalid="field.invalid"
    />
  </UiField>
</template>
