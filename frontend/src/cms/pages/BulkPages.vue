<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue'
import { Head, Link, useForm, useHttp } from '@inertiajs/vue3'
import type { Row } from '../model'
import { showFirstError } from '../values'
import DataTable from '../components/DataTable.vue'
import PlacePreview, { type PreviewText } from '../components/PlacePreview.vue'
import UiAlert from '../components/ui/UiAlert.vue'
import UiButton from '../components/ui/UiButton.vue'
import UiCard from '../components/ui/UiCard.vue'
import UiField from '../components/ui/UiField.vue'
import UiInput from '../components/ui/UiInput.vue'
import UiPageHeader from '../components/ui/UiPageHeader.vue'
import UiSelect from '../components/ui/UiSelect.vue'
import UiTextarea from '../components/ui/UiTextarea.vue'

/**
 * Many location pages from one example, in two steps: choose the example and type the places, then look at the list and make
 * the drafts. Laravel makes the list (backend/app/Domains/Locations/LocationCopies.php) and checks it again while making them.
 */
type State = 'new' | 'online' | 'draft' | 'double' | 'wrong' | 'long'
const props = defineProps<{
  path: string
  indexPath: string
  maxPlaces: number
  examples: { value: string; label: string; place: string }[]
  /** Null in step 1. */
  rows: { place: string; state: State; address: string }[] | null
}>()

const STATES: Record<State, string> = {
  new: 'Nieuw',
  online: 'Bestaat al, overslaan',
  draft: 'Bestaat al als concept, overslaan',
  double: 'Staat dubbel in de lijst, overslaan',
  wrong: 'Geen geldige plaatsnaam, overslaan',
  long: 'Een titel wordt te lang met deze naam, overslaan',
}
const COLUMNS = [
  { key: 'name', label: 'Plaats' },
  { key: 'state', label: 'Controle' },
]

const form = useForm({ example: '', place: '', places: '' })
/** Step 2 is about what was sent, so changing something goes through step 1. */
const checking = ref(props.rows !== null && form.example !== '')
const title = computed(() => (checking.value ? 'Controle' : 'Bulk aanmaken'))
const example = computed(() => props.examples.find(({ value }) => value === form.example))
const fresh = computed(() => (props.rows ?? []).filter(({ state }) => state === 'new').length)
const button = computed(() =>
  fresh.value === 1
    ? '1 pagina als concept aanmaken'
    : `${String(fresh.value)} pagina's als concept aanmaken`,
)
const tableRows = computed<(Row & { place: string; isNew: boolean })[]>(() =>
  (props.rows ?? []).map((row, index) => ({
    id: index,
    cells: { name: row.place, state: STATES[row.state], address: row.address },
    editPath: null,
    destroyPath: null,
    place: row.place,
    isNew: row.state === 'new',
  })),
)

watch(
  () => form.example,
  () => {
    form.place = example.value?.place ?? ''
  },
)

function check(): void {
  form.post(props.path, {
    preserveState: true,
    onSuccess: () => {
      checking.value = true
    },
    onError: showFirstError,
  })
}

function make(): void {
  form.post(`${props.path}/aanmaken`, {
    preserveState: 'errors',
    onError: () => {
      checking.value = false
      void nextTick(() => {
        showFirstError()
      })
    },
  })
}

/* ---------- example of one place ---------- */

const ask = useHttp<
  { example: string; place: string; new: string },
  { texts?: PreviewText[] } | undefined
>({ example: '', place: '', new: '' })
const shown = ref<{ place: string; texts: PreviewText[] } | null>(null)
const previewFailed = ref(false)

async function preview(place: string): Promise<void> {
  previewFailed.value = false
  Object.assign(ask, { example: form.example, place: form.place, new: place })
  try {
    const texts = (await ask.post(`${props.path}/voorbeeld`))?.texts
    if (texts) shown.value = { place, texts }
    else previewFailed.value = true
  } catch {
    previewFailed.value = true
  }
}
</script>

<template>
  <Head :title="title" />
  <UiPageHeader :title="title">
    <template #actions>
      <UiButton v-if="checking" @click="checking = false">‹ Terug naar invoer</UiButton>
      <Link v-else :href="indexPath" class="back">‹ Pagina's</Link>
    </template>
  </UiPageHeader>

  <form v-if="!checking" class="stack" novalidate @submit.prevent="check">
    <UiCard>
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="Voorbeeldpagina"
        hint="Deze pagina wordt gekopieerd zoals bezoekers hem zien. Aan de pagina zelf verandert niets."
        :error="form.errors.example"
        required
      >
        <UiSelect
          :id="id"
          v-model="form.example"
          :options="[{ value: '', label: 'Kies…' }, ...examples]"
          :described-by="describedBy"
          :invalid="invalid"
        />
      </UiField>
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="Te vervangen plaatsnaam"
        hint="Zoals hij op de voorbeeldpagina staat."
        :error="form.errors.place"
        required
      >
        <UiInput :id="id" v-model="form.place" :described-by="describedBy" :invalid="invalid" />
      </UiField>
      <UiField
        v-slot="{ id, describedBy, invalid }"
        label="Nieuwe plaatsnamen (1 per regel)"
        :hint="`Hoogstens ${maxPlaces} tegelijk, met hoofdletters zoals ze op de pagina moeten komen.`"
        :error="form.errors.places"
        required
      >
        <UiTextarea
          :id="id"
          v-model="form.places"
          grow
          :rows="8"
          :described-by="describedBy"
          :invalid="invalid"
        />
      </UiField>
    </UiCard>
    <div>
      <UiButton type="submit" variant="primary" :busy="form.processing">Controleren</UiButton>
    </div>
  </form>

  <div v-else class="stack">
    <p class="hint">
      Voorbeeldpagina: {{ example?.label }}. De plaatsnaam wordt aangepast in titel, tekst, webadres
      en Google-omschrijving. Er is nog niets aangemaakt.
    </p>
    <UiAlert v-if="previewFailed" tone="error"
      >Het voorbeeld is niet gelukt. Probeer het opnieuw.</UiAlert
    >
    <DataTable label="Controle" :columns="COLUMNS" :rows="tableRows">
      <template #cell="{ row, column }">
        <span v-if="column.key === 'state'" :class="row.isNew ? 'new' : 'skip'">{{
          row.cells.state
        }}</span>
        <template v-else
          >{{ row.cells.name }}<small>{{ row.cells.address }}</small></template
        >
      </template>
      <template #actions="{ row }">
        <UiButton v-if="row.isNew" :disabled="ask.processing" @click="preview(row.place)"
          >Voorbeeld</UiButton
        >
      </template>
    </DataTable>
    <div>
      <UiButton variant="primary" :busy="form.processing" :disabled="fresh === 0" @click="make">{{
        button
      }}</UiButton>
    </div>
  </div>

  <PlacePreview v-if="shown" v-bind="shown" :old="form.place" @close="shown = null" />
</template>

<style scoped>
small {
  display: block;
  color: var(--color-text-muted);
}

.new {
  color: var(--at-green);
  font-weight: 600;
}

.skip {
  color: var(--color-warning);
}
</style>
