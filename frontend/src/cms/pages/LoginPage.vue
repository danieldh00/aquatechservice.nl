<script setup lang="ts">
import { computed } from 'vue'
import { Head, useForm, usePage } from '@inertiajs/vue3'
import type { CmsProps } from '../model'
import UiAlert from '../components/ui/UiAlert.vue'
import UiButton from '../components/ui/UiButton.vue'
import UiCard from '../components/ui/UiCard.vue'
import UiField from '../components/ui/UiField.vue'
import UiInput from '../components/ui/UiInput.vue'

const page = usePage<CmsProps>()
const sessionError = computed(() => page.props.errors.session)
const form = useForm({ email: '', password: '', remember: false })

function submit(): void {
  form.post('/login', {
    onFinish: () => {
      form.reset('password')
    },
  })
}
</script>

<template>
  <Head title="Inloggen" />
  <header class="topbar">
    <img class="brand-logo" src="/img/Logo-white.png" alt="AquaTech Service" />
  </header>
  <main class="login">
    <form novalidate @submit.prevent="submit">
      <UiCard>
        <h1>Inloggen</h1>
        <UiAlert v-if="sessionError" tone="warning">{{ sessionError }}</UiAlert>
        <UiField v-slot="field" label="E-mailadres" :error="form.errors.email">
          <UiInput
            :id="field.id"
            v-model="form.email"
            type="email"
            autocomplete="username"
            :described-by="field.describedBy"
            :invalid="field.invalid"
          />
        </UiField>
        <UiField v-slot="field" label="Wachtwoord" :error="form.errors.password">
          <UiInput
            :id="field.id"
            v-model="form.password"
            type="password"
            autocomplete="current-password"
            :described-by="field.describedBy"
            :invalid="field.invalid"
          />
        </UiField>
        <label class="remember">
          <input v-model="form.remember" type="checkbox" />
          Ingelogd blijven
        </label>
        <UiButton type="submit" variant="primary" :busy="form.processing">Inloggen</UiButton>
      </UiCard>
    </form>
  </main>
</template>

<style scoped>
.login {
  max-width: 432px;
  margin: 0 auto;
  padding: 72px 16px;
}

.remember {
  display: flex;
  align-items: center;
  gap: 8px;
  min-height: var(--target-min);
}
</style>
