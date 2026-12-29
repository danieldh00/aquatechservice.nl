<script setup lang="ts">
import { computed, ref } from 'vue'
import type { SearchPage, SearchRow } from '../model'
import { count, figureRows } from '../search'
import DataTable from './DataTable.vue'
import UiButton from './ui/UiButton.vue'

/** Figures of Google per search or per page: first the top of the list, the rest on a click. */
const props = defineProps<{
  label: string
  name: string
  rows: SearchRow[]
  pages?: SearchPage[]
}>()
const FIRST = 15

const open = ref(false)
const shown = computed(() =>
  figureRows(open.value ? props.rows : props.rows.slice(0, FIRST), props.pages),
)
const columns = computed(() => [
  { key: 'name', label: props.name },
  { key: 'clicks', label: 'Klikken' },
  { key: 'impressions', label: 'Vertoningen' },
  { key: 'rate', label: 'Klikt door' },
  { key: 'position', label: 'Positie' },
])
</script>

<template>
  <DataTable :label="label" :columns="columns" :rows="shown" />
  <UiButton v-if="!open && rows.length > FIRST" @click="open = true"
    >Alle {{ count(rows.length) }} tonen</UiButton
  >
</template>
