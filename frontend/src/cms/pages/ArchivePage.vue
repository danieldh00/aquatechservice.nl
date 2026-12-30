<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { Head, router, useForm } from '@inertiajs/vue3'
import type { Option, Pages, Row } from '../model'
import DataTable from '../components/DataTable.vue'
import ListFilters from '../components/ListFilters.vue'
import OwnerCheck from '../components/OwnerCheck.vue'
import SelectionBar from '../components/SelectionBar.vue'
import TablePager from '../components/TablePager.vue'
import UiButton from '../components/ui/UiButton.vue'
import UiDialog from '../components/ui/UiDialog.vue'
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

function restore(items: Row['id'][]): void {
  busy.value = true
  router.post(
    `${props.path}/terugzetten`,
    { items },
    {
      preserveScroll: true,
      onFinish: () => {
        busy.value = false
      },
    },
  )
}

/** What the dialog is about to delete for good; null when it is closed. */
const deleting = ref<string | null>(null)
const deletion = useForm<{ items: Row['id'][]; own_password: string; code: string }>({
  items: [],
  own_password: '',
  code: '',
})

function ask(items: Row['id'][], what: string): void {
  deletion.reset()
  deletion.clearErrors()
  deletion.items = items
  deleting.value = what
}

function destroy(): void {
  deletion.post(`${props.path}/verwijderen`, {
    preserveScroll: true,
    onSuccess: () => {
      deleting.value = null
      deletion.reset()
    },
  })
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
    <UiButton :disabled="selected.length === 0 || busy" @click="restore(selected)">{{
      selected.length === 0 ? 'Selectie terugzetten' : `${count} terugzetten`
    }}</UiButton>
    <UiButton
      variant="danger"
      :disabled="selected.length === 0 || busy"
      @click="ask(selected, count)"
      >{{
        selected.length === 0
          ? 'Selectie definitief verwijderen'
          : `${count} definitief verwijderen`
      }}</UiButton
    >
  </SelectionBar>
  <DataTable v-model:selected="selected" label="Archief" :columns="columns" :rows="rows" selectable>
    <template #actions="{ row }">
      <UiButton :disabled="busy" @click="restore([row.id])">Terugzetten</UiButton>
      <UiButton
        variant="danger"
        :disabled="busy"
        @click="ask([row.id], String(row.cells.name ?? 'Item'))"
        >Definitief verwijderen</UiButton
      >
    </template>
  </DataTable>
  <TablePager :pages="pages" @go="show" />
  <UiDialog
    :open="deleting !== null"
    :title="`${deleting ?? ''} definitief verwijderen`"
    @update:open="deleting = null"
  >
    <form id="delete-for-good" class="stack" novalidate @submit.prevent="destroy">
      <p>Ook de foto's die erbij horen gaan weg. Dit is niet terug te draaien.</p>
      <OwnerCheck
        v-model:password="deletion.own_password"
        v-model:code="deletion.code"
        :errors="deletion.errors"
      />
    </form>
    <template #actions>
      <UiButton @click="deleting = null">Annuleren</UiButton>
      <UiButton type="submit" form="delete-for-good" variant="danger" :busy="deletion.processing"
        >Definitief verwijderen</UiButton
      >
    </template>
  </UiDialog>
</template>
