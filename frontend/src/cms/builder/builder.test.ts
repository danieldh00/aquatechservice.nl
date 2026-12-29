import { effectScope, type EffectScope } from 'vue'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import {
  BLOCK_KINDS,
  BLOCK_TYPES,
  blocksForServer,
  blocksFrom,
  duplicate,
  MAX_BLOCKS,
  newBlock,
  setAt,
  valueAt,
} from './editor-blocks'
import type { LayoutState, Loose, SiteLists } from './model'
import { frameDocument, placeAt } from './page-frame'
import { usePageDraft, type PageDraft } from './use-page-draft'

const LISTS: SiteLists = { services: [], projects: [], reviews: [], steps: [], locations: [] }
const STORED = [
  { type: 'cta', title: 'Een', text: '', link: '', button: '' },
  { type: 'heading', title: 'Twee', html: '' },
  { type: 'heading', title: 'Drie', html: '' },
]
const layout = (over: Partial<LayoutState> = {}): LayoutState => ({
  version: 1,
  live: false,
  hasDraft: false,
  isPublished: false,
  canRevert: false,
  publishedAt: null,
  blocks: STORED,
  ...over,
})

let scope: EffectScope
const start = (): PageDraft => {
  scope = effectScope()
  vi.spyOn(console, 'warn').mockImplementation(() => undefined)
  const draft = scope.run(() => usePageDraft('/page/bouwer/1', layout(), LISTS))
  if (!draft) throw new Error('no draft')
  return draft
}
const titles = (draft: PageDraft) => draft.blocks.value.map((block) => block.data.title)
const uidOf = (draft: PageDraft, place = 0): number => {
  const block = draft.blocks.value[place]
  if (!block) throw new Error('no block')
  return block.uid
}

/** Answers per part of the address, and remembers what was asked. */
let asked: [string, Loose][]
function serve(answers: Record<string, [number, object]>): void {
  asked = []
  vi.stubGlobal('fetch', (path: string, init: RequestInit) => {
    asked.push([
      path,
      typeof init.body === 'string' ? (JSON.parse(init.body) as Loose) : {},
    ])
    const [status, body] = Object.entries(answers).find(([end]) => path.endsWith(end))?.[1] ?? [
      404,
      {},
    ]
    return Promise.resolve(Response.json(body, { status }))
  })
}
const saves = () => asked.filter(([path]) => path.endsWith('/concept')).map(([, body]) => body)
const ELSEWHERE: [number, object] = [409, { code: 'changed_elsewhere', message: 'Aangepast.' }]
const SAVED: [number, object] = [200, { ...layout({ version: 2, hasDraft: true }), blocks: undefined }]

beforeEach(() => {
  vi.useFakeTimers()
  vi.stubGlobal('document', { cookie: '' })
  serve({ '/concept': SAVED })
})
afterEach(() => {
  scope.stop()
  vi.useRealTimers()
  vi.unstubAllGlobals()
  vi.restoreAllMocks()
})

describe('the draft of a page', () => {
  it('moves, copies and removes blocks, and undoes and redoes each step', () => {
    const draft = start()
    const [one, two] = [uidOf(draft), uidOf(draft, 1)]
    draft.moveTo(one, 2)
    expect(titles(draft)).toEqual(['Twee', 'Een', 'Drie'])
    draft.copy(two)
    draft.remove(one)
    expect(titles(draft)).toEqual(['Twee', 'Twee', 'Drie'])
    draft.undo()
    draft.undo()
    draft.undo()
    expect(titles(draft)).toEqual(['Een', 'Twee', 'Drie'])
    draft.redo()
    expect(titles(draft)).toEqual(['Twee', 'Een', 'Drie'])
  })

  it('makes one step of undo from typing in one field', () => {
    const draft = start()
    const uid = uidOf(draft)
    for (const text of ['E', 'Ee', 'Een!']) draft.typeField(uid, 'title', text)
    draft.setField(uid, 'text', 'Ander veld')
    expect(draft.past.value).toHaveLength(2)
    draft.undo()
    expect(titles(draft)[0]).toBe('Een!')
    draft.undo()
    expect(titles(draft)[0]).toBe('Een')
  })

  it('saves by itself after the last change, with the version it knows', async () => {
    const draft = start()
    draft.setField(uidOf(draft), 'title', 'Nieuw')
    await vi.advanceTimersByTimeAsync(1500)
    draft.setField(uidOf(draft), 'title', 'Nieuwer')
    await vi.advanceTimersByTimeAsync(1500)
    expect(saves()).toHaveLength(0)
    await vi.advanceTimersByTimeAsync(600)
    expect(saves()).toMatchObject([{ seen: 1, blocks: [{ title: 'Nieuwer' }, {}, {}] }])
    expect(draft.unsaved.value).toBe(false)
    draft.setField(uidOf(draft), 'title', 'Nog een')
    await draft.save()
    expect(saves()[1]).toMatchObject({ seen: 2 })
  })

  it('stops saving after a change by somebody else until that is answered', async () => {
    serve({ '/concept': ELSEWHERE })
    const draft = start()
    draft.setField(uidOf(draft), 'title', 'Van mij')
    await vi.advanceTimersByTimeAsync(2500)
    expect(draft.conflict.value).toBe(true)
    draft.setField(uidOf(draft), 'title', 'Van mij, langer')
    await vi.advanceTimersByTimeAsync(5000)
    expect(saves()).toHaveLength(1)
    await draft.overwrite()
    expect(saves()[1]).not.toHaveProperty('seen')
  })

  it('shows what is saved by now when the browser went back to an old screen', async () => {
    const newer = layout({ version: 5, hasDraft: true, blocks: STORED.slice(1) })
    serve({ '/stand': [200, newer], '/concept': SAVED })
    const draft = start()
    await draft.refresh()
    expect(titles(draft)).toEqual(['Twee', 'Drie'])
    expect(draft.unsaved.value).toBe(false)
    // Never over what was typed in the meantime.
    draft.setField(uidOf(draft), 'title', 'Getypt')
    serve({ '/stand': [200, layout({ version: 6 })] })
    await draft.refresh()
    expect(titles(draft)).toEqual(['Getypt', 'Drie'])
  })

  it('does not draw a block again while somebody types in it', () => {
    const draft = start()
    const shown = () => draft.page.value[1] as unknown as { title: string; editKey: string }
    const before = shown().editKey
    draft.hold(uidOf(draft, 1))
    draft.typeField(uidOf(draft, 1), 'title', 'Twee drie')
    expect(shown()).toMatchObject({ title: 'Twee', editKey: before })
    draft.release()
    expect(shown().title).toBe('Twee drie')
    expect(shown().editKey).not.toBe(before)
  })

  it('makes no copy on a page that is full', () => {
    const draft = start()
    while (draft.blocks.value.length < MAX_BLOCKS) draft.add('heading')
    draft.copy(uidOf(draft))
    expect(draft.blocks.value).toHaveLength(MAX_BLOCKS)
  })
})

describe('blocks', () => {
  it('keeps every field of a stored block and stores the look only where it differs', () => {
    const stored = [
      { ...STORED[0], type: 'text', html: '<p>a</p>', look: { bg: 'groen', phone: false } },
      { type: 'later', title: 'x' },
    ]
    const blocks = blocksFrom(stored)
    expect(blocks).toHaveLength(1)
    expect(blocksForServer(blocks)).toEqual([stored[0]])
  })

  it('gives every new block the fields of its panel', () => {
    for (const type of BLOCK_TYPES)
      for (const field of BLOCK_KINDS[type].fields)
        if (field.kind !== 'hint')
          expect(newBlock(type).data, `${type}.${field.key}`).toHaveProperty(field.key)
  })

  it('copies a block without a link to the original', () => {
    const block = newBlock('columns')
    const twin = duplicate(block)
    setAt(twin.data, 'items.0.title', 'Twee')
    expect(valueAt(block.data, 'items.0.title')).toBe('Kolom 1')
    expect(twin.uid).not.toBe(block.uid)
  })
})

describe('the page in the frame', () => {
  it('drops above the first block whose middle is lower than the pointer', () => {
    const boxes = [
      { left: 0, top: 0, width: 10, height: 100 },
      { left: 0, top: 100, width: 10, height: 300 },
    ]
    expect([20, 60, 260, 900].map((y) => placeAt(boxes, y))).toEqual([0, 1, 2, 2])
    expect(placeAt([], 40)).toBe(0)
  })

  it('puts an address of a stylesheet in the document as an address only', () => {
    expect(frameDocument(['/a.css?x=1&y="><script>'], '')).toContain(
      'href="/a.css?x=1&amp;y=&quot;><script>"',
    )
  })
})
