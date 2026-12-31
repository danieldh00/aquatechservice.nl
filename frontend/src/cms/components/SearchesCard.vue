<script setup lang="ts">
import { computed } from 'vue'
import type { PageSearches, Row } from '../model'
import { figureRows } from '../search'
import DataTable from './DataTable.vue'
import SeoSuggest from './SeoSuggest.vue'
import UiAlert from './ui/UiAlert.vue'
import UiCard from './ui/UiCard.vue'

/** The searches of Google that belong to this page, and a proposal of AI that answers it better. */
const { searches, search } = defineProps<{ searches: PageSearches; search: string }>()
const emit = defineEmits<{
  fill: [field: string, text: string]
  add: [field: string, html: string]
}>()

const columns = [
  { key: 'name', label: 'Zoekopdracht' },
  { key: 'impressions', label: 'Vertoningen' },
  { key: 'position', label: 'Positie' },
  { key: 'missing', label: 'Nog niet op de pagina' },
]
/** The one that the user came for goes first. */
const rows = computed<Row[]>(() => {
  const found = [...searches.rows].sort(
    (a, b) => Number(b.name === search) - Number(a.name === search),
  )
  return figureRows(found).map((row, index) => ({
    ...row,
    cells: {
      ...row.cells,
      missing: found[index]?.missing.join(', ') || '–',
      elsewhere: found[index]?.elsewhere ? 'Google toont nu een andere pagina' : null,
    },
  }))
})
</script>

<template>
  <UiCard :title="`Zoekopdrachten in Google (${searches.total})`" folds :start-open="search !== ''">
    <UiAlert v-if="searches.error" tone="error">{{ searches.error }}</UiAlert>
    <template v-else>
      <p class="hint">
        Zoekopdrachten van de laatste vier weken waarbij Google deze pagina liet zien, of die over
        deze plaats of dit onderwerp gaan. Een woord dat nog niet op de pagina staat hoort er alleen
        op als het klopt.
        <template v-if="searches.total > rows.length"
          >Je ziet de {{ rows.length }} meest vertoonde.</template
        >
      </p>
      <DataTable label="Zoekopdrachten van deze pagina" :columns="columns" :rows="rows">
        <template #cell="{ row, column }">
          <template v-if="column.key === 'name'">
            <component :is="row.cells.name === search ? 'strong' : 'span'">{{
              row.cells.name
            }}</component>
            <span v-if="row.cells.elsewhere" class="hint elsewhere">{{ row.cells.elsewhere }}</span>
          </template>
          <template v-else>{{ row.cells[column.key] }}</template>
        </template>
      </DataTable>
      <SeoSuggest
        :offer="searches"
        :search="search"
        :fields="searches.fields"
        @fill="(field, text) => emit('fill', field, text)"
        @add="(field, html) => emit('add', field, html)"
        >Stuurt de belangrijkste zoekopdrachten, de opgeslagen tekst van deze pagina en die van je
        diensten naar Anthropic.</SeoSuggest
      >
      <p class="hint">
        Google leest een pagina pas na dagen of weken opnieuw. Een betere tekst helpt, maar een plek
        hoger is nooit zeker.
      </p>
    </template>
  </UiCard>
</template>

<style scoped>
.elsewhere {
  display: block;
}
</style>
