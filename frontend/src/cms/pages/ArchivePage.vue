<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import type { Option, Pages, Row } from '../model'
import { askDelete } from '../components/ui/ask-confirm'
import DataTable from '../components/DataTable.vue'
import ListFilters from '../components/ListFilters.vue'
import SelectionBar from '../components/SelectionBar.vue'
import TablePager from '../components/TablePager.vue'
import UiButton from '../components/ui/UiButton.vue'
import UiPageHeader from '../components/ui/UiPageHeader.vue'

/** What was deleted in the CMS: put it back, or delete it for good. */
const props = defineProps<{
  path: string
  search: string
  filter: { name: string; value: string; options: Option[] }
  rows: Row[]
  pages: Pages
}>()

const text = ref(props.search)
const chosen = ref(props.filter.value)
const busy = ref(false)

/** Only rows that are on the screen can be ticked: another page or search starts empty. */
const selected = ref<Row['id'][]>([])
watch(
  () => props.rows,
  () => {
    selected.value = []
  },
)
const count = computed(
  () => `${String(selected.value.length)} ${selected.value.length === 1 ? 'item' : 'items'}`,
)

const columns = computed(() => [
  { key: 'kind', label: 'Soort', short: true },
  ...(props.rows.some((row) => row.cells.image) ? [{ key: 'image', label: 'Afbeelding' }] : []),
  { key: 'name', label: 'Naam' },
  { key: 'details', label: 'Omschrijving' },
  { key: 'deleted', label: 'Verwijderd op', short: true },
])

function show(page = 1): void {
  const query: Record<string, string> = {}
  if (text.value.trim() !== '') query.zoek = text.value.trim()
  if (chosen.value !== '') query[props.filter.name] = chosen.value
  if (page > 1) query.page = String(page)
  router.get(props.path, query, { preserveState: true })
}

function send(action: 'terugzetten' | 'verwijderen', items: Row['id'][]): void {
  busy.value = true
  router.post(
    `${props.path}/${action}`,
    { items },
    {
      preserveScroll: true,
      onFinish: () => {
        busy.value = false
      },
    },
  )
}

async function destroy(items: Row['id'][], what: string): Promise<void> {
  const text = "Ook de foto's die erbij horen gaan weg."
  if (await askDelete(what, text, 'definitief verwijderen')) send('verwijderen', items)
}
</script>

<template>
  <Head title="Archief" />
  <UiPageHeader title="Archief" />
  <ListFilters
    v-model:text="text"
    v-model:chosen="chosen"
    searchable
    :options="filter.options"
    title="Archief"
    @submit="show()"
  />

  <SelectionBar :active="selected.length > 0">
    <UiButton :disabled="selected.length === 0 || busy" @click="send('terugzetten', selected)">{{
      selected.length === 0 ? 'Selectie terugzetten' : `${count} terugzetten`
    }}</UiButton>
    <UiButton
      variant="danger"
      :disabled="selected.length === 0 || busy"
      @click="destroy(selected, count)"
      >{{
        selected.length === 0
          ? 'Selectie definitief verwijderen'
          : `${count} definitief verwijderen`
      }}</UiButton
    >
  </SelectionBar>
  <DataTable v-model:selected="selected" label="Archief" :columns="columns" :rows="rows" selectable>
    <template #actions="{ row }">
      <UiButton :disabled="busy" @click="send('terugzetten', [row.id])">Terugzetten</UiButton>
      <UiButton
        variant="danger"
        :disabled="busy"
        @click="destroy([row.id], String(row.cells.name ?? 'Item'))"
        >Definitief verwijderen</UiButton
      >
    </template>
  </DataTable>
  <TablePager :pages="pages" @go="show" />
</template>
