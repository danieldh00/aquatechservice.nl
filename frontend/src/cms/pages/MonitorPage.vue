<script setup lang="ts">
import { ref } from 'vue'
import { Head, router, useHttp } from '@inertiajs/vue3'
import { askConfirm, askDelete } from '../components/ui/ask-confirm'
import UiAlert from '../components/ui/UiAlert.vue'
import UiButton from '../components/ui/UiButton.vue'
import UiCard from '../components/ui/UiCard.vue'
import UiPageHeader from '../components/ui/UiPageHeader.vue'

/** Makes the token with which the status monitor of the owner asks how the site is doing. */
const props = defineProps<{ path: string; exists: boolean; address: string }>()

const ask = useHttp<Record<string, never>, { token: string }>({})
const token = ref('')
const message = ref('')
const failed = ref(false)

async function make(): Promise<void> {
  if (
    props.exists &&
    !(await askConfirm({
      title: 'Token vervangen',
      text: 'Het oude token werkt daarna meteen niet meer. Vul het nieuwe direct in bij de statusmonitor, anders meldt die een storing.',
      confirm: 'Vervangen',
    }))
  )
    return
  message.value = ''
  failed.value = false
  try {
    token.value = (await ask.post(props.path)).token
    router.reload({ only: ['exists'] })
  } catch {
    failed.value = true
  }
}

async function copy(): Promise<void> {
  try {
    await navigator.clipboard.writeText(token.value)
    message.value = 'Gekopieerd.'
  } catch {
    message.value = 'Kopiëren lukte niet. Selecteer het token zelf.'
  }
}

async function remove(): Promise<void> {
  if (!(await askDelete('Token'))) return
  token.value = ''
  router.delete(props.path)
}
</script>

<template>
  <Head title="Statusmonitor" />
  <UiPageHeader
    title="Statusmonitor"
    subtitle="Laat je dashboard elk kwartier kijken of deze website goed werkt."
  />
  <UiAlert :tone="exists ? 'success' : 'info'">{{
    exists
      ? 'Er is een token. De statusmonitor kan de website controleren.'
      : 'Er is nog geen token.'
  }}</UiAlert>
  <UiAlert v-if="failed" tone="error">Het token is niet gemaakt. Probeer het opnieuw.</UiAlert>

  <UiCard v-if="token" title="Je nieuwe token">
    <UiAlert tone="warning"
      >Kopieer het token nu. Je ziet het maar één keer; de website bewaart het zelf niet.</UiAlert
    >
    <p>
      <code class="token">{{ token }}</code>
    </p>
    <div class="buttons">
      <UiButton variant="primary" @click="copy">Kopiëren</UiButton>
      <span role="status">{{ message }}</span>
    </div>
  </UiCard>

  <UiCard title="Zo koppel je de monitor">
    <ol>
      <li>Maak hieronder een token en kopieer het.</li>
      <li>Open in je dashboard Status en kies Nieuwe monitor.</li>
      <li>
        Vul dit in:
        <dl>
          <dt>Soort</dt>
          <dd>health</dd>
          <dt>Adres</dt>
          <dd>
            <code>{{ address }}</code>
          </dd>
          <dt>Verwachte status</dt>
          <dd>200</dd>
          <dt>Laagste niveau van meldingen</dt>
          <dd>critical</dd>
          <dt>Token</dt>
          <dd>het token van stap 1, meteen bij het aanmaken</dd>
        </dl>
      </li>
    </ol>
    <div class="buttons">
      <UiButton :variant="token ? undefined : 'primary'" :busy="ask.processing" @click="make">{{
        exists ? 'Token vervangen' : 'Token maken'
      }}</UiButton>
      <UiButton v-if="exists" variant="danger" @click="remove">Token intrekken</UiButton>
    </div>
  </UiCard>
</template>

<style scoped>
ol {
  padding-left: 20px;
}

dl {
  display: grid;
  grid-template-columns: max-content 1fr;
  gap: 4px 16px;
  margin: 8px 0;
}

dt {
  color: var(--color-text-muted);
}

dd {
  margin: 0;
  overflow-wrap: anywhere;
}

.token {
  overflow-wrap: anywhere;
  user-select: all;
}

.buttons {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 10px;
}

@media (max-width: 600px) {
  dl {
    grid-template-columns: 1fr;
  }

  dd {
    margin-bottom: 8px;
  }
}
</style>
