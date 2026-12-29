<script setup lang="ts">
import { computed, ref } from 'vue'
import { router, useForm } from '@inertiajs/vue3'
import type { MfaState } from '../model'
import UiAlert from './ui/UiAlert.vue'
import UiButton from './ui/UiButton.vue'
import UiCard from './ui/UiCard.vue'
import UiField from './ui/UiField.vue'
import UiInput from './ui/UiInput.vue'

/** MFA under Mijn profiel: set it up with a QR code, keep the recovery codes, or change to another phone. */
const props = defineProps<MfaState>()
const PATH = '/profiel/mfa'

const start = useForm({ current_password: '', code: '' })
const confirm = useForm({ code: '' })
const copied = ref('')
const key = computed(() => props.setup?.key.match(/.{1,4}/g)?.join(' ') ?? '')

function begin(path: string): void {
  start.post(path, {
    onFinish: () => {
      start.reset()
    },
  })
}

function finish(): void {
  confirm.post(`${PATH}/bevestigen`, {
    onFinish: () => {
      confirm.reset()
    },
  })
}

async function copy(): Promise<void> {
  try {
    await navigator.clipboard.writeText((props.codes ?? []).join('\n'))
    copied.value = 'Gekopieerd.'
  } catch {
    copied.value = 'Kopiëren lukte niet. Selecteer de codes zelf.'
  }
}
</script>

<template>
  <UiCard title="MFA">
    <template v-if="codes">
      <UiAlert tone="warning"
        >Bewaar deze herstelcodes nu, bijvoorbeeld in je wachtwoordmanager. Je ziet ze maar één
        keer.</UiAlert
      >
      <p>
        Ben je je telefoon kwijt, dan log je in met een van deze codes. Elke code werkt één keer.
      </p>
      <ul class="codes" aria-label="Herstelcodes">
        <li v-for="code in codes" :key="code">
          <code>{{ code }}</code>
        </li>
      </ul>
      <div class="buttons">
        <UiButton @click="copy">Kopiëren</UiButton>
        <UiButton variant="primary" @click="router.visit('/dashboard', { replace: true })"
          >Ik heb ze bewaard</UiButton
        >
        <span role="status">{{ copied }}</span>
      </div>
    </template>

    <form v-else-if="setup" class="stack" novalidate @submit.prevent="finish">
      <p>
        Scan de QR-code met een authenticator-app, zoals Microsoft Authenticator, en vul de code in
        die de app toont.
      </p>
      <img class="qr" :src="setup.qr" alt="QR-code voor je authenticator-app" />
      <p>
        Lukt scannen niet? Vul deze sleutel in de app in: <code class="key">{{ key }}</code>
      </p>
      <UiField v-slot="field" label="Code uit de app" :error="confirm.errors.code">
        <UiInput
          :id="field.id"
          v-model="confirm.code"
          inputmode="numeric"
          autocomplete="one-time-code"
          :described-by="field.describedBy"
          :invalid="field.invalid"
        />
      </UiField>
      <div class="buttons">
        <UiButton type="submit" variant="primary" :busy="confirm.processing">Bevestigen</UiButton>
        <UiButton @click="router.delete(PATH)">Annuleren</UiButton>
      </div>
    </form>

    <form v-else class="stack" novalidate @submit.prevent="begin(PATH)">
      <template v-if="enabled">
        <UiAlert :tone="recoveryLeft < 3 ? 'warning' : 'success'"
          >MFA staat aan. Je hebt nog {{ recoveryLeft }}
          {{ recoveryLeft === 1 ? 'herstelcode' : 'herstelcodes' }}.</UiAlert
        >
        <p>
          Nieuwe telefoon of nieuwe herstelcodes? Vul je wachtwoord en een code in. De oude app en
          codes werken daarna niet meer.
        </p>
      </template>
      <UiAlert v-else tone="warning"
        >MFA is verplicht. Stel het in om verder te gaan in het beheer. Je hebt een
        authenticator-app op je telefoon nodig.</UiAlert
      >
      <UiField v-slot="field" label="Huidig wachtwoord" :error="start.errors.current_password">
        <UiInput
          :id="field.id"
          v-model="start.current_password"
          type="password"
          autocomplete="current-password"
          :described-by="field.describedBy"
          :invalid="field.invalid"
        />
      </UiField>
      <UiField
        v-if="enabled"
        v-slot="field"
        label="Code uit de app of herstelcode"
        :error="start.errors.code"
      >
        <UiInput
          :id="field.id"
          v-model="start.code"
          autocomplete="one-time-code"
          :described-by="field.describedBy"
          :invalid="field.invalid"
        />
      </UiField>
      <div class="buttons">
        <UiButton type="submit" variant="primary" :busy="start.processing">{{
          enabled ? 'Andere telefoon instellen' : 'MFA instellen'
        }}</UiButton>
        <UiButton v-if="enabled" :disabled="start.processing" @click="begin(`${PATH}/codes`)"
          >Nieuwe herstelcodes</UiButton
        >
      </div>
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

.buttons {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
}

.qr {
  width: 200px;
  height: 200px;
}

.key {
  overflow-wrap: anywhere;
  user-select: all;
}

.codes {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(140px, 1fr));
  gap: 8px;
  padding: 0;
  list-style: none;
}
</style>
