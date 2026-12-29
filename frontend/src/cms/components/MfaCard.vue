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

    <form v-else-if="setup" class="setup" novalidate @submit.prevent="finish">
      <img class="qr" :src="setup.qr" alt="QR-code voor je authenticator-app" />
      <ol class="steps">
        <li>Open een authenticator-app op je telefoon, zoals Microsoft Authenticator.</li>
        <li>
          Voeg een account toe en scan de QR-code. Lukt scannen niet, of heb je dit scherm op
          dezelfde telefoon open? Vul dan deze sleutel in:
          <code class="key">{{ key }}</code>
        </li>
        <li>
          <UiField v-slot="field" label="Code uit de app" :error="confirm.errors.code">
            <UiInput
              :id="field.id"
              v-model="confirm.code"
              class="code"
              inputmode="numeric"
              autocomplete="one-time-code"
              :described-by="field.describedBy"
              :invalid="field.invalid"
            />
          </UiField>
        </li>
      </ol>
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

.setup {
  display: grid;
  gap: 20px;
}

.qr {
  justify-self: center;
  width: 216px;
  height: 216px;
  padding: 8px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-md);
}

.steps {
  display: grid;
  gap: 14px;
  margin: 0;
  padding: 0;
  list-style: none;
  counter-reset: step;
}

.steps > li {
  position: relative;
  min-height: 28px;
  padding: 2px 0 0 40px;
  counter-increment: step;
}

.steps > li::before {
  position: absolute;
  top: 0;
  left: 0;
  display: grid;
  place-items: center;
  width: 28px;
  height: 28px;
  border-radius: 50%;
  background: var(--at-navy);
  color: var(--color-inverse-text);
  font-size: 14px;
  font-weight: 700;
  content: counter(step);
}

.key {
  display: block;
  margin-top: 8px;
  padding: 10px 12px;
  border-radius: var(--radius-sm);
  background: var(--color-bg);
  font-size: 15px;
  overflow-wrap: break-word;
  user-select: all;
}

.setup :deep(.ui-input.code) {
  max-width: 220px;
  min-height: 48px;
  font-size: 22px;
  font-variant-numeric: tabular-nums;
  letter-spacing: 0.16em;
  text-align: center;
}

.codes {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(130px, 1fr));
  gap: 8px;
  padding: 0;
  list-style: none;
}

.codes > li {
  padding: 10px;
  border-radius: var(--radius-sm);
  background: var(--color-bg);
  font-size: 16px;
  text-align: center;
  user-select: all;
}

@media (width >= 700px) {
  .setup {
    grid-template-columns: auto minmax(0, 480px);
    gap: 20px 32px;
  }

  .setup > .buttons {
    grid-column: 2;
    padding-left: 40px;
  }
}

@media (width < 600px) {
  .buttons > .ui-button {
    flex: 1 1 100%;
    min-height: 48px;
  }
}
</style>
