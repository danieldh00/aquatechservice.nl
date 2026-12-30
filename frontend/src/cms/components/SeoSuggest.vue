<script setup lang="ts">
import { computed, ref } from 'vue'
import { Link, useHttp } from '@inertiajs/vue3'
import type { SeoOffer, SeoSuggestion } from '../model'
import UiAlert from './ui/UiAlert.vue'
import UiButton from './ui/UiButton.vue'

/** Asks AI for a proposal, only on a click. The user reads it and puts it in the form. */
const { offer } = defineProps<{ offer: SeoOffer }>()
const emit = defineEmits<{ fill: [field: string, text: string] }>()

const ask = useHttp<{ again: boolean }, { suggestion?: SeoSuggestion; error?: string }>({
  again: false,
})
const suggestion = ref<SeoSuggestion | null>(null)
const error = ref('')
const filled = ref<string[]>([])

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
  try {
    const answer = await ask.post(offer.path)
    if (answer.suggestion) {
      suggestion.value = answer.suggestion
      filled.value = []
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
</script>

<template>
  <section class="suggest">
    <h3>Voorstel van AI</h3>
    <p v-if="!offer.ready">
      AI kan hier een voorstel schrijven.
      <Link href="/instellingen/ai">Vul eerst een API-sleutel in</Link>.
    </p>
    <template v-else>
      <p class="hint">
        Stuurt de opgeslagen tekst van deze pagina, en de foto's zonder alt-tekst, naar Anthropic.
        Controleer een voorstel altijd: AI kan fouten maken.
      </p>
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
        >Een voorstel is weggelaten: er stond een getal of adres in dat niet op de pagina
        staat.</UiAlert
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

.copy {
  user-select: all;
}

ul {
  padding-left: 18px;
}
</style>
