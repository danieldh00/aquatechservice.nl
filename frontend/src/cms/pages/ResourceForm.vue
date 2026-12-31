<script setup lang="ts">
import { computed, watch } from 'vue'
import { Deferred, Head, Link, router, useForm, usePage } from '@inertiajs/vue3'
import type { ContactInfo, FormField, PageSearches, Photo, SeoFinding, SeoOffer } from '../model'
import { slugFrom } from '../slug'
import { searchFrom } from '../search'
import { showFirstError, valuesOf } from '../values'
import { useUnsavedGuard } from '../unsaved'
import { askArchive, askOnline } from '../components/ui/ask-confirm'
import ContactCard from '../components/ContactCard.vue'
import FormSections from '../components/FormSections.vue'
import ColleagueMfa from '../components/ColleagueMfa.vue'
import ProjectPhotos from '../components/ProjectPhotos.vue'
import SearchesCard from '../components/SearchesCard.vue'
import SeoCard from '../components/SeoCard.vue'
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
  /** Null for a new item and for content without a page of its own. */
  seoTips: SeoFinding[] | null
  /** Null when AI has nothing to add to the tips. */
  seoAi: SeoOffer | null
  /** Comes after the form; null when this kind of content or this site has no figures of Google. */
  searches?: PageSearches | null
  contact?: ContactInfo
  /** For a colleague who has MFA: where to take it off. */
  mfaPath?: string
  photos?: { storePath: string; items: Photo[] }
  /** For a page: the way to the page builder, and whether visitors see what was made there. */
  builder?: { path: string; live: boolean }
  /** For a page that visitors do not see yet. */
  draft?: { id: number; previewPath: string; publishPath: string }
}>()

const page = usePage()
/** The search that the user came for, from the figures of Google. */
const search = computed(() => searchFrom(page.url))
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

/** Puts a proposal of AI in its field; only Opslaan saves it. */
function fill(field: string, text: string): void {
  form[field] = text
}

/** The same at the end of a text. */
function add(field: string, html: string): void {
  const text = form[field]
  form[field] = (typeof text === 'string' ? text : '') + html
}

async function publish(): Promise<void> {
  if (props.draft && (await askOnline('Pagina')))
    router.post(props.draft.publishPath, { ids: [props.draft.id] })
}

async function remove(): Promise<void> {
  if (props.destroyPath !== null && (await askArchive(props.singular)))
    router.delete(props.destroyPath)
}
</script>

<template>
  <Head :title="title" />
  <UiPageHeader :title="title">
    <template #actions>
      <Link :href="indexPath" class="back">‹ {{ plural }}</Link>
      <UiButton v-if="builder" @click="router.visit(builder.path)"
        >Bewerken in paginabouwer</UiButton
      >
      <UiButton v-if="destroyPath" variant="danger" @click="remove">Verwijderen</UiButton>
      <UiButton variant="primary" :busy="form.processing" @click="save">Opslaan</UiButton>
    </template>
  </UiPageHeader>
  <UiAlert v-if="form.hasErrors" tone="error">Niet opgeslagen: kijk de rode meldingen na.</UiAlert>
  <UiAlert v-if="page.props.errors.ids" tone="error">{{ page.props.errors.ids }}</UiAlert>
  <UiAlert v-if="draft" tone="warning" class="draft">
    <span>Concept: bezoekers en Google zien deze pagina nog niet.</span>
    <a :href="draft.previewPath" target="_blank" rel="noopener">Voorbeeld</a>
    <UiButton :disabled="form.isDirty" @click="publish">Online zetten</UiButton>
    <span v-if="form.isDirty">Sla eerst je wijzigingen op.</span>
  </UiAlert>
  <UiAlert v-if="builder?.live" tone="warning"
    >{{ draft ? 'Deze pagina komt' : 'Bezoekers zien deze pagina' }} uit de paginabouwer. Van dit
    formulier tellen alleen nog Titel (in de voet en op de sitemap) en Zoekmachines.</UiAlert
  >

  <ContactCard v-if="contact" v-bind="contact" />
  <Deferred v-if="searches !== null" data="searches">
    <template #fallback
      ><p role="status" class="hint">Zoekopdrachten ophalen bij Google…</p></template
    >
    <SearchesCard v-if="searches" :searches="searches" :search="search" @fill="fill" @add="add" />
  </Deferred>
  <SeoCard v-if="seoTips" :tips="seoTips" :ai="seoAi" @fill="fill" />
  <form class="stack" novalidate @submit.prevent="save">
    <FormSections :form="form" :fields="fields" />
    <div><UiButton type="submit" variant="primary" :busy="form.processing">Opslaan</UiButton></div>
  </form>

  <ColleagueMfa v-if="mfaPath" :path="mfaPath" />
  <ProjectPhotos v-if="photos" v-bind="photos" />
</template>

<style scoped>
.draft {
  display: flex;
  flex-wrap: wrap;
  gap: 8px 14px;
  align-items: center;
}
</style>
