<script setup lang="ts" generic="T extends Row">
import { computed } from 'vue'
import { Link, router } from '@inertiajs/vue3'
import type { Row } from '../model'
import UiButton from './ui/UiButton.vue'
import UiEmpty from './ui/UiEmpty.vue'

/** Rows with a link to their form and a delete button, or what is in the slot `actions`; the slot `cell` draws a cell in another way; with `selectable` also a checkbox per row and one for all. */
const props = defineProps<{
  label: string
  /** `short`: its texts stay on one line. */
  columns: { key: string; label: string; short?: boolean }[]
  rows: T[]
  selectable?: boolean
}>()
/** The ids of the ticked rows. */
const selected = defineModel<Row['id'][]>('selected', { default: () => [] })
defineEmits<{ remove: [path: string] }>()
defineSlots<{
  actions?(props: { row: T }): unknown
  cell?(props: { row: T; column: { key: string; label: string } }): unknown
}>()

const all = computed(() => props.rows.length > 0 && selected.value.length === props.rows.length)

function toggleAll(): void {
  selected.value = all.value ? [] : props.rows.map((row) => row.id)
}

/** A click anywhere on a row opens it; the link in the last column is there for the keyboard. */
function open(row: Row, event: MouseEvent): void {
  if (row.editPath === null || (event.target as Element).closest('a, button, .select')) return
  if (window.getSelection()?.toString()) return
  router.visit(row.editPath)
}
</script>

<template>
  <div class="table-box" tabindex="0" role="region" :aria-label="label">
    <table>
      <thead>
        <tr>
          <th v-if="selectable" scope="col" class="select">
            <label
              ><input
                type="checkbox"
                aria-label="Alles op deze pagina selecteren"
                :checked="all"
                :indeterminate="selected.length > 0 && !all"
                :disabled="rows.length === 0"
                @change="toggleAll"
            /></label>
          </th>
          <th v-for="column in columns" :key="column.key" scope="col">{{ column.label }}</th>
          <th scope="col" aria-label="Acties" />
        </tr>
      </thead>
      <tbody>
        <tr
          v-for="row in rows"
          :key="row.id"
          :class="{ link: row.editPath }"
          @click="open(row, $event)"
        >
          <td v-if="selectable" class="select">
            <label
              ><input
                v-model="selected"
                type="checkbox"
                :value="row.id"
                :aria-label="`Selecteren: ${row.cells.name ?? row.id}`"
            /></label>
          </td>
          <td v-for="column in columns" :key="column.key" :class="{ short: column.short }">
            <img
              v-if="column.key === 'image' && row.cells.image"
              :src="String(row.cells.image)"
              alt=""
              loading="lazy"
            />
            <slot v-else name="cell" :row="row" :column="column">{{ row.cells[column.key] }}</slot>
          </td>
          <td class="actions">
            <slot name="actions" :row="row">
              <Link v-if="row.editPath" :href="row.editPath">Bewerken</Link>
              <UiButton
                v-if="row.destroyPath"
                variant="danger"
                @click="$emit('remove', row.destroyPath)"
                >Verwijderen</UiButton
              >
            </slot>
          </td>
        </tr>
      </tbody>
    </table>
    <UiEmpty v-if="rows.length === 0">Niets gevonden.</UiEmpty>
  </div>
</template>

<style scoped>
.table-box {
  overflow-x: auto;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-md);
  background: var(--color-surface);
}

table {
  width: 100%;
  border-collapse: collapse;
  font-size: 14px;
}

th,
td {
  padding: 9px 12px;
  border-bottom: 1px solid var(--color-border);
  text-align: left;
  vertical-align: middle;
}

th {
  background: var(--color-th);
  color: var(--color-text-muted);
  font-size: 12px;
  font-weight: 600;
  letter-spacing: 0.04em;
  text-transform: uppercase;
}

tbody tr:last-child td {
  border-bottom: 0;
}

tbody tr:hover > td {
  background: var(--at-green-soft);
}

tr.link {
  cursor: pointer;
}

td {
  overflow-wrap: anywhere;
}

.short {
  white-space: nowrap;
}

img {
  display: block;
  width: 96px;
  height: 64px;
  border-radius: 6px;
  object-fit: cover;
}

/* The whole cell is the target, so a click just next to the box does not open the row. */
.select {
  width: 1px;
  padding: 0;
  cursor: auto;
}

.select label {
  display: flex;
  padding: 9px 4px 9px 12px;
  cursor: pointer;
}

.actions {
  text-align: right;
  white-space: nowrap;
}

.actions > * + * {
  margin-left: 12px;
}
</style>
