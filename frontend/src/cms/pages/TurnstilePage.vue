<script setup lang="ts">
import { computed, onBeforeUnmount, ref, useTemplateRef } from 'vue'
import { Head, router, useForm } from '@inertiajs/vue3'
import type { FormField } from '../model'
import { showFirstError } from '../values'
import { useUnsavedGuard } from '../unsaved'
import { createTurnstile } from '../../site/turnstile'
import { askDelete } from '../components/ui/ask-confirm'
import FormSections from '../components/FormSections.vue'
import UiAlert from '../components/ui/UiAlert.vue'
import UiButton from '../components/ui/UiButton.vue'
import UiCard from '../components/ui/UiCard.vue'
import UiPageHeader from '../components/ui/UiPageHeader.vue'

/** The keys of Turnstile. Saving first does with them what a visitor does, so wrong keys cannot close the contact form. */
const props = defineProps<{
  path: string
  /** The address of this site, which has to be with the widget. */
  host: string
  /** '' when it is off. */
  siteKey: string
  /** When a form last went through without a check. */
  problem: string | null
}>()

const field = (name: string, label: string, type: 'text' | 'password'): FormField => ({
  name,
  label,
  type,
  section: '',
  hint: null,
  required: true,
  options: [],
  value: '',
  locked: false,
})
const fields = [
  field('turnstile_key', 'Sitesleutel (site key)', 'text'),
  field('turnstile_secret', 'Geheime sleutel (secret key)', 'password'),
]
const form = useForm<Record<string, string | File | null>>({
  turnstile_key: '',
  turnstile_secret: '',
})
const testError = computed(() => (form.errors as Partial<Record<string, string>>).test)
useUnsavedGuard(() => form.isDirty)

const place = useTemplateRef<HTMLElement>('place')
const testing = ref(false)
let turnstile: ReturnType<typeof createTurnstile> | undefined
onBeforeUnmount(() => turnstile?.stop())

async function save(): Promise<void> {
  if (testing.value || form.processing || !place.value) return
  testing.value = true
  // Every attempt can have another key.
  turnstile?.stop()
  turnstile = createTurnstile()
  const key = form.turnstile_key
  void turnstile.start(place.value, typeof key === 'string' ? key.trim() : '')
  const token = await turnstile.token()
  testing.value = false
  form
    .transform((data) => ({ ...data, 'cf-turnstile-response': token }))
    .post(props.path, {
      preserveScroll: 'errors',
      onSuccess: () => {
        form.reset()
      },
      onError: showFirstError,
    })
}

async function turnOff(): Promise<void> {
  if (await askDelete('Sleutels')) router.delete(props.path)
}
</script>

<template>
  <Head title="Cloudflare Turnstile" />
  <UiPageHeader
    title="Cloudflare Turnstile"
    subtitle="Houdt programma's die spam versturen weg bij het contactformulier."
  />
  <UiAlert :tone="siteKey ? 'success' : 'info'">{{
    siteKey ? `Turnstile staat aan, met sitesleutel ${siteKey}.` : 'Turnstile staat uit.'
  }}</UiAlert>
  <UiAlert v-if="problem" tone="warning"
    >Op {{ problem }} kon Cloudflare een aanvraag niet controleren. Die is wel binnengekomen. Komt
    dit vaker voor, vul de sleutels dan opnieuw in.</UiAlert
  >
  <UiCard title="Zo kom je aan de sleutels">
    <ol>
      <li>
        Open
        <a
          href="https://dash.cloudflare.com/?to=/:account/turnstile"
          target="_blank"
          rel="noopener noreferrer"
          >Turnstile in Cloudflare</a
        >
        en kies Add widget.
      </li>
      <li>
        Zet onder Hostname Management <strong>{{ host }}</strong> erbij en kies als Widget Mode
        Managed. Laat pre-clearance uit.
      </li>
      <li>Kopieer de Site Key en de Secret Key hierheen.</li>
    </ol>
    <p>
      Bij opslaan worden de sleutels eerst geprobeerd. De meeste bezoekers merken er niets van;
      alleen bij twijfel vraagt Cloudflare om een vakje aan te vinken.
    </p>
  </UiCard>
  <form class="stack" novalidate @submit.prevent="save">
    <FormSections :form="form" :fields="fields" flat />
    <div ref="place"></div>
    <UiAlert v-if="testError" tone="error">{{ testError }}</UiAlert>
    <div class="actions">
      <UiButton v-if="siteKey" variant="danger" @click="turnOff">Uitzetten</UiButton>
      <UiButton type="submit" variant="primary" :busy="testing || form.processing"
        >Proberen en opslaan</UiButton
      >
    </div>
  </form>
</template>

<style scoped>
.actions {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
  justify-content: flex-end;
}

ol {
  padding-left: 20px;
}
</style>
