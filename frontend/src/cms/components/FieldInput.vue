<script setup lang="ts">
import { computed } from 'vue'
import type { FormField } from '../model'
import HtmlEditor from './HtmlEditor.vue'
import ImageInput from './ImageInput.vue'
import LinksInput from './LinksInput.vue'
import UiField from './ui/UiField.vue'
import UiInput from './ui/UiInput.vue'
import UiSelect from './ui/UiSelect.vue'
import UiTextarea from './ui/UiTextarea.vue'

/** One field of a form with its label, hint and error, by the type Laravel gives it. */
defineProps<{ field: FormField; error?: string }>()
const model = defineModel<string | File | null>({ required: true })

const text = computed({
  get: () => (typeof model.value === 'string' ? model.value : ''),
  set: (value: string) => {
    model.value = value
  },
})
const file = computed({
  get: () => (model.value instanceof File ? model.value : null),
  set: (value: File | null) => {
    model.value = value
  },
})
</script>

<template>
  <UiField
    v-slot="{ id, describedBy, invalid }"
    :label="field.label"
    :hint="field.hint ?? undefined"
    :error="error"
    :required="field.required"
  >
    <ImageInput
      v-if="field.type === 'image'"
      :id="id"
      v-model="file"
      :current="field.value"
      :described-by="describedBy"
      :invalid="invalid"
    />
    <HtmlEditor v-else-if="field.type === 'html'" :id="id" v-model="text" :label="field.label" />
    <LinksInput
      v-else-if="field.type === 'links'"
      :id="id"
      v-model="text"
      :label="field.label"
      :described-by="describedBy"
      :invalid="invalid"
    />
    <UiTextarea
      v-else-if="field.type === 'textarea'"
      :id="id"
      v-model="text"
      grow
      :rows="3"
      :described-by="describedBy"
      :invalid="invalid"
    />
    <UiSelect
      v-else-if="field.type === 'select'"
      :id="id"
      v-model="text"
      :options="[{ value: '', label: 'Kies…' }, ...field.options]"
      :described-by="describedBy"
      :invalid="invalid"
    />
    <input
      v-else-if="field.type === 'checkbox'"
      :id="id"
      v-model="text"
      type="checkbox"
      true-value="1"
      false-value=""
    />
    <UiInput
      v-else
      :type="field.type === 'password' ? 'password' : 'text'"
      :autocomplete="field.type === 'password' ? 'new-password' : undefined"
      :id="id"
      v-model="text"
      :inputmode="field.type === 'number' ? 'numeric' : undefined"
      :disabled="field.locked"
      :described-by="describedBy"
      :invalid="invalid"
    />
  </UiField>
</template>
