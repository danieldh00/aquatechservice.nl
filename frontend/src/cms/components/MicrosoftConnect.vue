<script setup lang="ts">
import { onBeforeUnmount, ref } from 'vue'
import { router, useHttp } from '@inertiajs/vue3'
import type { Connection } from '../model'
import UiAlert from './ui/UiAlert.vue'
import UiButton from './ui/UiButton.vue'
import UiCard from './ui/UiCard.vue'
import UiField from './ui/UiField.vue'
import UiInput from './ui/UiInput.vue'
import UiSelect from './ui/UiSelect.vue'

/** Connects Microsoft 365 with one sign-in: shows the code of Microsoft and asks the server until it is done. */
const props = defineProps<{ connection: Connection; connected: boolean }>()
const emit = defineEmits<{ connected: [] }>()

interface Login {
  code: string
  url: string
  seconds: number
  interval: number
}
interface Answer {
  login?: Login
  done?: boolean
  error?: string
}

const reaches = [
  { value: 'all', label: 'Elke mailbox in Microsoft 365: na het inloggen klaar' },
  { value: 'sender', label: 'Alleen deze mailbox: daarna nog commando’s in Exchange Online' },
]
const start = useHttp<{ sender: string; reach: string }, Answer>({
  sender: props.connection.sender,
  reach: props.connection.commands ? 'sender' : 'all',
})
const ask = useHttp<Record<string, never>, Answer>({})
const login = ref<Login | null>(null)
const busy = ref(false)
const done = ref(false)
const error = ref('')
/** Goes up when a sign-in ends, so that a loop that still waits stops. */
let round = 0

function stop(): void {
  round += 1
  login.value = null
  busy.value = false
}

async function connect(): Promise<void> {
  const mine = ++round
  busy.value = true
  done.value = false
  error.value = ''
  try {
    const { login: started, error: refused } = await start.post(props.connection.path)
    if (mine !== round) return
    if (!started) throw new Error(refused)
    login.value = started
    const end = Date.now() + started.seconds * 1000
    while (Date.now() < end) {
      // A second more than Microsoft asks: too early makes it wait longer.
      await new Promise((resolve) => setTimeout(resolve, (started.interval + 1) * 1000))
      if (mine !== round) return
      const answer = await ask.post(`${props.connection.path}/afronden`)
      if (mine !== round) return
      if (answer.error) throw new Error(answer.error)
      if (answer.done) {
        done.value = true
        router.reload({
          only: ['fields', 'canTest', 'connection'],
          onSuccess: () => {
            emit('connected')
          },
        })
        stop()
        return
      }
    }
    throw new Error('De inlogcode is verlopen. Begin opnieuw.')
  } catch (failed) {
    if (mine !== round) return
    // A wrong address is shown at the field.
    if (!start.hasErrors) {
      const known = failed instanceof Error && failed.constructor === Error ? failed.message : ''
      error.value = known || 'Het koppelen is niet gelukt. Probeer het opnieuw.'
    }
    stop()
  }
}

function cancel(): void {
  stop()
  void ask.delete(props.connection.path).catch(() => undefined)
}

onBeforeUnmount(() => {
  if (busy.value) cancel()
})
</script>

<template>
  <form novalidate @submit.prevent="connect">
    <UiCard title="Microsoft 365 koppelen">
      <p>
        Log één keer in met een account met de rol Globale beheerder. De app-registratie in Entra
        ID, de machtiging Mail.Send en het clientgeheim worden dan vanzelf gemaakt en opgeslagen. Je
        inlog wordt niet bewaard.
      </p>
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="Mailbox van de afzender"
        hint="Een bestaande (gedeelde) mailbox in Microsoft 365."
        :error="start.errors.sender"
      >
        <UiInput
          :id="id"
          v-model="start.sender"
          type="email"
          :described-by="describedBy"
          :invalid="invalid"
        />
      </UiField>
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="Mag mailen vanuit"
        :error="start.errors.reach"
      >
        <UiSelect
          :id="id"
          v-model="start.reach"
          :options="reaches"
          :described-by="describedBy"
          :invalid="invalid"
        />
      </UiField>
      <UiAlert v-if="start.reach === 'all'" tone="warning"
        >Lekt het clientgeheim van deze website, dan kan iemand daarmee mailen namens iedereen in
        jullie Microsoft 365.</UiAlert
      >
      <div v-if="login" class="login" role="status">
        <p>
          Open
          <a :href="login.url" target="_blank" rel="noopener noreferrer">{{ login.url }}</a> en vul
          deze code in:
        </p>
        <p class="login__code">{{ login.code }}</p>
        <p>Wachten op je inlog bij Microsoft. Laat dit scherm open.</p>
      </div>
      <UiAlert v-if="error" tone="error">{{ error }}</UiAlert>
      <UiAlert v-if="done" tone="success"
        >Microsoft 365 is gekoppeld.
        <template v-if="connection.commands"
          >Er gaat pas mail uit na de commando's hieronder.</template
        >
        <template v-else
          >Stuur onderaan een testmail; het kan een paar minuten duren voordat de machtiging
          werkt.</template
        ></UiAlert
      >
      <UiAlert
        v-else-if="connected && connection.until"
        :tone="connection.endsSoon ? 'warning' : 'info'"
        >Gekoppeld. Het clientgeheim werkt tot {{ connection.until }}. Koppel voor die dag opnieuw,
        anders gaat er geen mail meer uit.</UiAlert
      >
      <details v-if="connection.commands" :open="done">
        <summary>Commando's voor Exchange Online</summary>
        <p>
          Voer deze één keer uit in Exchange Online PowerShell. Het kan tot twee uur duren voordat
          de machtiging werkt.
        </p>
        <pre class="commands">{{ connection.commands }}</pre>
      </details>
      <UiButton v-if="login" @click="cancel">Annuleren</UiButton>
      <UiButton v-else type="submit" variant="primary" :busy="busy">{{
        connected ? 'Opnieuw koppelen' : 'Inloggen bij Microsoft'
      }}</UiButton>
    </UiCard>
  </form>
</template>

<style scoped>
.login {
  padding: 12px 14px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-sm);
}

.login p {
  margin: 0;
}

.login__code {
  padding: 8px 0;
  font-size: 26px;
  font-weight: 700;
  letter-spacing: 0.08em;
  user-select: all;
}

.commands {
  overflow-x: auto;
  margin: 0;
  padding: 12px 14px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-sm);
  user-select: all;
}
</style>
