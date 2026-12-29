<script setup lang="ts">
import { computed, ref } from 'vue'
import { Head, Link, useForm, usePage } from '@inertiajs/vue3'
import type { CmsProps } from '../model'
import UiAlert from '../components/ui/UiAlert.vue'
import UiButton from '../components/ui/UiButton.vue'
import UiCard from '../components/ui/UiCard.vue'
import UiField from '../components/ui/UiField.vue'
import UiInput from '../components/ui/UiInput.vue'

/** Signing in takes two steps: the password, and then the code of the authenticator app. */
defineProps<{ step: 'password' | 'code' }>()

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

const codeForm = useForm({ code: '' })
const recovery = ref(false)

function submitCode(): void {
  codeForm.post('/login/code', {
    onFinish: () => {
      codeForm.reset()
    },
  })
}

function toggleRecovery(): void {
  recovery.value = !recovery.value
  codeForm.reset().clearErrors()
}
</script>

<template>
  <Head title="Inloggen" />
  <header class="topbar">
    <img class="brand-logo" src="/img/Logo-white.png" alt="AquaTech Service" />
  </header>
  <main class="login">
    <form v-if="step === 'code'" novalidate @submit.prevent="submitCode">
      <UiCard>
        <h1>Code invullen</h1>
        <UiAlert v-if="sessionError" tone="warning">{{ sessionError }}</UiAlert>
        <UiField
          v-slot="field"
          :label="recovery ? 'Herstelcode' : 'Code uit je authenticator-app'"
          :hint="
            recovery
              ? 'Een van de codes die je bij het instellen hebt bewaard. Elke code werkt één keer.'
              : undefined
          "
          :error="codeForm.errors.code"
        >
          <UiInput
            :id="field.id"
            :key="String(recovery)"
            v-model="codeForm.code"
            autofocus
            :inputmode="recovery ? 'text' : 'numeric'"
            :autocomplete="recovery ? 'off' : 'one-time-code'"
            :described-by="field.describedBy"
            :invalid="field.invalid"
          />
        </UiField>
        <UiButton type="submit" variant="primary" :busy="codeForm.processing">Inloggen</UiButton>
        <div class="other">
          <UiButton variant="ghost" @click="toggleRecovery">{{
            recovery ? 'Code uit de app gebruiken' : 'Herstelcode gebruiken'
          }}</UiButton>
          <Link href="/login">Terug</Link>
        </div>
      </UiCard>
    </form>
    <form v-else novalidate @submit.prevent="submit">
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

.other {
  display: flex;
  align-items: center;
  justify-content: space-between;
}

.remember {
  display: flex;
  align-items: center;
  gap: 8px;
  min-height: var(--target-min);
}
</style>
