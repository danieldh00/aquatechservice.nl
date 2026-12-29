<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { Head, router } from '@inertiajs/vue3'
import type { Option, Pages, Row } from '../model'
import { askArchive } from '../components/ui/ask-confirm'
import DataTable from '../components/DataTable.vue'
import ListFilters from '../components/ListFilters.vue'
import SelectionBar from '../components/SelectionBar.vue'
import TablePager from '../components/TablePager.vue'
import UiButton from '../components/ui/UiButton.vue'
import UiPageHeader from '../components/ui/UiPageHeader.vue'

/** The list of every kind of content; what is in it comes from its Resource in Laravel. */
const props = defineProps<{
  title: string
  singular: string
  path: string
  createPath: string | null
  actions: { label: string; path: string; opens?: boolean }[]
  bulkDestroy: { path: string; one: string; many: string } | null
  search: string | null
  filter: { name: string; value: string; options: Option[] } | null
  columns: { key: string; label: string }[]
  rows: Row[]
  pages: Pages
}>()

const text = ref(props.search ?? '')
const chosen = ref(props.filter?.value ?? '')

/** Only rows that are on the screen can be ticked: another page or search starts empty. */
const selected = ref<Row['id'][]>([])
watch(
  () => props.rows,
  () => {
    selected.value = []
  },
)
const selection = computed(
  () =>
    `${String(selected.value.length)} ${(selected.value.length === 1 ? props.bulkDestroy?.one : props.bulkDestroy?.many) ?? ''}`,
)

/** Loads the list again for the search text, the filter and a page. */
function show(page = 1): void {
  const query: Record<string, string> = {}
  if (text.value.trim() !== '') query.zoek = text.value.trim()
  if (props.filter && chosen.value !== '') query[props.filter.name] = chosen.value
  if (page > 1) query.page = String(page)
  router.get(props.path, query, { preserveState: true })
}

function run(action: { path: string; opens?: boolean }): void {
  if (action.opens) router.visit(action.path)
  else router.post(action.path, {}, { preserveScroll: true })
}

async function remove(path: string): Promise<void> {
  if (await askArchive(props.singular)) router.delete(path, { preserveScroll: true })
}

async function removeSelected(): Promise<void> {
  if (props.bulkDestroy && (await askArchive(selection.value)))
    router.post(props.bulkDestroy.path, { ids: selected.value }, { preserveScroll: true })
}
</script>

<template>
  <Head :title="title" />
  <UiPageHeader :title="title">
    <template #actions>
      <UiButton v-for="action in actions" :key="action.path" @click="run(action)">{{
        action.label
      }}</UiButton>
      <UiButton v-if="createPath" variant="primary" @click="router.visit(createPath)"
        >{{ singular }} toevoegen</UiButton
      >
    </template>
  </UiPageHeader>

  <ListFilters
    v-if="search !== null || filter"
    v-model:text="text"
    v-model:chosen="chosen"
    :searchable="search !== null"
    :options="filter?.options"
    :title="title"
    @submit="show()"
  />

  <SelectionBar v-if="bulkDestroy" :active="selected.length > 0">
    <UiButton variant="danger" :disabled="selected.length === 0" @click="removeSelected">{{
      selected.length === 0 ? 'Selectie verwijderen' : `${selection} verwijderen`
    }}</UiButton>
  </SelectionBar>
  <DataTable
    v-model:selected="selected"
    :label="title"
    :columns="columns"
    :rows="rows"
    :selectable="bulkDestroy !== null"
    @remove="remove"
  />
  <TablePager :pages="pages" @go="show" />
</template>
