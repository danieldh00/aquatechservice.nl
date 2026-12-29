<script setup lang="ts">
import {
  computed,
  nextTick,
  onBeforeUnmount,
  onMounted,
  ref,
  shallowRef,
  useTemplateRef,
  watch,
  type Directive,
} from 'vue'

import type { BuiltBlock } from '../../site/blocks'
import type { SharedProps } from '../../site/model'
import { kindOf, MAX_BLOCKS, type EditorBlock } from './editor-blocks'
import EditorIcon from './EditorIcon.vue'
import marks from './frame.css?inline'
import PageContent from './PageContent.vue'
import { DEVICES, boxOf, frameDocument, placeAt, textOf, type Box, type Device } from './page-frame'

/**
 * The live page: the page of the site in a frame with the width of a pc, tablet or phone. Clicking selects a block, clicking a
 * text lets you type in it, and the bar of the selected block moves, copies and removes it. Dragging a block (from the
 * list or by its grip) shows a line where it lands. What happens is reported; the page draft does the work.
 */
const props = defineProps<{
  page: BuiltBlock[]
  blocks: EditorBlock[]
  selected: number | null
  editing: boolean
  device: Device
  path: string
  footer: SharedProps['footer']
  styles: string[]
}>()

const emit = defineEmits<{
  select: [uid: number | null, picture?: string]
  type: [uid: number, path: string, value: string]
  hold: [uid: number]
  release: []
  rich: [area: HTMLElement | null]
  move: [uid: number, place: number]
  insert: [place: number]
  act: [action: 'settings' | 'copy' | 'remove']
  undo: []
  redo: []
}>()

/** Puts an element of the overlay on its place. */
const vPlace: Directive<HTMLElement, Partial<Box>> = (element, { value }) => {
  for (const side of ['left', 'top', 'width', 'height'] as const) {
    const size = value[side]
    element.style[side] = size === undefined ? '' : `${String(Math.round(size))}px`
  }
}

const stage = useTemplateRef<HTMLElement>('stage')
const frame = useTemplateRef<HTMLIFrameElement>('frame')
const body = shallowRef<HTMLElement | null>(null)
const layer = shallowRef<HTMLElement | null>(null)
const source = frameDocument(props.styles, marks)

/* ---------- size ---------- */

const scale = ref(1)

function fit(): void {
  const room = stage.value
  const element = frame.value
  if (room === null || element === null) return
  const width = DEVICES[props.device][1]
  const space = room.clientWidth < 600 ? 0 : 32
  scale.value = Math.min(1, (room.clientWidth - space) / width)
  const height = (room.clientHeight - space) / scale.value
  element.style.width = `${String(width)}px`
  element.style.height = `${String(Math.floor(height))}px`
  element.style.transform = `scale(${String(scale.value)})`
  element.style.left = `${String(Math.max(0, (room.clientWidth - width * scale.value) / 2))}px`
  element.style.top = `${String(space / 2)}px`
  layer.value?.style.setProperty('--edit-zoom', String(1 / scale.value))
  measure()
}

/* ---------- the overlay ---------- */

const hovered = ref<number | null>(null)
const boxes = ref(new Map<number, Box>())
const pageWidth = ref(0)
/** Where the first block of an empty page comes: below what the page shows of itself. */
const emptyTop = ref(0)
let measuring = 0

const uidOf = (element: Element | null): number | null => {
  const key = element?.closest('[data-block]')?.getAttribute('data-block')
  return key === undefined || key === null ? null : Number(key.split('.')[0])
}

/** Finds the places of the blocks again, once per frame. */
function measure(): void {
  if (measuring !== 0) return
  measuring = requestAnimationFrame(() => {
    measuring = 0
    if (body.value === null) return
    const next = new Map<number, Box>()
    body.value.querySelectorAll('[data-block]').forEach((element) => {
      const uid = uidOf(element)
      if (uid !== null) next.set(uid, boxOf(element))
    })
    boxes.value = next
    pageWidth.value = body.value.clientWidth
    const head = body.value.querySelector('.edit-around')
    emptyTop.value = head === null ? 240 : boxOf(head).top + boxOf(head).height + 60
  })
}

const order = computed(() =>
  props.blocks.flatMap((block) => {
    const box = boxes.value.get(block.uid)
    return box === undefined ? [] : [box]
  }),
)
const selectedPlace = computed(() =>
  props.blocks.findIndex((block) => block.uid === props.selected),
)
const selectedBlock = computed(() => props.blocks[selectedPlace.value])
const selectedBox = computed(() =>
  props.selected === null ? undefined : boxes.value.get(props.selected),
)
const hoveredBox = computed(() =>
  hovered.value === null || hovered.value === props.selected
    ? undefined
    : boxes.value.get(hovered.value),
)

/** The green plus signs: above and below the selected block, below the one under the mouse, and one on an empty page. */
const plusses = computed(() => {
  const at = (box: Box, below: boolean, place: number) => ({
    place,
    box: { left: box.left + box.width / 2, top: box.top + (below ? box.height : 0) },
  })
  const list: { place: number; box: Partial<Box> }[] = []
  if (selectedBox.value)
    list.push(
      at(selectedBox.value, false, selectedPlace.value),
      at(selectedBox.value, true, selectedPlace.value + 1),
    )
  else if (hoveredBox.value)
    list.push(
      at(
        hoveredBox.value,
        true,
        props.blocks.findIndex((block) => block.uid === hovered.value) + 1,
      ),
    )
  else if (props.blocks.length === 0)
    list.push({ place: 0, box: { left: pageWidth.value / 2, top: emptyTop.value } })
  return list
})

const lineTop = computed(() => {
  const place = dropPlace.value
  if (place === null) return null
  const next = order.value[place]
  const last = order.value[order.value.length - 1]
  return next?.top ?? (last === undefined ? emptyTop.value : last.top + last.height)
})

/** Brings a block into view. */
async function reveal(uid: number): Promise<void> {
  await nextTick()
  const element = [...(body.value?.querySelectorAll('[data-block]') ?? [])].find(
    (candidate) => uidOf(candidate) === uid,
  )
  const view = frame.value?.contentWindow
  if (element === undefined || !view) return
  const box = boxOf(element)
  const calm = window.matchMedia('(prefers-reduced-motion: reduce)').matches
  if (box.top < view.scrollY + 60 || box.top > view.scrollY + view.innerHeight - 160)
    view.scrollTo({ top: Math.max(0, box.top - 80), behavior: calm ? 'auto' : 'smooth' })
}

/* ---------- dragging ---------- */

const dropPlace = ref<number | null>(null)
const ghost = ref<{ label: string; left: number; top: number } | null>(null)
let stopDrag: (() => void) | null = null
/** After a drag the browser also sends a click; that one is not meant. */
let dragged = false

/**
 * Follows the pointer from a grip or a block in the list. Below 6 pixels it is a click; above that a line shows where the
 * block lands and `drop` gets that place. Near the top and bottom the page scrolls along.
 */
function startDrag(event: PointerEvent, label: string, drop: (place: number) => void): void {
  const grip = event.currentTarget as HTMLElement | null
  const element = frame.value
  const view = element?.contentWindow
  if (grip === null || element === null || !view || event.button !== 0) return
  const inside = grip.ownerDocument !== document
  const begin = { x: event.clientX, y: event.clientY }
  let spot = begin
  let scrolling = 0
  dragged = false
  grip.setPointerCapture(event.pointerId)

  /** The pointer in the page (null when it is outside the frame) and in the app. */
  const placeOfPointer = () => {
    const rect = element.getBoundingClientRect()
    const page = inside
      ? spot
      : { x: (spot.x - rect.left) / scale.value, y: (spot.y - rect.top) / scale.value }
    const app = inside
      ? { x: rect.left + spot.x * scale.value, y: rect.top + spot.y * scale.value }
      : spot
    return {
      page:
        page.x >= 0 && page.y >= -40 && page.x <= view.innerWidth && page.y <= view.innerHeight
          ? page
          : null,
      app,
    }
  }
  const show = (): void => {
    const { page, app } = placeOfPointer()
    dropPlace.value = page === null ? null : placeAt(order.value, page.y + view.scrollY)
    ghost.value = { label, left: app.x + 14, top: app.y + 14 }
  }
  const scroll = (): void => {
    const { page } = placeOfPointer()
    const edge = 70
    if (page !== null && page.y < edge) view.scrollBy(0, (page.y - edge) / 4)
    else if (page !== null && page.y > view.innerHeight - edge)
      view.scrollBy(0, (page.y - view.innerHeight + edge) / 4)
    show()
    scrolling = requestAnimationFrame(scroll)
  }
  const move = (moved: PointerEvent): void => {
    spot = { x: moved.clientX, y: moved.clientY }
    if (dragged || Math.hypot(spot.x - begin.x, spot.y - begin.y) < 6) return
    dragged = true
    scroll()
  }
  const end = (ended: PointerEvent): void => {
    const place = dropPlace.value
    stopDrag?.()
    if (ended.type === 'pointerup' && dragged && place !== null) drop(place)
    setTimeout(() => {
      dragged = false
    })
  }
  stopDrag = () => {
    cancelAnimationFrame(scrolling)
    grip.removeEventListener('pointermove', move)
    grip.removeEventListener('pointerup', end)
    grip.removeEventListener('pointercancel', end)
    dropPlace.value = null
    ghost.value = null
    stopDrag = null
  }
  grip.addEventListener('pointermove', move)
  grip.addEventListener('pointerup', end)
  grip.addEventListener('pointercancel', end)
}

function dragSelected(event: PointerEvent): void {
  const block = selectedBlock.value
  if (block !== undefined)
    startDrag(event, kindOf(block.type).label, (place) => {
      emit('move', block.uid, place)
    })
}

/* ---------- clicking and typing on the page ---------- */

/** The element of the page an event is about; the overlay takes care of itself. */
function targetOf(event: Event): Element | null {
  const target = event.target as Node | null
  const element =
    target?.nodeType === Node.ELEMENT_NODE ? (target as Element) : (target?.parentElement ?? null)
  return element === null || layer.value?.contains(element) === true ? null : element
}

const EDITABLE = '[data-text],[data-rich]'

/** Nothing on the page leaves the editor: links, buttons and forms do nothing, a click selects. */
function onClick(event: MouseEvent): void {
  const target = targetOf(event)
  if (target === null) return
  event.preventDefault()
  // The components of the site must not hear it either: the menu would open.
  event.stopPropagation()
  if (!props.editing) return
  const uid = uidOf(target)
  const picture =
    target.closest(EDITABLE) === null
      ? target.closest('[data-picture]')?.getAttribute('data-picture')
      : null
  emit('select', uid, uid === props.selected ? (picture ?? undefined) : undefined)
}

function onFocus(event: Event): void {
  const area = targetOf(event)?.closest<HTMLElement>(EDITABLE) ?? null
  if (area === null) return
  const uid = uidOf(area)
  if (uid === null) return
  emit('hold', uid)
  emit('select', uid)
  emit('rich', area.hasAttribute('data-rich') ? area : null)
}

function onBlur(event: FocusEvent): void {
  if (targetOf(event)?.closest(EDITABLE) === null) return
  emit('rich', null)
  emit('release')
}

function onInput(event: Event): void {
  const area = targetOf(event)?.closest<HTMLElement>(EDITABLE) ?? null
  if (area === null) return
  const uid = uidOf(area)
  const rich = area.getAttribute('data-rich')
  const path = area.getAttribute('data-text')
  if (uid === null) return
  // A browser leaves a line break in a text that was emptied; without it the hint shows again.
  if (rich === null && area.textContent.trim() === '') area.textContent = ''
  if (rich !== null) emit('type', uid, rich, area.innerHTML)
  else if (path !== null) emit('type', uid, path, textOf(area, LONG.test(path)))
  measure()
}

/** Texts with more than one line; Enter leaves the other ones. */
const LONG = /(^|\.)(text|answer)$/

function onKeydown(event: KeyboardEvent): void {
  const key = event.key.toLowerCase()
  if ((event.ctrlKey || event.metaKey) && (key === 'z' || key === 'y')) {
    event.preventDefault()
    leaveText()
    if (key === 'y' || event.shiftKey) emit('redo')
    else emit('undo')
    return
  }
  const area = targetOf(event)?.closest<HTMLElement>(EDITABLE) ?? null
  if (event.key === ' ' && area?.closest('summary')) {
    // In a question the space key would open or close the answer instead of typing a space.
    event.preventDefault()
    insertText(area, ' ')
  } else if (event.key === 'Escape') leaveText()
  else if (area === null && event.key === 'Delete' && props.editing && props.selected !== null)
    emit('act', 'remove')
  else if (
    area !== null &&
    event.key === 'Enter' &&
    !area.hasAttribute('data-rich') &&
    !LONG.test(area.getAttribute('data-text') ?? '')
  ) {
    event.preventDefault()
    leaveText()
  }
}

/** The second half of the space key in a question, see onKeydown. */
function onKeyup(event: KeyboardEvent): void {
  if (event.key === ' ' && targetOf(event)?.closest('summary') !== null) event.preventDefault()
}

/** Puts text at the cursor. */
function insertText(area: HTMLElement, text: string): void {
  // execCommand is the only way that keeps the browser's own typing history.
  // eslint-disable-next-line @typescript-eslint/no-deprecated
  area.ownerDocument.execCommand('insertText', false, text)
}

/** Pasting keeps only the text, so no layout from other programs comes along. */
function onPaste(event: ClipboardEvent): void {
  const area = targetOf(event)?.closest<HTMLElement>(EDITABLE)
  if (!area) return
  event.preventDefault()
  const text = event.clipboardData?.getData('text/plain') ?? ''
  insertText(
    area,
    area.hasAttribute('data-rich') || LONG.test(area.getAttribute('data-text') ?? '')
      ? text
      : text.replace(/\s+/g, ' '),
  )
}

function onPointer(event: PointerEvent): void {
  if (event.pointerType !== 'mouse' || !props.editing || dropPlace.value !== null) return
  const target = targetOf(event)
  if (target !== null) hovered.value = uidOf(target)
}

/** Also keeps the contact form of the site from hearing that it is sent. */
const prevent = (event: Event): void => {
  event.preventDefault()
  event.stopPropagation()
}

/** Ends typing on the page. */
function leaveText(): void {
  const active = frame.value?.contentDocument?.activeElement
  if (active !== null && active !== undefined && active !== body.value)
    (active as HTMLElement).blur()
}

/* ---------- the document ---------- */

let sizes: ResizeObserver | null = null
let growth: ResizeObserver | null = null

/** The frame is ready: draw the page in its body, and the overlay next to it. */
function ready(): void {
  const page = frame.value?.contentDocument
  if (!page) return
  const top = page.createElement('div')
  top.className = 'edit-layer'
  page.documentElement.append(top)
  page.addEventListener('click', onClick, true)
  page.addEventListener('submit', prevent, true)
  page.addEventListener('dragstart', prevent)
  // Dropping puts HTML of another page in a text.
  page.addEventListener('drop', prevent)
  page.addEventListener('focusin', onFocus)
  page.addEventListener('focusout', onBlur)
  page.addEventListener('input', onInput)
  page.addEventListener('keydown', onKeydown)
  page.addEventListener('keyup', onKeyup)
  page.addEventListener('paste', onPaste)
  page.addEventListener('pointermove', onPointer)
  page.addEventListener('pointerleave', () => {
    hovered.value = null
  })
  page.addEventListener('load', measure, true)
  page.addEventListener('toggle', measure, true)
  body.value = page.body
  layer.value = top
  growth = new ResizeObserver(measure)
  growth.observe(page.body)
  fit()
}

watch(
  () => props.editing,
  (editing) => {
    frame.value?.contentDocument?.documentElement.classList.toggle('editing', editing)
  },
)
watch(body, (element) => {
  element?.ownerDocument.documentElement.classList.toggle('editing', props.editing)
})
watch(
  () => [props.page, props.selected, props.editing],
  () => {
    void nextTick(measure)
  },
)
watch(
  () => props.device,
  () => {
    void nextTick(fit)
  },
)

onMounted(() => {
  sizes = new ResizeObserver(fit)
  if (stage.value !== null) sizes.observe(stage.value)
})
onBeforeUnmount(() => {
  stopDrag?.()
  sizes?.disconnect()
  growth?.disconnect()
  cancelAnimationFrame(measuring)
})

defineExpose({
  startDrag,
  reveal,
  leaveText,
  /** True right after a drag: the click that follows it is not meant. */
  wasDragged: () => dragged,
})
</script>

<template>
  <div ref="stage" class="live-stage" :class="device">
    <iframe
      ref="frame"
      class="live-frame"
      title="De pagina zoals op de site"
      :srcdoc="source"
      @load="ready"
    />
    <Teleport v-if="body" :to="body">
      <PageContent
        :key="String(editing)"
        :blocks="page"
        :path="path"
        :footer="footer"
        :editing="editing"
      />
    </Teleport>
    <Teleport v-if="layer && editing" :to="layer">
      <div v-if="hoveredBox && dropPlace === null" v-place="hoveredBox" class="edit-box hover" />
      <!-- Hidden while dragging, not removed: the grip in the bar holds the pointer. -->
      <template v-if="selectedBox && selectedBlock">
        <div v-show="dropPlace === null" v-place="selectedBox" class="edit-box" />
        <div
          v-show="dropPlace === null"
          v-place="{ left: Math.max(4, selectedBox.left), top: selectedBox.top }"
          class="edit-bar-place"
        >
          <div class="edit-bar" role="toolbar" aria-label="Blok">
            <button
              type="button"
              class="edit-grip"
              aria-label="Verslepen"
              title="Verslepen"
              @pointerdown="dragSelected"
            >
              <EditorIcon name="grip" />
            </button>
            <b>{{ kindOf(selectedBlock.type).label }}</b>
            <button
              type="button"
              aria-label="Omhoog"
              title="Omhoog"
              :disabled="selectedPlace === 0"
              @click="emit('move', selectedBlock.uid, selectedPlace - 1)"
            >
              <EditorIcon name="up" />
            </button>
            <button
              type="button"
              aria-label="Omlaag"
              title="Omlaag"
              :disabled="selectedPlace === blocks.length - 1"
              @click="emit('move', selectedBlock.uid, selectedPlace + 2)"
            >
              <EditorIcon name="down" />
            </button>
            <button
              type="button"
              aria-label="Instellingen"
              title="Instellingen"
              @click="emit('act', 'settings')"
            >
              <EditorIcon name="cog" />
            </button>
            <button
              v-if="!kindOf(selectedBlock.type).once"
              type="button"
              aria-label="Dupliceren"
              title="Dupliceren"
              :disabled="blocks.length >= MAX_BLOCKS"
              @click="emit('act', 'copy')"
            >
              <EditorIcon name="copy" />
            </button>
            <button
              type="button"
              aria-label="Verwijderen"
              title="Verwijderen"
              @click="emit('act', 'remove')"
            >
              <EditorIcon name="bin" />
            </button>
          </div>
        </div>
      </template>
      <template v-if="dropPlace === null">
        <button
          v-for="plus in plusses"
          :key="plus.place"
          v-place="plus.box"
          type="button"
          class="edit-plus"
          aria-label="Blok hier toevoegen"
          title="Blok hier toevoegen"
          @click="emit('insert', plus.place)"
        >
          <EditorIcon name="plus" />
        </button>
      </template>
      <div v-if="lineTop !== null" v-place="{ top: lineTop }" class="edit-line">
        <span>Hier neerzetten</span>
      </div>
    </Teleport>
    <div v-if="ghost" v-place="ghost" class="live-ghost">
      {{ ghost.label }}
    </div>
  </div>
</template>
