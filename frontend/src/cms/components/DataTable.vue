<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3'
import type { Row } from '../model'
import UiButton from './ui/UiButton.vue'
import UiEmpty from './ui/UiEmpty.vue'

/** Rows with a link to their form and a delete button. */
defineProps<{ label: string; columns: { key: string; label: string }[]; rows: Row[] }>()
defineEmits<{ remove: [path: string] }>()

/** A click anywhere on a row opens it; the link in the last column is there for the keyboard. */
function open(row: Row, event: MouseEvent): void {
  if (row.editPath === null || (event.target as Element).closest('a, button')) return
  if (window.getSelection()?.toString()) return
  router.visit(row.editPath)
}
</script>

<template>
  <div class="table-box" tabindex="0" role="region" :aria-label="label">
    <table>
      <thead>
        <tr>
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
          <td v-for="column in columns" :key="column.key">
            <img
              v-if="column.key === 'image' && row.cells.image"
              :src="String(row.cells.image)"
              alt=""
              loading="lazy"
            />
            <template v-else>{{ row.cells[column.key] }}</template>
          </td>
          <td class="actions">
            <Link v-if="row.editPath" :href="row.editPath">Bewerken</Link>
            <UiButton
              v-if="row.destroyPath"
              variant="danger"
              @click="$emit('remove', row.destroyPath)"
              >Verwijderen</UiButton
            >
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

img {
  display: block;
  width: 96px;
  height: 64px;
  border-radius: 6px;
  object-fit: cover;
}

.actions {
  text-align: right;
  white-space: nowrap;
}

.actions > * + * {
  margin-left: 12px;
}
</style>
