<script setup lang="ts">
import { computed, ref } from 'vue'
import { Link, useHttp } from '@inertiajs/vue3'
import type { SeoOffer, SeoSuggestion } from '../model'
import { textHtml } from '../seo'
import UiAlert from './ui/UiAlert.vue'
import UiButton from './ui/UiButton.vue'
import UiSelect from './ui/UiSelect.vue'

/** Asks AI for a proposal, only on a click. The user reads it and puts it in the form. The slot says what goes to AI. */
const {
  offer,
  search = '',
  fields = [],
} = defineProps<{
  offer: SeoOffer
  /** The search that the user wants to improve the page for. */
  search?: string
  /** The fields that can take a new piece of text. */
  fields?: { name: string; label: string }[]
}>()
const emit = defineEmits<{
  fill: [field: string, text: string]
  add: [field: string, html: string]
}>()
defineSlots<{ default(): unknown }>()

const ask = useHttp<
  { again: boolean; search: string },
  { suggestion?: SeoSuggestion; error?: string }
>({ again: false, search: '' })
const suggestion = ref<SeoSuggestion | null>(null)
const error = ref('')
const filled = ref<string[]>([])
const target = ref(fields.at(-1)?.name ?? '')
const added = ref('')

const texts = computed(() =>
  [
    { field: 'meta_title', label: 'Meta titel', text: suggestion.value?.title ?? '' },
    {
      field: 'meta_description',
      label: 'Meta omschrijving',
      text: suggestion.value?.description ?? '',
    },
  ].filter(({ text }) => text !== ''),
)

async function write(): Promise<void> {
  error.value = ''
  ask.again = suggestion.value !== null
  ask.search = search
  try {
    const answer = await ask.post(offer.path)
    if (answer.suggestion) {
      suggestion.value = answer.suggestion
      filled.value = []
      added.value = ''
    } else {
      error.value = answer.error ?? ''
    }
  } catch {
    error.value = 'Het voorstel is niet gelukt. Probeer het opnieuw.'
  }
}

function fill(field: string, text: string): void {
  emit('fill', field, text)
  filled.value.push(field)
}

/** Once per proposal: a second click would put the same text there twice. */
function add(): void {
  const { heading = '', paragraphs = [] } = suggestion.value ?? {}
  emit('add', target.value, textHtml(heading, paragraphs))
  added.value = fields.find(({ name }) => name === target.value)?.label ?? ''
}
</script>

<template>
  <section class="suggest">
    <h3>Voorstel van AI</h3>
    <p v-if="!offer.ready">
      AI kan hier een voorstel schrijven.
      <Link href="/instellingen/ai">Vul eerst een API-sleutel in</Link>.
    </p>
    <template v-else>
      <p class="hint"><slot /> Controleer een voorstel altijd: AI kan fouten maken.</p>
      <dl v-if="suggestion">
        <template v-for="{ field, label, text } in texts" :key="field">
          <dt>{{ label }} ({{ text.length }} tekens)</dt>
          <dd>
            <p>{{ text }}</p>
            <UiButton @click="fill(field, text)">Invullen</UiButton>
            <span v-if="filled.includes(field)" role="status">
              Ingevuld onder Zoekmachines, nog niet opgeslagen.</span
            >
          </dd>
        </template>
        <template v-if="suggestion.paragraphs?.length">
          <dt>Nieuw stuk tekst</dt>
          <dd>
            <div class="text">
              <h4 v-if="suggestion.heading">{{ suggestion.heading }}</h4>
              <p v-for="paragraph in suggestion.paragraphs" :key="paragraph">{{ paragraph }}</p>
            </div>
            <p v-if="fields.length === 0" class="hint">
              Deze pagina komt uit de paginabouwer: kopieer de tekst en zet hem daar in een blok.
            </p>
            <span v-else-if="added" role="status">
              Toegevoegd onder {{ added }}, nog niet opgeslagen.</span
            >
            <template v-else>
              <UiSelect
                v-model="target"
                aria-label="Toevoegen aan"
                :options="fields.map(({ name, label }) => ({ value: name, label }))"
              />
              <UiButton @click="add">Onderaan toevoegen</UiButton>
            </template>
          </dd>
        </template>
        <template v-for="alt in suggestion.alts" :key="alt.place + String(alt.number)">
          <dt>Alt-tekst voor {{ alt.place }}, afbeelding {{ alt.number }}</dt>
          <dd>
            <p class="copy">{{ alt.text }}</p>
            <p class="hint">
              Kopieer hem en zet hem bij
              <Link href="/project/cms/images?toon=zonder-alt">Afbeeldingen</Link> bij deze foto.
            </p>
          </dd>
        </template>
        <template v-if="suggestion.questions.length > 0">
          <dt>Beantwoord dit in de tekst, dan wordt hij echt van deze pagina</dt>
          <dd>
            <ul>
              <li v-for="question in suggestion.questions" :key="question">{{ question }}</li>
            </ul>
          </dd>
        </template>
      </dl>
      <UiAlert v-if="suggestion?.dropped" tone="warning"
        >Een deel is weggelaten: er stond een getal of adres in dat niet op de site staat.</UiAlert
      >
      <UiAlert v-if="error" tone="error">{{ error }}</UiAlert>
      <div>
        <UiButton :busy="ask.processing" @click="write">{{
          suggestion ? 'Ander voorstel' : 'Voorstel laten schrijven'
        }}</UiButton>
      </div>
    </template>
  </section>
</template>

<style scoped>
.suggest {
  display: grid;
  gap: 10px;
  padding-top: 14px;
  border-top: 1px solid var(--color-border);
}

h3,
h4,
p,
dl,
dd,
ul {
  margin: 0;
}

dl {
  display: grid;
  gap: 6px;
}

dt {
  font-weight: 600;
}

dd {
  display: flex;
  flex-wrap: wrap;
  gap: 6px 10px;
  align-items: center;
  margin-bottom: 8px;
  overflow-wrap: anywhere;
}

dd > p {
  flex-basis: 100%;
}

.text {
  display: grid;
  gap: 8px;
  flex-basis: 100%;
}

.copy {
  user-select: all;
}

ul {
  padding-left: 18px;
}
</style>
