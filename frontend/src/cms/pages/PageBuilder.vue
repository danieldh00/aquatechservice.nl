<script setup lang="ts">
import {
  computed,
  nextTick,
  onBeforeUnmount,
  onMounted,
  provide,
  ref,
  shallowRef,
  useTemplateRef,
} from 'vue'
import { Head, router } from '@inertiajs/vue3'
import '../builder/editor.css'
import type { Action } from '../builder/api'
import BlockPalette from '../builder/BlockPalette.vue'
import BlockSettings from '../builder/BlockSettings.vue'
import BlockTree from '../builder/BlockTree.vue'
import { kindOf, MAX_BLOCKS, type BlockType } from '../builder/editor-blocks'
import { EDITOR_KEY } from '../builder/editor-key'
import EditorIcon from '../builder/EditorIcon.vue'
import type { IconName } from '../builder/icons'
import LivePage from '../builder/LivePage.vue'
import type { BuilderProps } from '../builder/model'
import { DEVICES, type Device } from '../builder/page-frame'
import PagePanel from '../builder/PagePanel.vue'
import RichBar from '../builder/RichBar.vue'
import { usePageDraft } from '../builder/use-page-draft'
import { askConfirm } from '../components/ui/ask-confirm'
import UiButton from '../components/ui/UiButton.vue'
import UiDialog from '../components/ui/UiDialog.vue'
import { useUnsavedGuard } from '../unsaved'

/**
 * The page builder, taken over from the Aquatech webshop: on the left the panel, on the right the page of the site. The
 * bar on top has the choice of page, undo and redo, the screen width, the example and publishing. Every change is saved as
 * a draft by itself. On a phone the panel is a sheet above four buttons at the bottom.
 */
const props = defineProps<BuilderProps>()

const draft = usePageDraft(props.path, props.state, props.lists)
const { blocks, selected, state: stored } = draft
useUnsavedGuard(() => draft.unsaved.value)

/* ---------- messages ---------- */

const failure = ref<string | null>(null)
const status = computed(() => {
  const error = failure.value ?? draft.saveError.value
  if (error !== null) return { text: error, error: true }
  if (draft.saving.value || draft.unsaved.value) return { text: 'Concept opslaan…', error: false }
  if (stored.value.hasDraft) return { text: 'Concept opgeslagen', error: false }
  if (props.isDraft) return { text: 'Pagina is een concept', error: false }
  return { text: stored.value.live ? 'Alles staat live' : 'Gewone pagina', error: false }
})

function fail(message: string): void {
  failure.value = message
}

/* ---------- pages ---------- */

provide(EDITOR_KEY, {
  images: ref(props.images),
  uploadPath: props.uploadPath,
  fail,
  linkChoices: [
    ...props.pages.map((page) => ({ path: encodeURI(page.address), label: page.name })),
    ...props.lists.services.map((tile) => ({ path: tile.path, label: `Dienst: ${tile.title}` })),
    ...props.lists.projects.map((tile) => ({ path: tile.path, label: `Project: ${tile.title}` })),
  ],
})

/** Goes to another screen; the draft is saved first. When that fails, the screen asks. */
async function go(to: string): Promise<void> {
  live.value?.leaveText()
  await draft.save()
  router.visit(to)
}

function choosePage(event: Event): void {
  const chosen = (event.target as HTMLSelectElement).value
  void go(props.path.replace(/\d+$/, chosen))
}

/* ---------- panel ---------- */

type Tab = 'blocks' | 'tree' | 'settings' | 'page'
const TABS: [Tab, string, IconName][] = [
  ['blocks', 'Blokken', 'plus'],
  ['tree', 'Opbouw', 'layers'],
  ['settings', 'Instellingen', 'cog'],
  ['page', 'Pagina', 'page'],
]

const phoneQuery = window.matchMedia('(max-width: 820px)')
const narrow = ref(phoneQuery.matches)
const tab = ref<Tab>('blocks')
/** On a phone: the sheet is open. */
const sheet = ref(false)
const editing = ref(true)
const device = ref<Device>(narrow.value ? 'phone' : 'pc')
const live = useTemplateRef('live')

function setNarrow(event: MediaQueryListEvent): void {
  narrow.value = event.matches
  if (!event.matches && tab.value === 'tree') tab.value = 'blocks'
}

/** On a wide screen the list of blocks stands below the palette, so there are three tabs. */
const tabs = computed(() => (narrow.value ? TABS : TABS.filter(([key]) => key !== 'tree')))

function openTab(next: Tab): void {
  sheet.value = !(narrow.value && sheet.value && tab.value === next)
  tab.value = next
  if (next !== 'blocks') insertAt.value = null
}

/* ---------- blocks ---------- */

/** The place of the plus that was chosen last; the next block goes there. */
const insertAt = ref<number | null>(null)
/** The field that a click on a picture opens in the panel. */
const openPath = ref<string>()
const block = computed(() => draft.find(selected.value))
const used = computed(() => blocks.value.map((entry) => entry.type))
const page = computed(() => (editing.value ? draft.page.value : draft.example()))

function select(uid: number | null, picture?: string): void {
  if (uid === null && selected.value === null) return
  selected.value = uid
  insertAt.value = null
  openPath.value = picture
  if (uid === null) {
    if (tab.value === 'settings') tab.value = 'blocks'
  } else if (!narrow.value || picture !== undefined) {
    tab.value = 'settings'
    if (picture !== undefined) sheet.value = true
  }
}

function add(type: BlockType, place: number | null = insertAt.value): void {
  if (live.value?.wasDragged() === true && place === null) return
  const added = draft.add(type, place ?? undefined)
  insertAt.value = null
  sheet.value = false
  if (added === null) return
  if (!narrow.value) tab.value = 'settings'
  void live.value?.reveal(added.uid)
}

function dragNew(event: PointerEvent, type: BlockType): void {
  live.value?.startDrag(event, kindOf(type).label, (place) => {
    add(type, place)
  })
}

function insert(place: number): void {
  selected.value = null
  tab.value = 'blocks'
  sheet.value = true
  insertAt.value = place
}

function choose(uid: number): void {
  select(uid)
  if (narrow.value) sheet.value = false
  void live.value?.reveal(uid)
}

function actOnBlock(action: 'settings' | 'copy' | 'remove'): void {
  const uid = selected.value
  if (uid === null) return
  if (action === 'settings') {
    tab.value = 'settings'
    sheet.value = true
  } else if (action === 'copy') {
    draft.copy(uid)
    if (selected.value !== null) void live.value?.reveal(selected.value)
  } else {
    draft.remove(uid)
    if (tab.value === 'settings') tab.value = 'blocks'
  }
}

/* ---------- typing on the page ---------- */

const richArea = shallowRef<HTMLElement | null>(null)
/** The address of a link or an image is being chosen: the text on the page keeps waiting for the cursor. */
const asking = ref(false)

function setRich(area: HTMLElement | null): void {
  if (!asking.value) richArea.value = area
}

function release(): void {
  if (!asking.value) draft.release()
}

/* ---------- publishing ---------- */

const busy = ref(false)
const publishable = computed(
  () =>
    blocks.value.length > 0 && (draft.unsaved.value || stored.value.hasDraft || !stored.value.live),
)

/** Runs an action of the bar or the panel; only one at a time. */
async function run(action: () => Promise<unknown>): Promise<void> {
  if (busy.value) return
  failure.value = null
  busy.value = true
  try {
    live.value?.leaveText()
    await nextTick()
    await action()
  } catch (error) {
    fail(error instanceof Error ? error.message : 'Er ging iets mis.')
  } finally {
    busy.value = false
  }
}

const QUESTIONS = {
  publish: {
    title: 'Pagina uit de paginabouwer tonen',
    text: 'Vanaf nu zien bezoekers deze pagina zoals je hem hier maakt. De teksten en foto’s in de gewone bewerker tellen dan niet meer voor deze pagina. Je kunt altijd terug bij Pagina.',
    confirm: 'Publiceren',
  },
  discard: {
    title: 'Concept weggooien',
    text: 'Alles wat nog niet gepubliceerd is, gaat weg.',
    confirm: 'Weggooien',
    danger: true,
  },
  revert: {
    title: 'Vorige versie terugzetten',
    text: 'Bezoekers zien meteen weer de vorige versie. Een concept gaat weg.',
    confirm: 'Terugzetten',
  },
  off: {
    title: 'Terug naar de gewone pagina',
    text: 'Bezoekers zien meteen weer de pagina uit de gewone bewerker. Wat je hier hebt gemaakt, blijft bewaard.',
    confirm: 'Terug naar de gewone pagina',
  },
}

async function act(action: Action): Promise<void> {
  // On a draft of a page none of this reaches a visitor; only throwing something away is worth a question.
  const isKnown = action === 'publish' && (stored.value.live || props.isDraft)
  if (!isKnown && !(await askConfirm(QUESTIONS[action]))) return
  await run(() => draft.act(action))
}

/** Opens the draft as a visitor would see it. */
async function openPreview(): Promise<void> {
  // The tab opens at the click, otherwise the browser blocks it.
  const tabOfPreview = window.open('about:blank', '_blank')
  await run(async () => {
    if ((await draft.save()) && tabOfPreview !== null)
      tabOfPreview.location.href = `${props.path}/voorbeeld`
    else tabOfPreview?.close()
  })
}

/* ---------- keys ---------- */

function onKeydown(event: KeyboardEvent): void {
  const key = event.key.toLowerCase()
  if (!(event.ctrlKey || event.metaKey) || (key !== 'z' && key !== 'y')) return
  if (document.querySelector('dialog[open]') !== null) return
  event.preventDefault()
  if (key === 'y' || event.shiftKey) draft.redo()
  else draft.undo()
}

onMounted(() => {
  // Without an answer nothing is lost: saving over a newer version asks first.
  draft.refresh().catch(() => undefined)
  window.addEventListener('keydown', onKeydown)
  phoneQuery.addEventListener('change', setNarrow)
})
onBeforeUnmount(() => {
  window.removeEventListener('keydown', onKeydown)
  phoneQuery.removeEventListener('change', setNarrow)
})
</script>

<template>
  <Head :title="`Paginabouwer: ${title}`" />
  <div class="live-screen">
    <div class="live-editor">
      <header class="live-bar">
        <h1 class="live-hidden">Pagina bewerken: {{ title }}</h1>
        <template v-if="editing">
          <button
            type="button"
            class="live-bar-button"
            aria-label="Terug naar Pagina's"
            title="Terug naar Pagina's"
            @click="go(indexPath)"
          >
            <EditorIcon name="close" />
          </button>
          <select class="live-bar-pages" aria-label="Pagina" @change="choosePage">
            <option
              v-for="entry in pages"
              :key="entry.id"
              :value="entry.id"
              :selected="path.endsWith(`/${entry.id}`)"
            >
              {{ entry.name }} ({{ entry.address }})
            </option>
          </select>
          <span class="live-bar-set">
            <button
              type="button"
              class="live-bar-button"
              aria-label="Ongedaan maken"
              title="Ongedaan maken (Ctrl+Z)"
              :disabled="draft.past.value.length === 0"
              @click="draft.undo"
            >
              <EditorIcon name="undo" />
            </button>
            <button
              type="button"
              class="live-bar-button"
              aria-label="Opnieuw"
              title="Opnieuw (Ctrl+Y)"
              :disabled="draft.future.value.length === 0"
              @click="draft.redo"
            >
              <EditorIcon name="redo" />
            </button>
          </span>
        </template>
        <button v-else type="button" class="live-bar-button wide" @click="editing = true">
          <EditorIcon name="pencil" />Terug naar bewerken
        </button>
        <span class="live-bar-set live-devices" role="group" aria-label="Schermbreedte">
          <button
            v-for="([label], key) in DEVICES"
            :key="key"
            type="button"
            class="live-bar-button"
            :aria-label="label"
            :title="label"
            :aria-pressed="device === key"
            @click="device = key"
          >
            <EditorIcon :name="key" />
          </button>
        </span>
        <span class="live-status" :class="{ error: status.error }" role="status">{{
          status.text
        }}</span>
        <template v-if="editing">
          <button
            type="button"
            class="live-bar-button wide"
            aria-label="Voorbeeld"
            title="Voorbeeld"
            @click="
              () => {
                live?.leaveText()
                editing = false
                sheet = false
              }
            "
          >
            <EditorIcon name="eye" /><span>Voorbeeld</span>
          </button>
          <button
            type="button"
            class="live-bar-button wide publish"
            :disabled="busy || !publishable"
            @click="act('publish')"
          >
            Publiceren
          </button>
        </template>
      </header>

      <div class="live-work">
        <aside v-if="editing" class="live-panel" :class="{ open: sheet }" aria-label="Paneel">
          <nav class="live-tabs" aria-label="Onderdelen van de paginabouwer">
            <button
              v-for="[key, label, icon] in tabs"
              :key="key"
              type="button"
              :aria-pressed="tab === key && (!narrow || sheet)"
              @click="openTab(key)"
            >
              <EditorIcon v-if="narrow" :name="icon" />{{ label }}
            </button>
          </nav>
          <div class="live-scroll" tabindex="-1">
            <BlockPalette
              v-if="tab === 'blocks'"
              :used="used"
              :full="blocks.length >= MAX_BLOCKS"
              :placed="insertAt !== null"
              :narrow="narrow"
              @add="add($event)"
              @drag="dragNew"
            />
            <BlockTree
              v-if="tab === 'tree' || (tab === 'blocks' && !narrow)"
              :blocks="blocks"
              :selected="selected"
              @choose="choose"
              @move="draft.moveTo"
            />
            <BlockSettings
              v-if="tab === 'settings'"
              :block="block"
              :open="openPath"
              @change="(field, value) => block && draft.setField(block.uid, field, value)"
              @look="(look) => block && draft.setLook(block.uid, look)"
            />
            <PagePanel
              v-if="tab === 'page'"
              :address="address"
              :form-path="formPath"
              :is-draft="isDraft"
              :state="stored"
              @act="(action) => (action === 'open' ? openPreview() : act(action))"
            />
          </div>
        </aside>
        <section class="live-view" aria-label="De pagina">
          <RichBar v-if="editing && richArea" :area="richArea" @asking="asking = $event" />
          <LivePage
            ref="live"
            :page="page"
            :blocks="blocks"
            :selected="selected"
            :editing="editing"
            :device="device"
            :path="`/${address}`"
            :footer="footer"
            :styles="styles"
            @select="select"
            @type="draft.typeField"
            @hold="draft.hold"
            @release="release"
            @rich="setRich"
            @move="draft.moveTo"
            @insert="insert"
            @act="actOnBlock"
            @undo="draft.undo"
            @redo="draft.redo"
          />
        </section>
      </div>

      <!-- Closed by the browser itself (Escape twice): the next save asks again. -->
      <UiDialog
        v-if="draft.conflict.value"
        open
        title="Iemand anders heeft deze pagina aangepast"
        @update:open="draft.conflict.value = false"
      >
        <p>
          Terwijl jij bezig was, is er een nieuwere versie opgeslagen. Welke versie wil je houden?
        </p>
        <template #actions>
          <UiButton :disabled="busy" @click="run(draft.takeTheirs)"
            >De andere versie laden</UiButton
          >
          <UiButton variant="primary" :disabled="busy" @click="run(draft.overwrite)"
            >Mijn versie bewaren</UiButton
          >
        </template>
      </UiDialog>
    </div>
  </div>
</template>
