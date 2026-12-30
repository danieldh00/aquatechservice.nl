import { afterEach, beforeEach, expect, test, vi } from 'vitest'
import { shrinkPhoto, smallPhoto } from './shrink-photo'

/** What the browser makes of a photo, which jsdom cannot. */
let width = 4000
let result: { size: number; type?: string } | null = { size: 10 }
/** Size of a WebP by its longest side, for a photo that is hard to make smaller. */
let webpSize: ((side: number) => number) | null = null
let decoded: () => Promise<void> = () => Promise.resolve()

beforeEach(() => {
  width = 4000
  result = { size: 10 }
  webpSize = null
  decoded = () => Promise.resolve()
  vi.stubGlobal('URL', { createObjectURL: () => 'blob:x', revokeObjectURL: vi.fn() })
  vi.stubGlobal(
    'Image',
    class {
      src = ''
      width = width
      height = width / 2
      decode = decoded
    },
  )
  vi.spyOn(HTMLCanvasElement.prototype, 'getContext').mockReturnValue({
    fillRect: vi.fn(),
    drawImage: vi.fn(),
  } as unknown as null)
  vi.spyOn(HTMLCanvasElement.prototype, 'toBlob').mockImplementation(function (
    this: HTMLCanvasElement,
    done,
    type,
  ) {
    sizes.push([this.width, this.height])
    const size = webpSize?.(this.width) ?? result?.size
    done(result && new Blob(['x'.repeat(size ?? 0)], { type: result.type ?? type }))
  })
})
afterEach(() => {
  sizes.length = 0
  vi.restoreAllMocks()
  vi.unstubAllGlobals()
})
const sizes: [number, number][] = []

const photo = (type: string, size = 600_000, name = 'tuin.foto.png'): File =>
  new File(['x'.repeat(size)], name, { type })

test('a photo of a phone becomes a small JPEG', async () => {
  const small = await smallPhoto(photo('image/png'), false)
  expect([small.name, small.type, small.size]).toEqual(['tuin.foto.jpg', 'image/jpeg', 10])
  expect(sizes).toEqual([[2000, 1000]])
})

test('for the site every photo becomes a WebP', async () => {
  for (const type of ['image/png', 'image/webp', 'image/jpeg']) {
    const small = await smallPhoto(photo(type), true)
    expect([small.name, small.type]).toEqual([
      type === 'image/webp' ? 'tuin.foto.png' : 'tuin.foto.webp',
      'image/webp',
    ])
  }
})

test('a browser that cannot make a WebP keeps the kind', async () => {
  // Safari makes a PNG when it is asked for a WebP.
  result = { size: 10, type: 'image/png' }
  expect((await smallPhoto(photo('image/png'), true)).type).toBe('image/png')
  const webp = photo('image/webp')
  expect(await smallPhoto(webp, true)).toBe(webp)
})

test('it gets smaller until it is light enough, and no further than needed', async () => {
  webpSize = (side) => side * 200
  expect((await smallPhoto(photo('image/webp'), true)).size).toBe(280_000)
  expect(sizes.map(([side]) => side)).toEqual([2000, 2000, 1600, 1400])
  // Never light enough: the lightest there is.
  webpSize = (side) => side * 400
  expect((await smallPhoto(photo('image/webp'), true)).size).toBe(400_000)
})

test('a WebP that moves stays as it is', async () => {
  const head = 'RIFF\0\0\0\0WEBPVP8X\0\0\0\0\x02'
  const moving = new File([head + 'x'.repeat(600_000)], 'a.webp', { type: 'image/webp' })
  expect(await smallPhoto(moving, true)).toBe(moving)
})

test('what is small enough, no photo, or does not get smaller stays as it is', async () => {
  const gif = photo('image/gif')
  expect(await smallPhoto(gif, true)).toBe(gif)
  width = 1500
  const small = photo('image/jpeg', 200_000)
  expect(await smallPhoto(small, true)).toBe(small)
  expect(sizes).toEqual([])

  const large = photo('image/jpeg')
  result = { size: 600_000 }
  expect(await smallPhoto(large, true)).toBe(large)
  result = null
  expect(await smallPhoto(large, true)).toBe(large)
  decoded = () => Promise.reject(new Error('damaged'))
  expect(await smallPhoto(large, true)).toBe(large)
})

test('a slow photo does not come back over another choice', async () => {
  vi.stubGlobal(
    'DataTransfer',
    class {
      files: File[] = []
      items = { add: (file: File) => this.files.push(file) }
    },
  )
  let finish: () => void = () => undefined
  decoded = () => new Promise((resolve) => (finish = resolve))
  const field = { files: [photo('image/png')] as File[] }
  const input = field as unknown as HTMLInputElement

  const logo = photo('image/png', 10, 'logo.png')
  for (const next of [[logo], []]) {
    field.files = [photo('image/png')]
    const first = shrinkPhoto(input)
    field.files = next
    finish()
    await first
    expect(field.files).toBe(next)
  }

  field.files = [photo('image/png')]
  const only = shrinkPhoto(input)
  finish()
  await only
  expect(field.files[0]?.name).toBe('tuin.foto.jpg')
})
