<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { Head, useHttp } from '@inertiajs/vue3'
import type { UpdateState, UpdateStep } from '../model'
import { askConfirm } from '../components/ui/ask-confirm'
import UiAlert from '../components/ui/UiAlert.vue'
import UiButton from '../components/ui/UiButton.vue'
import UiCard from '../components/ui/UiCard.vue'
import UiPageHeader from '../components/ui/UiPageHeader.vue'
import UpdateWindow from '../components/UpdateWindow.vue'
import VersionLine from '../components/VersionLine.vue'
import { moment, stepStates, windowText } from '../updates'

const props = defineProps<{ path: string; state: UpdateState; window: string }>()

const STEPS: { step: UpdateStep; label: string }[] = [
  { step: 'check', label: 'Nieuwste versie ophalen' },
  { step: 'backup', label: 'Back-up van de database maken' },
  { step: 'build', label: 'Nieuwe versie bouwen (een paar minuten)' },
  { step: 'start', label: 'Starten en controleren (de site blijft werken)' },
]
/** The server picks a request up within seconds, unless the nightly back-up or another update is busy. */
const SLOW_AFTER = 30_000

const state = ref(props.state)
const ask = useHttp<{ action: string }, UpdateState & { error?: string }>({ action: '' })
const look = useHttp<Record<string, never>, UpdateState>({})
const error = ref('')
const offline = ref(false)
const slow = ref(false)
const loadedCommit = props.state.version?.current?.commit

const version = computed(() => state.value.version)
const run = computed(() => state.value.run)
const upToDate = computed(() => version.value?.current?.commit === version.value?.available?.commit)
const running = computed(() => run.value?.state === 'running')
const busy = computed(() => state.value.requested !== null || running.value)
const failedBefore = computed(
  () => !upToDate.value && version.value?.failed === version.value?.available?.commit,
)

let timer: ReturnType<typeof setTimeout> | undefined
let requestedAt = Date.now()
let closed = false

function plan(): void {
  clearTimeout(timer)
  if (!closed) timer = setTimeout(() => void refresh(), busy.value ? 2500 : 30_000)
}

async function refresh(): Promise<void> {
  try {
    state.value = await look.get(`${props.path}/status`)
    offline.value = false
  } catch {
    // At the end of an update the containers of the previous version stop; the next question goes to the new ones.
    offline.value = true
  }
  slow.value =
    state.value.requested !== null && !running.value && Date.now() - requestedAt > SLOW_AFTER
  // A new version has new screens too.
  if (!busy.value && !offline.value && version.value?.current?.commit !== loadedCommit) {
    window.location.reload()
    return
  }
  plan()
}

async function request(action: 'check' | 'update'): Promise<void> {
  error.value = ''
  if (
    action === 'update' &&
    !(await askConfirm({
      title: 'Nu bijwerken',
      text: 'Dit duurt een paar minuten; de site blijft gewoon werken. Bezoekers gaan pas over als de nieuwe versie goed is. Werkt die niet, dan blijft de vorige draaien.',
      confirm: 'Bijwerken',
    }))
  )
    return
  ask.action = action
  requestedAt = Date.now()
  try {
    const { error: refused, ...answer } = await ask.post(props.path)
    if (refused) error.value = refused
    else state.value = answer
  } catch {
    error.value = 'Het verzoek is niet aangekomen. Probeer het opnieuw.'
  }
  plan()
}

onMounted(plan)
onBeforeUnmount(() => {
  closed = true
  clearTimeout(timer)
})
</script>

<template>
  <Head title="Versie en updates" />
  <UiPageHeader title="Versie en updates">
    <template v-if="state.available" #actions>
      <UiButton :disabled="busy" :busy="ask.processing" @click="request('check')"
        >Controleren</UiButton
      >
      <UiButton variant="primary" :disabled="busy" :busy="ask.processing" @click="request('update')"
        >Nu bijwerken</UiButton
      >
    </template>
  </UiPageHeader>

  <UiAlert v-if="!state.available" tone="info"
    >Bijwerken vanuit het beheer is op deze server niet ingericht.</UiAlert
  >
  <UiAlert v-if="error" tone="error">{{ error }}</UiAlert>
  <UiAlert v-if="slow" tone="warning"
    >De server heeft het verzoek nog niet opgepakt. Er loopt misschien nog een back-up; het verzoek
    blijft staan.</UiAlert
  >

  <UiCard v-if="version" title="Versie">
    <VersionLine v-if="version.current" label="Draait nu" :version="version.current" />
    <p v-if="upToDate" class="good">Dit is de nieuwste versie.</p>
    <template v-else>
      <VersionLine v-if="version.available" label="Beschikbaar" :version="version.available" />
      <UiAlert v-if="failedBefore" tone="warning"
        >Deze versie werkte eerder niet en wordt niet vanzelf geïnstalleerd. Met Nu bijwerken
        probeer je hem opnieuw.</UiAlert
      >
      <details v-if="version.changes.length > 1">
        <summary>Alle {{ version.changes.length }} wijzigingen</summary>
        <ul class="changes">
          <li v-for="change in version.changes" :key="change.commit">
            {{ change.number }} {{ change.title }}
          </li>
        </ul>
      </details>
    </template>
    <p class="muted">
      Laatst gecontroleerd op {{ moment(version.checkedAt) }}. De server kijkt elk kwartier en
      installeert een nieuwe versie vanzelf, {{ windowText(window) }}.
    </p>
  </UiCard>

  <UpdateWindow v-if="state.available" :key="window" :path="path" :window="window" />

  <UiCard v-if="run || state.requested" title="Laatste actie">
    <p v-if="state.requested && !running" role="status">
      {{ state.requested === 'check' ? 'Controle' : 'Update' }} aangevraagd…
    </p>
    <template v-else-if="run?.kind === 'update'">
      <ol class="steps" aria-live="polite">
        <li
          v-for="{ step, label, state: at } in stepStates(STEPS, run)"
          :key="step"
          :class="`step--${at}`"
          :aria-current="at === 'running' ? 'step' : undefined"
        >
          <span class="step__mark" aria-hidden="true">{{
            { done: '✓', running: '…', failed: '✕', open: '' }[at]
          }}</span>
          {{ label }}
        </li>
      </ol>
      <p v-if="offline" role="status">
        Even geen antwoord van de server. Dit scherm gaat vanzelf verder.
      </p>
      <UiAlert v-if="run.state === 'done'" tone="success"
        >Klaar op {{ moment(run.changedAt)
        }}{{ run.message === '' ? '.' : `: ${run.message}.` }}</UiAlert
      >
      <UiAlert v-if="run.state === 'failed'" tone="error"
        >Niet gelukt op {{ moment(run.changedAt) }}: {{ run.message }}.</UiAlert
      >
    </template>
    <template v-else-if="run">
      <p v-if="run.state === 'running'" role="status">Bezig met controleren…</p>
      <p v-else-if="run.state === 'done'">Gecontroleerd op {{ moment(run.changedAt) }}.</p>
      <UiAlert v-else tone="error">Controleren is niet gelukt: {{ run.message }}.</UiAlert>
    </template>
  </UiCard>
</template>

<style scoped>
.good {
  color: var(--at-green);
  font-weight: 600;
}

.muted {
  color: var(--color-text-muted);
  font-size: 0.875rem;
}

.changes {
  margin: 8px 0 0;
  padding-left: 20px;
}

.steps {
  display: flex;
  flex-direction: column;
  gap: 8px;
  padding: 0;
  list-style: none;
}

.steps li {
  display: flex;
  align-items: center;
  gap: 10px;
}

.step__mark {
  display: inline-flex;
  flex: none;
  align-items: center;
  justify-content: center;
  width: 24px;
  height: 24px;
  border: 1px solid var(--color-border-strong);
  border-radius: 50%;
  font-size: 13px;
}

.step--open {
  color: var(--color-text-muted);
}

.step--running {
  font-weight: 600;
}

.step--running .step__mark {
  border-color: var(--at-teal);
}

.step--done .step__mark {
  border-color: var(--at-green);
  background: var(--at-green);
  color: var(--color-inverse-text);
}

.step--failed .step__mark {
  border-color: var(--color-danger);
  color: var(--color-danger);
}
</style>
