<script setup lang="ts">
import { computed, ref } from 'vue'
import { Link } from '@inertiajs/vue3'
import type { SearchPage, SearchQuery, SearchRow } from '../model'
import { count, figureRows, queryRows } from '../search'
import DataTable from './DataTable.vue'
import UiButton from './ui/UiButton.vue'

/** Figures of Google per search or per page: first the top of the list, the rest on a click. */
const props = defineProps<{
  label: string
  name: string
  pages: SearchPage[]
  /** One of the two. */
  rows?: SearchRow[]
  queries?: SearchQuery[]
}>()
const FIRST = 15

const open = ref(false)
const all = computed(() =>
  props.queries ? queryRows(props.queries, props.pages) : figureRows(props.rows ?? [], props.pages),
)
const shown = computed(() => (open.value ? all.value : all.value.slice(0, FIRST)))
const columns = computed(() => [
  { key: 'name', label: props.name },
  { key: 'clicks', label: 'Klikken' },
  { key: 'impressions', label: 'Vertoningen' },
  { key: 'rate', label: 'Klikt door' },
  { key: 'position', label: 'Positie' },
  ...(props.queries ? [{ key: 'page', label: 'Pagina' }] : []),
])
</script>

<template>
  <DataTable :label="label" :columns="columns" :rows="shown">
    <template #actions="{ row }">
      <Link v-if="row.editPath" :href="row.editPath">{{
        queries ? 'Verbeteren' : 'Bewerken'
      }}</Link>
    </template>
  </DataTable>
  <UiButton v-if="!open && all.length > FIRST" @click="open = true"
    >Alle {{ count(all.length) }} tonen</UiButton
  >
</template>
