<script setup lang="ts">
import { computed, ref } from 'vue'
import { router, useHttp } from '@inertiajs/vue3'
import type { Row, SearchPage } from '../model'
import DataTable from './DataTable.vue'
import UiAlert from './ui/UiAlert.vue'
import UiButton from './ui/UiButton.vue'
import UiCard from './ui/UiCard.vue'

/**
 * Which pages are in Google. The server keeps this up to date by itself; the button does it now. It asks for a few at a time,
 * so this goes on until none are left.
 */
const props = defineProps<{ path: string; pages: SearchPage[]; checked: string | null }>()

const COLUMNS = [
  { key: 'name', label: 'Pagina' },
  { key: 'state', label: 'Volgens Google' },
  { key: 'crawled', label: 'Laatst bekeken' },
]
const ask = useHttp<Record<string, never>, { left?: number; error?: string }>({})
const busy = ref(false)
const left = ref<number | null>(null)
const error = ref('')

const known = computed(() => props.pages.filter((page) => page.index !== null))
const missing = computed<Row[]>(() =>
  known.value.flatMap((page, id) =>
    page.index === null || page.index.indexed
      ? []
      : [
          {
            id,
            cells: {
              name: page.label,
              state: page.index.state,
              crawled: page.index.crawled ?? 'Nog nooit',
            },
            editPath: page.editPath,
            destroyPath: null,
          },
        ],
  ),
)

async function check(): Promise<void> {
  busy.value = true
  error.value = ''
  left.value = null
  try {
    do {
      const answer = await ask.post(props.path)
      if (answer.left === undefined) throw new Error(answer.error)
      left.value = answer.left
    } while (left.value > 0)
  } catch (failed) {
    const isKnown = failed instanceof Error && failed.constructor === Error && failed.message !== ''
    error.value = isKnown
      ? failed.message
      : 'Het controleren is gestopt. Probeer het over een paar minuten opnieuw.'
  }
  busy.value = false
  router.reload({ only: ['pages', 'checked'] })
}
</script>

<template>
  <UiCard title="Staan je pagina's in Google?">
    <template #actions>
      <UiButton :busy="busy" @click="check">{{
        busy ? (left === null ? 'Bezig…' : `Nog ${left}…`) : 'Nu controleren'
      }}</UiButton>
    </template>
    <UiAlert v-if="error" tone="error">{{ error }}</UiAlert>
    <p class="hint">
      De website controleert dit zelf, twee keer per dag. Dit scherm hoeft niet open te blijven.
      <template v-if="checked">Laatste controle: {{ checked }}.</template>
    </p>
    <p v-if="known.length === 0">
      Nog niet gecontroleerd. De uitkomst staat hier meestal binnen een half uur.
    </p>
    <template v-else>
      <p>
        <strong>{{ known.length - missing.length }} van {{ pages.length }}</strong> pagina's staan
        in Google.
        <template v-if="known.length < pages.length"
          >{{ pages.length - known.length }} nog niet gecontroleerd.</template
        >
      </p>
      <DataTable
        v-if="missing.length > 0"
        label="Pagina's die niet in Google staan"
        :columns="COLUMNS"
        :rows="missing"
      />
    </template>
  </UiCard>
</template>
