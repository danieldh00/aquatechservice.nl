<script setup lang="ts">
import { computed, nextTick, watch } from 'vue'
import { Head, Link, router, useForm } from '@inertiajs/vue3'
import type { FormField, Photo } from '../model'
import { slugFrom } from '../slug'
import { useUnsavedGuard } from '../unsaved'
import { askDelete } from '../components/ui/ask-confirm'
import FieldInput from '../components/FieldInput.vue'
import ProjectPhotos from '../components/ProjectPhotos.vue'
import UiAlert from '../components/ui/UiAlert.vue'
import UiButton from '../components/ui/UiButton.vue'
import UiCard from '../components/ui/UiCard.vue'
import UiPageHeader from '../components/ui/UiPageHeader.vue'

/** The form of every kind of content; the fields come from its Resource in Laravel. */
const props = defineProps<{
  title: string
  singular: string
  plural: string
  indexPath: string
  savePath: string
  destroyPath: string | null
  isNew: boolean
  fields: FormField[]
  photos?: { storePath: string; items: Photo[] }
}>()

/** An image starts empty: without a new file the one that is there stays. */
function valuesOf(fields: FormField[]): Record<string, string | File | null> {
  return Object.fromEntries(
    fields.map((field) => [field.name, field.type === 'image' ? null : (field.value ?? '')]),
  )
}

const form = useForm(valuesOf(props.fields))
useUnsavedGuard(() => form.isDirty)

const sections = computed(() =>
  [...new Set(props.fields.map((field) => field.section))].map((name) => ({
    name,
    fields: props.fields.filter((field) => field.section === name),
  })),
)

const errors = computed<Partial<Record<string, string>>>(() => form.errors)
const hasErrors = computed(() => Object.keys(errors.value).length > 0)

// A new item gets its address from the title, until the user types one.
const slugField = props.isNew ? props.fields.find((field) => field.type === 'slug') : undefined
let madeSlug = ''
watch(
  () => form.title,
  (title) => {
    if (!slugField || typeof title !== 'string' || form[slugField.name] !== madeSlug) return
    madeSlug = slugFrom(title)
    form[slugField.name] = madeSlug
  },
)

function save(): void {
  form.post(props.savePath, {
    forceFormData: true,
    preserveScroll: 'errors',
    onSuccess: () => {
      form.defaults(valuesOf(props.fields)).reset()
    },
    onError: () => {
      void nextTick(() => {
        document.querySelectorAll('details:has([role="alert"])').forEach((card) => {
          card.setAttribute('open', '')
        })
        document.querySelector('form [role="alert"]')?.scrollIntoView({ block: 'center' })
      })
    },
  })
}

async function remove(): Promise<void> {
  if (props.destroyPath !== null && (await askDelete(props.singular)))
    router.delete(props.destroyPath)
}
</script>

<template>
  <Head :title="title" />
  <UiPageHeader :title="title">
    <template #actions>
      <Link :href="indexPath" class="back">‹ {{ plural }}</Link>
      <UiButton v-if="destroyPath" variant="danger" @click="remove">Verwijderen</UiButton>
      <UiButton variant="primary" :busy="form.processing" @click="save">Opslaan</UiButton>
    </template>
  </UiPageHeader>
  <UiAlert v-if="hasErrors" tone="error">Niet opgeslagen: kijk de rode meldingen na.</UiAlert>

  <form class="stack" novalidate @submit.prevent="save">
    <UiCard
      v-for="section in sections"
      :key="section.name"
      :title="section.name || undefined"
      :folds="section.name !== ''"
      :start-open="section.name !== 'Zoekmachines'"
    >
      <FieldInput
        v-for="field in section.fields"
        :key="field.name"
        v-model="form[field.name]!"
        :field="field"
        :error="errors[field.name]"
      />
    </UiCard>
    <div><UiButton type="submit" variant="primary" :busy="form.processing">Opslaan</UiButton></div>
  </form>

  <ProjectPhotos v-if="photos" v-bind="photos" />
</template>
