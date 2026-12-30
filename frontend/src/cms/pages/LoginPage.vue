<script setup lang="ts">
import { computed, ref } from 'vue'
import { Head, Link, useForm, usePage } from '@inertiajs/vue3'
import type { CmsProps } from '../model'
import UiAlert from '../components/ui/UiAlert.vue'
import UiButton from '../components/ui/UiButton.vue'
import UiField from '../components/ui/UiField.vue'
import UiInput from '../components/ui/UiInput.vue'

/** Signing in takes two steps: the password, and then the code of the authenticator app. */
defineProps<{
  step: 'password' | 'code'
  /** Whether signing in with Microsoft works. */
  microsoft: boolean
}>()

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
  <div class="login">
    <header class="login__photo">
      <img src="/img/Logo-white.png" alt="AquaTech Service" width="321" height="66" />
    </header>
    <main class="login__main">
      <form v-if="step === 'code'" class="login__form" novalidate @submit.prevent="submitCode">
        <h1>{{ recovery ? 'Herstelcode invullen' : 'Code invullen' }}</h1>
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
            class="code"
            autofocus
            :inputmode="recovery ? 'text' : 'numeric'"
            :autocomplete="recovery ? 'off' : 'one-time-code'"
            :described-by="field.describedBy"
            :invalid="field.invalid"
          />
        </UiField>
        <UiButton type="submit" variant="primary" :busy="codeForm.processing">Inloggen</UiButton>
        <UiButton @click="toggleRecovery">{{
          recovery ? 'Code uit de app gebruiken' : 'Herstelcode gebruiken'
        }}</UiButton>
        <Link class="back" href="/login">Terug naar inloggen</Link>
      </form>
      <form v-else class="login__form" novalidate @submit.prevent="submit">
        <h1>Inloggen</h1>
        <UiAlert v-if="sessionError" tone="warning">{{ sessionError }}</UiAlert>
        <template v-if="microsoft">
          <a class="microsoft" href="/login/microsoft">
            <svg viewBox="0 0 21 21" width="20" height="20" aria-hidden="true">
              <path fill="#f25022" d="M0 0h10v10H0z" />
              <path fill="#7fba00" d="M11 0h10v10H11z" />
              <path fill="#00a4ef" d="M0 11h10v10H0z" />
              <path fill="#ffb900" d="M11 11h10v10H11z" />
            </svg>
            Inloggen met Microsoft
          </a>
          <p class="or"><span>of met je wachtwoord</span></p>
        </template>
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
      </form>
    </main>
  </div>
</template>

<style scoped>
/* The photo of the site with the logo on it: a band above the form, and half of a wide screen. */
.login {
  display: grid;
  grid-template-rows: auto 1fr;
  min-height: 100vh;
  min-height: 100dvh;
  background: var(--color-surface);
}

.login__photo {
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 44px 24px 68px;
  background:
    linear-gradient(rgb(23 47 94 / 0.72), rgb(23 47 94 / 0.5)),
    url('../styles/login.webp') center / cover var(--at-navy);
}

.login__photo img {
  width: min(250px, 80%);
  height: auto;
}

.login__main {
  margin-top: -24px;
  padding: 32px 24px 40px;
  border-radius: 24px 24px 0 0;
  background: var(--color-surface);
}

.login__form {
  display: flex;
  flex-direction: column;
  gap: 16px;
  width: 100%;
  max-width: 380px;
  margin: 0 auto;
}

.login__form > * {
  margin-block: 0;
}

.login__form > h1 {
  margin-bottom: 4px;
}

/* Larger than in the admin: easy to hit, and from 16px an iPhone does not zoom in on a field. */
.login__form :deep(.ui-input),
.login__form > .ui-button,
.microsoft {
  min-height: 48px;
  border-radius: var(--radius-sm);
  font-size: 16px;
}

.login__form :deep(.ui-input) {
  border-color: var(--color-border-strong);
}

.login__form :deep(.ui-input[aria-invalid='true']) {
  border-color: var(--color-danger);
}

.login__form > .ui-button,
.microsoft {
  font-weight: 600;
}

.login__form :deep(.ui-input.code) {
  font-size: 22px;
  font-variant-numeric: tabular-nums;
  letter-spacing: 0.16em;
  text-align: center;
}

.microsoft {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 12px;
  padding: 7px 12px;
  background: var(--at-navy);
  color: var(--color-inverse-text);
  text-decoration: none;
}

.microsoft:hover {
  background: color-mix(in srgb, var(--at-navy) 88%, white);
}

.or {
  display: flex;
  align-items: center;
  gap: 12px;
  color: var(--color-text-muted);
  font-size: 14px;
}

.or::before,
.or::after {
  flex: 1;
  height: 1px;
  background: var(--color-border);
  content: '';
}

.back {
  align-self: center;
  padding: 10px;
}

.remember {
  display: flex;
  align-items: center;
  gap: 10px;
  min-height: var(--target-min);
}

.remember input {
  width: 20px;
  height: 20px;
  margin: 0;
  accent-color: var(--at-green);
}

@media (width >= 900px) {
  .login {
    grid-template-rows: none;
    grid-template-columns: 1fr 1fr;
  }

  .login__photo {
    padding: 48px;
  }

  .login__photo img {
    width: min(320px, 80%);
  }

  .login__main {
    display: grid;
    align-items: center;
    margin-top: 0;
    padding: 48px;
    border-radius: 0;
  }
}
</style>
