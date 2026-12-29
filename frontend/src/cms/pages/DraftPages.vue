<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { Head, Link, router, usePage } from '@inertiajs/vue3'
import type { Pages, Row } from '../model'
import { askArchive, askOnline } from '../components/ui/ask-confirm'
import DataTable from '../components/DataTable.vue'
import SelectionBar from '../components/SelectionBar.vue'
import TablePager from '../components/TablePager.vue'
import UiAlert from '../components/ui/UiAlert.vue'
import UiButton from '../components/ui/UiButton.vue'
import UiPageHeader from '../components/ui/UiPageHeader.vue'

/** The pages that visitors do not see yet: look at them, put them online or delete them, together too. */
const props = defineProps<{
  path: string
  publishPath: string
  discardPath: string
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

function send(path: string, ids: Row['id'][]): void {
  busy.value = true
  router.post(
    path,
    { ids },
    {
      preserveScroll: true,
      onFinish: () => {
        busy.value = false
      },
    },
  )
}

async function publish(): Promise<void> {
  if (await askOnline(count.value)) send(props.publishPath, selected.value)
}

async function discard(ids: Row['id'][], what: string): Promise<void> {
  if (await askArchive(what)) send(props.discardPath, ids)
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
    <UiButton
      variant="danger"
      :disabled="selected.length === 0 || busy"
      @click="discard(selected, count)"
      >{{ selected.length === 0 ? 'Selectie verwijderen' : `${count} verwijderen` }}</UiButton
    >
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
      <div class="choices">
        <a :href="row.previewPath" target="_blank" rel="noopener">Voorbeeld</a>
        <Link v-if="row.editPath" :href="row.editPath">Bewerken</Link>
        <UiButton
          variant="danger"
          :disabled="busy"
          @click="discard([row.id], String(row.cells.name ?? 'Concept'))"
          >Verwijderen</UiButton
        >
      </div>
    </template>
  </DataTable>
  <TablePager :pages="pages" @go="show" />
</template>

<style scoped>
small {
  display: block;
  color: var(--color-text-muted);
}

.choices {
  display: flex;
  align-items: center;
  justify-content: flex-end;
  gap: 12px;
}

/* Under each other, so that the name keeps its room. */
@media (width <= 640px) {
  .choices {
    flex-direction: column;
    align-items: flex-end;
  }
}
</style>
