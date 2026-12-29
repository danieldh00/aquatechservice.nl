<script setup lang="ts">
import { watch } from 'vue'
import { Head, Link, router, useForm } from '@inertiajs/vue3'
import type { ContactInfo, FormField, Photo } from '../model'
import { slugFrom } from '../slug'
import { showFirstError, valuesOf } from '../values'
import { useUnsavedGuard } from '../unsaved'
import { askDelete } from '../components/ui/ask-confirm'
import ContactCard from '../components/ContactCard.vue'
import FormSections from '../components/FormSections.vue'
import ProjectPhotos from '../components/ProjectPhotos.vue'
import UiAlert from '../components/ui/UiAlert.vue'
import UiButton from '../components/ui/UiButton.vue'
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
  contact?: ContactInfo
  photos?: { storePath: string; items: Photo[] }
}>()

const form = useForm(valuesOf(props.fields))
useUnsavedGuard(() => form.isDirty)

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
    onError: showFirstError,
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
  <UiAlert v-if="form.hasErrors" tone="error">Niet opgeslagen: kijk de rode meldingen na.</UiAlert>

  <ContactCard v-if="contact" v-bind="contact" />
  <form class="stack" novalidate @submit.prevent="save">
    <FormSections :form="form" :fields="fields" />
    <div><UiButton type="submit" variant="primary" :busy="form.processing">Opslaan</UiButton></div>
  </form>

  <ProjectPhotos v-if="photos" v-bind="photos" />
</template>
