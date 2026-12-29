<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { Head, Link, router, usePage } from '@inertiajs/vue3'
import type { Pages, Row } from '../model'
import { askOnline } from '../components/ui/ask-confirm'
import DataTable from '../components/DataTable.vue'
import SelectionBar from '../components/SelectionBar.vue'
import TablePager from '../components/TablePager.vue'
import UiAlert from '../components/ui/UiAlert.vue'
import UiButton from '../components/ui/UiButton.vue'
import UiPageHeader from '../components/ui/UiPageHeader.vue'

/** The pages that visitors do not see yet: look at them, and put them online together. */
const props = defineProps<{
  path: string
  publishPath: string
  indexPath: string
  made: Row['id'][]
  rows: (Row & { previewPath: string })[]
  pages: Pages
}>()

const COLUMNS = [{ key: 'name', label: 'Pagina' }]

const page = usePage()
const busy = ref(false)
const selected = ref<Row['id'][]>([])
watch(
  () => props.rows,
  (rows) => {
    // What was made just now is ticked already.
    selected.value = rows.map(({ id }) => id).filter((id) => props.made.includes(id))
  },
  { immediate: true },
)
const count = computed(() =>
  selected.value.length === 1 ? '1 pagina' : `${String(selected.value.length)} pagina's`,
)

async function publish(): Promise<void> {
  if (!(await askOnline(count.value))) return
  busy.value = true
  router.post(
    props.publishPath,
    { ids: selected.value },
    {
      preserveScroll: true,
      onFinish: () => {
        busy.value = false
      },
    },
  )
}

function show(number: number): void {
  router.get(props.path, { page: number })
}
</script>

<template>
  <Head title="Concepten" />
  <UiPageHeader
    title="Concepten"
    subtitle="Bezoekers en Google zien deze pagina's pas als je ze online zet."
  >
    <template #actions>
      <Link :href="indexPath" class="back">‹ Pagina's</Link>
    </template>
  </UiPageHeader>
  <UiAlert v-if="page.props.errors.ids" tone="error">{{ page.props.errors.ids }}</UiAlert>

  <SelectionBar :active="selected.length > 0">
    <UiButton variant="primary" :busy="busy" :disabled="selected.length === 0" @click="publish">{{
      selected.length === 0 ? 'Selectie online zetten' : `${count} online zetten`
    }}</UiButton>
  </SelectionBar>
  <DataTable
    v-model:selected="selected"
    label="Concepten"
    :columns="COLUMNS"
    :rows="rows"
    selectable
  >
    <template #cell="{ row }"
      >{{ row.cells.name }}<small>{{ row.cells.address }}</small
      ><small>Gemaakt op {{ row.cells.made }}</small></template
    >
    <template #actions="{ row }">
      <a :href="row.previewPath" target="_blank" rel="noopener">Voorbeeld</a>
      <Link v-if="row.editPath" :href="row.editPath">Bewerken</Link>
    </template>
  </DataTable>
  <TablePager :pages="pages" @go="show" />
</template>

<style scoped>
small {
  display: block;
  color: var(--color-text-muted);
}
</style>
