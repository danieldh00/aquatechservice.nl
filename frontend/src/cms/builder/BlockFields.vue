<script setup lang="ts">
import { inject, useId } from 'vue'

import UiButton from '../components/ui/UiButton.vue'

import { rowKey } from './row-key'

import ImagePicker from './ImagePicker.vue'
import TextField from './TextField.vue'
import { asItems, asText, copyOf, isLink, type BlockField } from './editor-blocks'
import type { Loose } from './model'
import { EDITOR_KEY } from './editor-key'
import EditorIcon from './EditorIcon.vue'

/**
 * The fields of a block in the settings panel, drawn from their description (editor-blocks.ts). A list of items, such as
 * banners or questions, uses this component once more for the fields of each item.
 */
const props = defineProps<{ fields: BlockField[]; data: Loose; path?: string; open?: string }>()
const emit = defineEmits<{ change: [path: string, value: unknown] }>()

const editor = inject(EDITOR_KEY)
if (editor === undefined) throw new Error('BlockFields stands outside the page builder')
const { linkChoices } = editor
const listId = useId()

const pathOf = (key: string): string => `${props.path ?? ''}${key}`
const nameOf = (item: Loose, one: string, index: number): string =>
  asText(item.title) || asText(item.question) || asText(item.alt) || `${one} ${String(index + 1)}`

function setItems(key: string, change: (items: Loose[]) => void): void {
  // The items themselves stay the same objects, so each keeps its row (rowKey) and stays open.
  const items = [...asItems(props.data[key])]
  change(items)
  emit('change', pathOf(key), items)
}

function moveUp(key: string, index: number): void {
  setItems(key, (items) => {
    const [item] = items.splice(index, 1)
    if (item !== undefined) items.splice(index - 1, 0, item)
  })
}

const input = (event: Event): string => (event.target as HTMLInputElement | HTMLSelectElement).value
</script>

<template>
  <template v-for="(field, place) in fields" :key="place">
    <p v-if="field.kind === 'hint'" class="live-note">
      {{ field.label }}
    </p>
    <TextField
      v-else-if="field.kind === 'text' || field.kind === 'area'"
      :label="field.label"
      :long="field.kind === 'area'"
      :max="field.max"
      :hint="field.hint"
      :model-value="asText(data[field.key])"
      @update:model-value="emit('change', pathOf(field.key), $event)"
    />
    <label v-else-if="field.kind === 'link'" class="sc-field">
      {{ field.label }}
      <input
        :value="asText(data[field.key])"
        :list="listId"
        maxlength="300"
        placeholder="Kies een pagina of plak een adres"
        autocomplete="off"
        @input="emit('change', pathOf(field.key), input($event))"
      />
      <span v-if="!isLink(asText(data[field.key]))" class="field-error"
        >Gebruik een adres dat begint met /, https://, mailto: of tel:</span
      >
      <span v-else-if="field.hint" class="sc-hint">{{ field.hint }}</span>
    </label>
    <div v-else-if="field.kind === 'image'" class="sc-field">
      {{ field.label }}
      <ImagePicker
        :model-value="asText(data[field.key])"
        :label="field.label"
        @update:model-value="emit('change', pathOf(field.key), $event)"
      />
      <span v-if="field.hint" class="sc-hint">{{ field.hint }}</span>
    </div>
    <div
      v-else-if="field.kind === 'choice'"
      class="live-field"
      role="group"
      :aria-label="field.label"
    >
      <span class="live-label">{{ field.label }}</span>
      <span class="live-choice">
        <button
          v-for="[value, label] in field.options"
          :key="value"
          type="button"
          :aria-pressed="(asText(data[field.key]) || field.options[0]?.[0]) === value"
          @click="emit('change', pathOf(field.key), value)"
        >
          {{ label }}
        </button>
      </span>
    </div>
    <div
      v-else-if="field.kind === 'items'"
      class="live-field"
      role="group"
      :aria-label="field.label"
    >
      <span class="live-label">{{ field.label }}</span>
      <details
        v-for="(item, index) in asItems(data[field.key])"
        :key="rowKey(item)"
        class="live-item"
        :open="open?.startsWith(`${field.key}.${String(index)}.`) || undefined"
      >
        <summary>
          <span>{{ nameOf(item, field.one, index) }}</span>
          <button
            type="button"
            class="live-mini"
            :disabled="index === 0"
            :aria-label="`${nameOf(item, field.one, index)} omhoog`"
            @click.prevent="moveUp(field.key, index)"
          >
            <EditorIcon name="up" />
          </button>
          <button
            type="button"
            class="live-mini"
            :aria-label="`${nameOf(item, field.one, index)} verwijderen`"
            @click.prevent="
              setItems(field.key, (items) => {
                items.splice(index, 1)
              })
            "
          >
            <EditorIcon name="bin" />
          </button>
        </summary>
        <div class="live-item-fields">
          <BlockFields
            :fields="field.fields"
            :data="item"
            :path="`${pathOf(field.key)}.${String(index)}.`"
            @change="(path, value) => emit('change', path, value)"
          />
        </div>
      </details>
      <UiButton
        v-if="asItems(data[field.key]).length < field.max"
        @click="
          setItems(field.key, (items) => {
            items.push(copyOf(field.start))
          })
        "
      >
        {{ field.one }} toevoegen
      </UiButton>
    </div>
  </template>
  <datalist v-if="fields.some((field) => field.kind === 'link')" :id="listId">
    <option v-for="choice in linkChoices" :key="choice.path" :value="choice.path">
      {{ choice.label }}
    </option>
  </datalist>
</template>
