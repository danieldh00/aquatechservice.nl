<script setup lang="ts">
import { inject, ref } from 'vue'
import { EDITOR_KEY } from './editor-key'
import ImageDialog from './ImageDialog.vue'
import LinkDialog from './LinkDialog.vue'
import { imageUrl } from './shown'

/**
 * The layout buttons for the text somebody is typing in on the page. They stand outside the frame of the page and never take
 * the cursor out of the text. Asking an address or an image does; `asking` tells the editor to keep the text as it is until
 * the cursor is back.
 */
const props = defineProps<{ area: HTMLElement }>()
const emit = defineEmits<{ asking: [open: boolean] }>()

const editor = inject(EDITOR_KEY)
if (editor === undefined) throw new Error('RichBar stands outside the page builder')
const { images, uploadPath } = editor

const LAYOUT: [command: string, label: string][] = [
  ['bold', 'Vet'],
  ['italic', 'Cursief'],
]
const BLOCKS: [command: string, label: string][] = [
  ['h2', 'Kop'],
  ['h3', 'Subkop'],
  ['p', 'Tekst'],
  ['insertUnorderedList', 'Lijst'],
  ['insertOrderedList', 'Genummerd'],
  ['justifyLeft', 'Links'],
  ['justifyCenter', 'Midden'],
  ['image', 'Afbeelding'],
]
const REST: [command: string, label: string][] = [
  ['link', 'Link'],
  ['unlink', 'Link weg'],
  ['removeFormat', 'Opmaak wissen'],
]
const TAGS = ['h2', 'h3', 'p']

/** The text inside a heading has no blocks of its own. */
const buttons = (): [string, string][] =>
  props.area.getAttribute('data-rich') === 'title'
    ? [...LAYOUT, ...REST]
    : [...LAYOUT, ...BLOCKS, ...REST]

const dialog = ref<'link' | 'image' | null>(null)
const link = ref('')
let range: Range | null = null

const selection = (): Selection | null => props.area.ownerDocument.getSelection()

/** Remembers the selected text before another part of the screen gets the focus. */
function ask(what: 'link' | 'image'): void {
  const chosen = selection()
  range = chosen !== null && chosen.rangeCount > 0 ? chosen.getRangeAt(0).cloneRange() : null
  const node = chosen?.anchorNode ?? null
  const element = node?.nodeType === Node.ELEMENT_NODE ? (node as Element) : node?.parentElement
  link.value = element?.closest('a')?.getAttribute('href') ?? ''
  emit('asking', true)
  dialog.value = what
}

/** Back in the text, with the same selection. */
function back(): void {
  dialog.value = null
  props.area.focus()
  if (range !== null) {
    selection()?.removeAllRanges()
    selection()?.addRange(range)
  }
  emit('asking', false)
}

/** The only way that keeps the browser's own typing history. */
function run(command: string, value?: string): void {
  // eslint-disable-next-line @typescript-eslint/no-deprecated
  props.area.ownerDocument.execCommand(command, false, value)
}

function format(command: string): void {
  if (command === 'link' || command === 'image') ask(command)
  else if (TAGS.includes(command)) run('formatBlock', command)
  else run(command)
}

function addLink(address: string): void {
  back()
  const chosen = selection()
  if (chosen?.isCollapsed === true && link.value === '') {
    // Nothing selected: the address itself becomes the text.
    const element = props.area.ownerDocument.createElement('a')
    element.href = address
    element.textContent = address.replace(/^(?:https?:\/\/|mailto:|tel:)/i, '')
    run('insertHTML', element.outerHTML)
    return
  }
  if (chosen?.isCollapsed === true) {
    const element = (chosen.anchorNode?.parentElement ?? props.area).closest('a')
    if (element !== null) chosen.selectAllChildren(element)
  }
  run('createLink', address)
}

let image = ''
/** The dialog closes right after a choice. */
function closeImages(): void {
  back()
  if (image !== '') run('insertImage', encodeURI(imageUrl(image)))
  image = ''
}
</script>

<template>
  <div class="live-rich">
    <div role="toolbar" aria-label="Opmaak van de tekst" class="live-rich-buttons">
      <button
        v-for="[command, label] in buttons()"
        :key="command"
        type="button"
        @mousedown.prevent
        @click="format(command)"
      >
        {{ label }}
      </button>
    </div>
    <LinkDialog v-if="dialog === 'link'" :start="link" @choose="addLink" @close="back" />
    <ImageDialog
      v-if="dialog === 'image'"
      v-model:images="images"
      :upload-path="uploadPath"
      title="Afbeelding in de tekst"
      @choose="image = $event"
      @close="closeImages"
    />
  </div>
</template>
