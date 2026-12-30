<script setup lang="ts">
import { onBeforeUnmount, ref } from 'vue'
import { router, useHttp } from '@inertiajs/vue3'
import type { Connection } from '../model'
import OwnerCheck from './OwnerCheck.vue'
import UiAlert from './ui/UiAlert.vue'
import UiButton from './ui/UiButton.vue'
import UiCard from './ui/UiCard.vue'
import UiField from './ui/UiField.vue'
import UiInput from './ui/UiInput.vue'
import UiSelect from './ui/UiSelect.vue'

/** Connects Microsoft 365 with one sign-in: shows the code of Microsoft and asks the server until it is done. */
const props = defineProps<{ connection: Connection; connected: boolean }>()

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
  { value: 'all', label: 'Elke mailbox in Microsoft 365' },
  { value: 'sender', label: 'Alleen deze mailbox' },
]
const start = useHttp<
  { sender: string; reach: string; own_password: string; code: string },
  Answer
>({
  sender: props.connection.sender,
  reach:
    props.connection.limited || props.connection.waiting || props.connection.oldPermission
      ? 'sender'
      : 'all',
  own_password: '',
  code: '',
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
    start.own_password = ''
    start.code = ''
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
        stop()
        void follow()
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

/** Shows when a connection that waits for Exchange Online works. Not endlessly: asking keeps the user signed in. */
async function follow(): Promise<void> {
  const mine = round
  for (let turn = 0; turn < 30 && mine === round; turn += 1) {
    router.reload({ only: ['canTest', 'connection'] })
    await new Promise((resolve) => setTimeout(resolve, 30_000))
    if (!props.connection.waiting) return
  }
}

function cancel(): void {
  stop()
  void ask.delete(props.connection.path).catch(() => undefined)
}

onBeforeUnmount(() => {
  if (busy.value) cancel()
  else stop()
})
</script>

<template>
  <form novalidate @submit.prevent="connect">
    <UiCard title="Microsoft 365 koppelen">
      <p>
        Log één keer in met een account met de rol Globale beheerder. De koppeling wordt daarna
        vanzelf aangemaakt. Je inlog blijft hooguit een kwartier bewaard.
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
      <details :open="start.reach === 'sender' || !!start.errors.reach">
        <summary>Vanuit welke mailbox de site mag mailen</summary>
        <UiField
          v-slot="{ id, describedBy, invalid }"
          label="Mag mailen vanuit"
          :hint="
            start.reach === 'sender'
              ? 'De site schakelt vanzelf over, na één tot drie uur.'
              : undefined
          "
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
      </details>
      <OwnerCheck
        v-if="!login"
        v-model:password="start.own_password"
        v-model:code="start.code"
        :errors="start.errors"
      />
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
      <UiAlert v-if="connected && connection.refused && !done" tone="error"
        >Er gaat nu geen mail uit; aanvragen blijven bewaard. {{ connection.refused }}
        <template v-if="!connection.waiting">Koppel opnieuw.</template></UiAlert
      >
      <template v-if="connection.waiting">
        <UiAlert v-if="connection.waiting.error" tone="warning"
          >Het beperken tot {{ connection.waiting.sender }} is niet gelukt.
          {{ connection.waiting.error }}</UiAlert
        >
        <UiAlert v-if="connection.waiting.gaveUp" tone="error"
          >De koppeling voor alleen {{ connection.waiting.sender }} werkt na een dag nog niet.
          Koppel opnieuw. {{ connection.waiting.refused }}</UiAlert
        >
        <UiAlert v-else tone="info"
          >De koppeling voor alleen {{ connection.waiting.sender }} is nog niet actief. De site
          stuurt vanzelf proefmails aan die mailbox en schakelt over na
          {{ connection.waiting.needed }} geslaagde op rij (nu {{ connection.waiting.good }}). Dat
          duurt meestal één tot drie uur. Je kunt dit scherm sluiten.
          {{
            connected && !connection.refused
              ? 'Tot die tijd mailt de site via de huidige koppeling.'
              : 'Tot die tijd gaat er geen mail uit; aanvragen blijven bewaard.'
          }}
          <template v-if="connection.waiting.refused"
            >Laatste antwoord: {{ connection.waiting.refused }}</template
          ></UiAlert
        >
      </template>
      <UiAlert v-else-if="done" tone="success"
        >Microsoft 365 is gekoppeld. Stuur onderaan een testmail<template v-if="!connection.limited"
          >; het kan een paar minuten duren voordat de machtiging werkt</template
        >.</UiAlert
      >
      <UiAlert v-if="connection.oldPermission" tone="warning"
        >De site mailt nu alleen nog vanuit {{ connection.sender }}. De oude koppeling mag nog wel
        vanuit elke mailbox mailen. Koppel nog één keer opnieuw met Alleen deze mailbox, dan haalt
        de site die machtiging weg.</UiAlert
      >
      <UiAlert
        v-if="!done && connected && !connection.refused && connection.until"
        :tone="connection.endsSoon ? 'warning' : 'info'"
        >Gekoppeld. Het clientgeheim werkt tot {{ connection.until }}. Koppel voor die dag opnieuw,
        anders gaat er geen mail meer uit.</UiAlert
      >
      <details
        v-if="
          connection.waiting?.commands && (connection.waiting.error || connection.waiting.gaveUp)
        "
      >
        <summary>Noodoptie: zelf instellen met PowerShell</summary>
        <p>
          Voer deze commando's één keer uit in Exchange Online PowerShell.
          Enable-OrganizationCustomization geeft een fout als het al eens is gedaan; ga dan gewoon
          verder. De site merkt binnen een dag vanzelf dat het werkt.
        </p>
        <pre class="commands">{{ connection.waiting.commands }}</pre>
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
