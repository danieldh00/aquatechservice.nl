<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3'
import FileInput from '../../components/FileInput.vue'
import { askDelete } from '../components/ui/ask-confirm'
import UiAlert from '../components/ui/UiAlert.vue'
import UiButton from '../components/ui/UiButton.vue'
import UiCard from '../components/ui/UiCard.vue'
import UiField from '../components/ui/UiField.vue'
import UiPageHeader from '../components/ui/UiPageHeader.vue'

/** Connects Google Search Console in three steps. Google has no sign-in for this without steps of its own. */
const props = defineProps<{
  path: string
  figuresPath: string
  commands: string
  /** Address of the account of the website at Google, '' without a key. */
  email: string
  /** The property it reads, '' until that works. */
  site: string
}>()

const upload = useForm<{ key: File | null }>({ key: null })
const connect = useForm<{ site?: string }>({})

function pick(event: Event): void {
  upload.key = (event.target as HTMLInputElement).files?.[0] ?? null
  if (upload.key) upload.post(props.path, { preserveScroll: true })
}

async function remove(): Promise<void> {
  if (await askDelete('Koppeling')) router.delete(props.path)
}
</script>

<template>
  <Head title="Google Search Console" />
  <UiPageHeader
    title="Google Search Console"
    subtitle="Toont in het beheer hoe de site het doet in Google. De website kan daar alleen lezen."
  />
  <UiAlert v-if="site" tone="success"
    >Gekoppeld met {{ site }}. <Link :href="figuresPath">Bekijk de cijfers</Link></UiAlert
  >
  <UiCard title="1. Sleutel maken bij Google" :folds="!!email">
    <p>
      Accepteer eerst de
      <a
        href="https://console.developers.google.com/terms/universal"
        target="_blank"
        rel="noopener noreferrer"
        >voorwaarden van Google</a
      >. Zonder akkoord stopt het commando. Een betaalrekening is niet nodig.
    </p>
    <p>
      Open daarna met hetzelfde Google-account
      <a
        href="https://shell.cloud.google.com/?show=terminal"
        target="_blank"
        rel="noopener noreferrer"
        >Google Cloud Shell</a
      >, plak dit en druk op Enter. Aan het eind downloadt je browser sleutel.json.
    </p>
    <pre class="commands">{{ commands }}</pre>
    <p class="hint">
      Ging er iets mis? Plak het gerust nog een keer: het gaat verder met wat er al staat.
    </p>
  </UiCard>
  <UiCard title="2. Sleutel hier inlezen" :folds="!!email">
    <UiField
      v-slot="field"
      label="Bestand sleutel.json"
      hint="Wordt versleuteld bewaard en is hier niet meer te lezen. Gooi het bestand daarna weg."
      :error="upload.errors.key"
    >
      <FileInput
        :id="field.id"
        accept=".json,application/json"
        :aria-describedby="field.describedBy"
        :aria-invalid="field.invalid || undefined"
        :disabled="upload.processing"
        @change="pick"
      />
    </UiField>
  </UiCard>
  <UiCard title="3. Toegang geven in Search Console">
    <p v-if="!email">Kan zodra de sleutel is ingelezen.</p>
    <template v-else>
      <p>
        Open
        <a
          href="https://search.google.com/search-console/users"
          target="_blank"
          rel="noopener noreferrer"
          >Gebruikers en machtigingen</a
        >, kies aquatechservice.nl en voeg deze gebruiker toe met de machtiging Volledig:
      </p>
      <pre class="commands">{{ email }}</pre>
      <p class="hint">
        Alleen een eigenaar kan gebruikers toevoegen. Ben je dat niet, vraag het dan aan de eigenaar
        of voeg de site in Search Console toe op je eigen account.
      </p>
      <UiAlert v-if="connect.errors.site" tone="error">{{ connect.errors.site }}</UiAlert>
      <UiButton
        variant="primary"
        :busy="connect.processing"
        @click="connect.post(`${path}/controleren`, { preserveScroll: true })"
        >{{ site ? 'Opnieuw controleren' : 'Koppelen' }}</UiButton
      >
    </template>
  </UiCard>
  <UiButton v-if="email" class="remove" variant="danger" @click="remove"
    >Koppeling verwijderen</UiButton
  >
</template>

<style scoped>
.commands {
  overflow-x: auto;
  margin: 0;
  padding: 12px 14px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-sm);
  user-select: all;
}

.remove {
  align-self: flex-end;
  justify-self: end;
}
</style>
