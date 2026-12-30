<script setup lang="ts">
import { nextTick, ref, useTemplateRef, watch } from 'vue'
import type { Link } from '../../site/model'
import { readLinks, writeLinks } from '../links'
import UiButton from './ui/UiButton.vue'
import UiInput from './ui/UiInput.vue'

/** A list of links to add, change, move and remove. Its value is text with one link per line. */
defineProps<{ id: string; label: string; describedBy?: string; invalid?: boolean }>()
const model = defineModel<string>({ required: true })

type Row = Link & { key: number }
let made = 0
const rows = ref<Row[]>([])
const list = useTemplateRef<HTMLElement>('list')

// Only when the value changes from outside, such as after saving: a row that is still empty stays on the screen.
watch(
  model,
  (value) => {
    if (value !== writeLinks(rows.value)) {
      rows.value = readLinks(value).map((link) => ({ ...link, key: made++ }))
    }
  },
  { immediate: true },
)
watch(
  rows,
  (value) => {
    model.value = writeLinks(value)
  },
  { deep: true },
)

async function add(): Promise<void> {
  rows.value.push({ label: '', path: '', key: made++ })
  await nextTick()
  list.value?.querySelector<HTMLInputElement>('li:last-child input')?.focus()
}

function moveUp(index: number): void {
  const [row] = rows.value.splice(index, 1)
  if (row) rows.value.splice(index - 1, 0, row)
}
</script>

<template>
  <div :id="id" class="links" role="group" :aria-label="label" :aria-describedby="describedBy">
    <ol v-if="rows.length > 0" ref="list" class="links__list">
      <li v-for="(row, index) in rows" :key="row.key" class="links__row">
        <UiInput
          v-model="row.label"
          placeholder="Tekst"
          :aria-label="`Tekst van link ${index + 1}`"
          :invalid="invalid && row.label.trim() === ''"
        />
        <UiInput
          v-model="row.path"
          placeholder="/adres"
          inputmode="url"
          :aria-label="`Adres van link ${index + 1}`"
          :invalid="invalid && row.path.trim() === ''"
        />
        <span class="links__buttons">
          <UiButton
            :disabled="index === 0"
            :aria-label="`Link ${index + 1} omhoog`"
            title="Omhoog"
            @click="moveUp(index)"
            >↑</UiButton
          >
          <UiButton
            :aria-label="`Link ${index + 1} weghalen`"
            title="Weghalen"
            @click="rows.splice(index, 1)"
            >×</UiButton
          >
        </span>
      </li>
    </ol>
    <div><UiButton @click="add">Link toevoegen</UiButton></div>
  </div>
</template>

<style scoped>
.links,
.links__list {
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.links__list {
  margin: 0;
  padding: 0;
  list-style: none;
}

.links__row {
  display: grid;
  grid-template-columns: minmax(0, 2fr) minmax(0, 3fr) auto;
  gap: 8px;
}

.links__buttons {
  display: flex;
  gap: 4px;
}

@media (max-width: 600px) {
  .links__row {
    grid-template-columns: minmax(0, 1fr) auto;
    padding-bottom: 8px;
    border-bottom: 1px solid var(--color-border);
  }

  .links__row > :nth-child(2) {
    grid-row: 2;
  }
}
</style>
