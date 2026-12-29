<script setup lang="ts">
import { computed } from 'vue'
import type { InertiaForm } from '@inertiajs/vue3'
import type { FormField } from '../model'
import FieldInput from './FieldInput.vue'
import UiCard from './ui/UiCard.vue'

/** The fields of a form, in a card per section. */
const {
  fields,
  form,
  closed = ['Zoekmachines'],
} = defineProps<{
  form: InertiaForm<Record<string, string | File | null>>
  fields: FormField[]
  /** The sections that start closed. */
  closed?: string[]
}>()

const values = computed(() => form as Record<string, string | File | null>)
const errors = computed<Partial<Record<string, string>>>(() => form.errors)
const sections = computed(() =>
  [...new Set(fields.map((field) => field.section))].map((name) => ({
    name,
    fields: fields.filter((field) => field.section === name),
  })),
)
</script>

<template>
  <UiCard
    v-for="section in sections"
    :key="section.name"
    :title="section.name || undefined"
    :folds="section.name !== ''"
    :start-open="!closed.includes(section.name)"
  >
    <FieldInput
      v-for="field in section.fields"
      :key="field.name"
      v-model="values[field.name]!"
      :field="field"
      :error="errors[field.name]"
    />
  </UiCard>
</template>
