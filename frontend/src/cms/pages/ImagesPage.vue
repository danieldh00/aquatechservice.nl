<script setup lang="ts">
import { computed, ref } from 'vue'
import { Head, Link, router, usePage } from '@inertiajs/vue3'
import { ApiError, lightenPhoto } from '../builder/api'
import { nameOf } from '../builder/shown'
import type { SeoOffer, SitePhoto } from '../model'
import {
  canBeLighter,
  filterIn,
  findPhotos,
  PHOTO_FILTERS,
  sizeOf,
  type PhotoFilter,
} from '../photos'
import { useUnsavedGuard } from '../unsaved'
import { askArchive } from '../components/ui/ask-confirm'
import PhotoAlt from '../components/PhotoAlt.vue'
import UiAlert from '../components/ui/UiAlert.vue'
import UiButton from '../components/ui/UiButton.vue'
import UiInput from '../components/ui/UiInput.vue'
import UiPageHeader from '../components/ui/UiPageHeader.vue'
import UiSelect from '../components/ui/UiSelect.vue'

/** All photos of the site with the pages that show them, also those inside a text. */
const props = defineProps<{
  photos: SitePhoto[]
  createPath: string
  altPath: string
  ai: SeoOffer
  lighterPath: string
  originalPath: string
}>()

const search = ref('')
const filter = ref<PhotoFilter>(filterIn(usePage().url))
const options = computed(() =>
  Object.entries(PHOTO_FILTERS).map(([value, label]) => ({
    value,
    label: `${label} (${String(findPhotos(props.photos, value as PhotoFilter, '').length)})`,
  })),
)
const found = computed(() => findPhotos(props.photos, filter.value, search.value))

const writing = ref(false)
const unsaved = new Set<string>()
useUnsavedGuard(() => unsaved.size > 0)
function mark(key: string, dirty: boolean): void {
  if (dirty) unsaved.add(key)
  else unsaved.delete(key)
}

const heavy = computed(() => findPhotos(props.photos, 'zwaar', '').filter(canBeLighter))
/** What it is doing now. */
const busy = ref<{ path: string; at: number; of: number } | null>(null)
const result = ref<{ tone: 'success' | 'warning'; text: string } | null>(null)

async function lighten(photos: SitePhoto[]): Promise<void> {
  result.value = null
  const failed: string[] = []
  for (const [index, photo] of photos.entries()) {
    busy.value = { path: photo.path, at: index + 1, of: photos.length }
    try {
      await lightenPhoto(props.lighterPath, photo)
    } catch (error) {
      if (!(error instanceof ApiError)) throw error
      failed.push(`${nameOf(photo.path)}: ${error.message}`)
    }
  }
  const done = photos.length - failed.length
  const text = `${done === 1 ? '1 foto is' : `${String(done)} foto's zijn`} lichter gemaakt.`
  result.value = {
    tone: failed.length === 0 ? 'success' : 'warning',
    text: [...(done > 0 ? [text] : []), ...failed].join(' '),
  }
  router.reload({
    onFinish: () => {
      busy.value = null
    },
  })
}

function putBack(path: string): void {
  result.value = null
  router.post(props.originalPath, { path }, { preserveScroll: true })
}

async function remove(path: string): Promise<void> {
  if (await askArchive('Foto')) router.delete(path, { preserveScroll: true })
}
</script>

<template>
  <Head title="Afbeeldingen" />
  <UiPageHeader
    title="Afbeeldingen"
    subtitle="Alle foto's van de site, ook die in een tekst, met de pagina's waar ze op staan."
  >
    <template #actions>
      <UiButton @click="router.visit(createPath)">Foto bij een dienst toevoegen</UiButton>
    </template>
  </UiPageHeader>

  <div class="filters" role="search">
    <UiInput
      v-model="search"
      type="search"
      placeholder="Zoek op naam of pagina"
      aria-label="Zoek op naam of pagina"
    />
    <UiSelect v-model="filter" :options="options" aria-label="Welke foto's" />
  </div>
  <p v-if="filter === 'ongebruikt'" class="hint">
    Bezoekers zien deze foto's nergens. Een concept kan ze wel gebruiken; dat telt hier niet mee.
  </p>
  <p v-if="filter === 'zonder-alt'" class="hint">
    Beschrijf wat er op de foto staat. Google en schermlezers gebruiken die tekst. Een foto die
    alleen versiering is, mag zonder.
    <template v-if="ai.ready"
      >Met AI-voorstel gaan de foto en de tekst van die pagina naar Anthropic. Controleer het
      voorstel en sla het zelf op.</template
    >
    <template v-else
      >AI kan een voorstel schrijven.
      <Link href="/instellingen/ai">Vul eerst een API-sleutel in</Link>.</template
    >
  </p>
  <div v-if="filter === 'zwaar'" class="lighter">
    <p class="hint">
      Deze foto's maken een pagina traag. Lichter maken geeft een kleinere WebP, op alle plekken
      tegelijk. Het origineel blijft bewaard en kun je terugzetten.
    </p>
    <UiButton
      v-if="heavy.length > 1"
      variant="primary"
      :busy="busy !== null"
      @click="lighten(heavy)"
      >Alle {{ heavy.length }} lichter maken</UiButton
    >
    <span v-if="busy" role="status">Foto {{ busy.at }} van {{ busy.of }}…</span>
  </div>
  <UiAlert v-if="result" :tone="result.tone">{{ result.text }}</UiAlert>
  <p v-if="found.length === 0" role="status">Geen foto's gevonden.</p>

  <ul class="photos">
    <li v-for="photo in found" :key="photo.path" class="photo">
      <a :href="photo.url" target="_blank" rel="noopener" class="picture"
        ><img :src="photo.url" :alt="nameOf(photo.path)" loading="lazy"
      /></a>
      <p class="name">
        <strong>{{ nameOf(photo.path) }}</strong>
        <span class="hint">{{ sizeOf(photo) }}</span>
      </p>
      <UiButton
        v-if="canBeLighter(photo)"
        :busy="busy?.path === photo.path"
        :disabled="busy !== null"
        :aria-label="`${nameOf(photo.path)} lichter maken`"
        @click="lighten([photo])"
        >Lichter maken</UiButton
      >
      <UiButton
        v-if="photo.originalSize !== null && photo.pages.length > 0"
        :disabled="busy !== null"
        :aria-label="`Origineel van ${nameOf(photo.path)} terugzetten`"
        @click="putBack(photo.path)"
        >Origineel terugzetten</UiButton
      >
      <p v-if="photo.pages.length === 0" class="hint">Op geen pagina te zien</p>
      <div v-for="page in photo.pages" :key="page.key" class="page">
        <Link :href="page.editPath">{{ page.label }}</Link>
        <span class="hint">{{ page.places.join(', ') }}</span>
        <PhotoAlt
          v-if="page.alt !== null"
          :path="photo.path"
          :page="page"
          :save-path="altPath"
          v-model:writing="writing"
          :ai="ai"
          @dirty="mark(`${photo.path} ${page.key}`, $event)"
        />
        <UiButton
          v-if="page.destroyPath !== null"
          variant="danger"
          @click="remove(page.destroyPath)"
          >Weghalen bij deze dienst</UiButton
        >
      </div>
    </li>
  </ul>
</template>

<style scoped>
.filters {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  max-width: 640px;
}

.filters > * {
  flex: 1 1 240px;
}

.lighter {
  display: grid;
  gap: 8px;
  justify-items: start;
}

.lighter p {
  margin: 0;
}

.photos {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
  gap: 14px;
  align-items: start;
  margin: 0;
  padding: 0;
  list-style: none;
}

.photo {
  display: grid;
  gap: 10px;
  min-width: 0;
  padding: 12px;
  border: 1px solid var(--color-border);
  border-radius: var(--radius-md);
  background: var(--color-surface);
  overflow-wrap: anywhere;
}

.picture img {
  display: block;
  width: 100%;
  height: 170px;
  border-radius: var(--radius-sm);
  background: var(--color-column);
  object-fit: contain;
}

.name {
  display: grid;
  gap: 2px;
  margin: 0;
  font-size: 14px;
}

.photo > .hint {
  margin: 0;
}

.page {
  display: grid;
  gap: 4px;
  justify-items: start;
  padding-top: 10px;
  border-top: 1px solid var(--color-border);
}

.page > form {
  width: 100%;
}
</style>
