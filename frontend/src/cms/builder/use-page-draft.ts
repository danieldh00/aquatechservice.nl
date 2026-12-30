import { computed, onBeforeUnmount, ref, shallowRef, watch, type Ref } from 'vue'
import type { BuiltBlock } from '../../site/blocks'
import { ApiError, fetchState, runAction, saveDraft, type Action } from './api'
import {
  blocksForServer,
  blocksFrom,
  duplicate,
  newBlock,
  setAt,
  MAX_BLOCKS,
  type BlockType,
  type EditorBlock,
  type EditorLook,
} from './editor-blocks'
import type { LayoutState, SiteLists } from './model'
import { shown } from './shown'

/**
 * One page in the page builder: its blocks, undo and redo, and the draft that saves itself. Taken over from the page editor
 * of the Aquatech webshop.
 *
 * A text somebody is typing in on the page is `held`: that block is not drawn again until the text is left, otherwise the
 * cursor jumps.
 */

const SAVE_AFTER_MS = 2000
/** Typing in one field within this time is one step of undo. */
const SAME_STEP_MS = 1500
const MAX_STEPS = 100
/** Of all steps together, in characters: a page can hold photos inside its texts. */
const MAX_HISTORY = 20_000_000

export function usePageDraft(path: string, start: LayoutState, lists: SiteLists) {
  const state = shallowRef(start)
  const blocks = ref<EditorBlock[]>(blocksFrom(start.blocks))
  const selected = ref<number | null>(null)
  const current = computed(() => JSON.stringify(blocksForServer(blocks.value)))

  /* ---------- undo and redo ---------- */

  const past = shallowRef<string[]>([])
  const future = shallowRef<string[]>([])
  let lastStep = { key: '', at: 0 }

  function remember(steps: string[]): string[] {
    const kept = steps.slice(-MAX_STEPS)
    let size = kept.reduce((sum, step) => sum + step.length, 0)
    while (size > MAX_HISTORY && kept.length > 1) size -= kept.shift()?.length ?? 0
    return kept
  }

  /** Remembers the page before a change; a `key` joins the changes of one field. */
  function mark(key = ''): void {
    const now = Date.now()
    if (key === '' || key !== lastStep.key || now - lastStep.at > SAME_STEP_MS)
      past.value = remember([...past.value, JSON.stringify(blocks.value)])
    future.value = []
    lastStep = { key, at: now }
  }

  function step(from: Ref<string[]>, to: Ref<string[]>): void {
    const stored = from.value.at(-1)
    if (stored === undefined) return
    to.value = remember([...to.value, JSON.stringify(blocks.value)])
    from.value = from.value.slice(0, -1)
    blocks.value = JSON.parse(stored) as EditorBlock[]
    lastStep = { key: '', at: 0 }
    for (const { uid } of blocks.value) redraw(uid)
    if (!blocks.value.some((block) => block.uid === selected.value)) selected.value = null
  }

  /* ---------- the page as it is drawn ---------- */

  /** Counts up when a block must be drawn from scratch: the browser changed its elements while somebody typed. */
  const epochs = ref<Record<number, number>>({})
  const held = shallowRef<{ uid: number; as: BuiltBlock } | null>(null)
  let typed = false

  const epochOf = (uid: number): number => epochs.value[uid] ?? 0
  function redraw(uid: number): void {
    epochs.value = { ...epochs.value, [uid]: epochOf(uid) + 1 }
  }

  const page = computed(() =>
    blocks.value.map((block) =>
      held.value?.uid === block.uid ? held.value.as : shown(block, lists, true, epochOf(block.uid)),
    ),
  )
  /** The page for the example: as a visitor gets it. */
  const example = (): BuiltBlock[] => blocks.value.map((block) => shown(block, lists, false, 0))

  /** Somebody starts typing in a block on the page. */
  function hold(uid: number): void {
    if (held.value?.uid === uid) return
    release()
    const block = find(uid)
    // A copy: typing changes the block itself.
    if (block) held.value = { uid, as: shown(copyBlock(block), lists, true, epochOf(uid)) }
  }

  /** The text on the page is left. */
  function release(): void {
    const left = held.value?.uid
    held.value = null
    if (left !== undefined && typed) redraw(left)
    typed = false
  }

  const copyBlock = (block: EditorBlock): EditorBlock =>
    JSON.parse(JSON.stringify(block)) as EditorBlock

  /* ---------- saving ---------- */

  const saved = ref(current.value)
  const saving = ref(false)
  const saveError = ref<string | null>(null)
  /** Somebody else changed this page since it was opened here. */
  const conflict = ref(false)
  const unsaved = computed(() => current.value !== saved.value)
  let saveTimer: ReturnType<typeof setTimeout> | undefined
  let running: Promise<boolean> | null = null

  function failed(error: unknown): void {
    if (error instanceof ApiError && error.code === 'changed_elsewhere') conflict.value = true
    saveError.value = error instanceof ApiError ? error.message : 'Opslaan is mislukt.'
  }

  async function send(seen: number | null | undefined): Promise<boolean> {
    const sent = current.value
    saving.value = true
    try {
      state.value = await saveDraft(path, blocksForServer(blocks.value), seen)
      saved.value = sent
      saveError.value = null
      return true
    } catch (error) {
      failed(error)
      return false
    } finally {
      saving.value = false
    }
  }

  /**
   * Saves the draft now when something changed; true when the server holds what is on the screen. `over`: also over the
   * version of somebody else. `always`: also when nothing changed.
   */
  async function save({ over = false, always = false } = {}): Promise<boolean> {
    clearTimeout(saveTimer)
    // Another save may start while this one waits: two at once would conflict with each other.
    while (running !== null) await running
    let must = over || always
    let blind = over
    while (must || unsaved.value) {
      running = send(blind ? undefined : state.value.version)
      const done = await running
      running = null
      if (!done) return false
      must = blind = false
    }
    return true
  }

  /** Saves over the version of somebody else. */
  function overwrite(): Promise<boolean> {
    conflict.value = false
    return save({ over: true })
  }

  watch(current, () => {
    clearTimeout(saveTimer)
    if (!unsaved.value) return
    saveTimer = setTimeout(() => {
      if (!conflict.value) void save()
    }, SAVE_AFTER_MS)
  })
  onBeforeUnmount(() => {
    clearTimeout(saveTimer)
  })

  /** Shows what the server holds. Undo brings the old blocks back. */
  function show(next: LayoutState): void {
    mark()
    state.value = next
    blocks.value = blocksFrom(next.blocks)
    selected.value = null
    conflict.value = false
    saveError.value = null
    saved.value = current.value
  }

  /** Loads what somebody else saved, in place of the changes made here. */
  async function takeTheirs(): Promise<void> {
    clearTimeout(saveTimer)
    show(await fetchState(path))
  }

  /** The Back button of the browser shows a screen as it once was: looks what is saved by now. */
  async function refresh(): Promise<void> {
    const now = await fetchState(path)
    if (now.version !== state.value.version && !unsaved.value && !saving.value) show(now)
  }

  /** Publishes, throws the draft away, goes back, or turns the page builder off for this page. */
  async function act(action: Action): Promise<void> {
    clearTimeout(saveTimer)
    if (action === 'publish') {
      // A page that nobody changed yet has nothing on the server.
      if (!(await save({ always: state.value.version === null })))
        throw new ApiError(saveError.value ?? 'Opslaan is mislukt.')
    } else {
      while (running !== null) await running
    }
    try {
      const next = await runAction(path, action, state.value.version)
      if (next.blocks === undefined) state.value = next
      else show(next)
    } catch (error) {
      if (error instanceof ApiError && error.code === 'changed_elsewhere') conflict.value = true
      throw error
    }
  }

  /* ---------- changes ---------- */

  const find = (uid: number | null): EditorBlock | undefined =>
    blocks.value.find((block) => block.uid === uid)
  const placeOf = (uid: number | null): number =>
    blocks.value.findIndex((block) => block.uid === uid)

  /** Changes a field of a block in the settings panel. */
  function setField(uid: number, field: string, value: unknown): void {
    const block = find(uid)
    if (!block) return
    mark(`${String(uid)}:${field}`)
    setAt(block.data, field, value)
  }

  /** A text typed on the page itself. */
  function typeField(uid: number, field: string, value: string): void {
    if (held.value?.uid !== uid) hold(uid)
    typed = true
    setField(uid, field, value)
  }

  function setLook(uid: number, look: Partial<EditorLook>): void {
    const block = find(uid)
    if (!block) return
    mark()
    block.look = { ...block.look, ...look }
  }

  /** Adds a block at a place (0 = on top), or below the selected one, and selects it. */
  function add(type: BlockType, place?: number): EditorBlock | null {
    if (blocks.value.length >= MAX_BLOCKS) return null
    mark()
    const block = newBlock(type)
    const below = placeOf(selected.value)
    blocks.value.splice(place ?? (below < 0 ? blocks.value.length : below + 1), 0, block)
    selected.value = block.uid
    return block
  }

  /** Moves a block to a place, counted between the blocks as they stand now. */
  function moveTo(uid: number, place: number): void {
    const from = placeOf(uid)
    if (from < 0 || place === from || place === from + 1) return
    if (place < 0 || place > blocks.value.length) return
    mark()
    const [block] = blocks.value.splice(from, 1)
    if (block) blocks.value.splice(place > from ? place - 1 : place, 0, block)
  }

  function copy(uid: number): void {
    const block = find(uid)
    if (!block || blocks.value.length >= MAX_BLOCKS) return
    mark()
    const twin = duplicate(block)
    blocks.value.splice(placeOf(uid) + 1, 0, twin)
    selected.value = twin.uid
  }

  function remove(uid: number): void {
    const place = placeOf(uid)
    if (place < 0) return
    mark()
    blocks.value.splice(place, 1)
    selected.value = null
  }

  return {
    state,
    blocks,
    selected,
    page,
    example,
    past,
    future,
    unsaved,
    saving,
    saveError,
    conflict,
    undo: () => {
      step(past, future)
    },
    redo: () => {
      step(future, past)
    },
    save,
    overwrite,
    takeTheirs,
    refresh,
    act,
    setField,
    typeField,
    setLook,
    add,
    moveTo,
    copy,
    remove,
    hold,
    release,
    find,
  }
}

export type PageDraft = ReturnType<typeof usePageDraft>
