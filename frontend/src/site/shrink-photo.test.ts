import { afterEach, beforeEach, expect, test, vi } from 'vitest'
import { shrinkPhoto, smallPhoto } from './shrink-photo'

/** What the browser makes of a photo, which jsdom cannot. */
let width = 4000
let result: { size: number; type?: string } | null = { size: 10 }
let decoded: () => Promise<void> = () => Promise.resolve()

beforeEach(() => {
  width = 4000
  result = { size: 10 }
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
    done(result && new Blob(['x'.repeat(result.size)], { type: result.type ?? type }))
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

test('in the admin a PNG or WebP keeps its kind, for a transparent background', async () => {
  for (const type of ['image/png', 'image/webp', 'image/jpeg']) {
    const small = await smallPhoto(photo(type), true)
    expect([small.name, small.type]).toEqual(['tuin.foto.png', type])
  }
  // Safari makes a PNG when it is asked for a WebP.
  result = { size: 10, type: 'image/png' }
  const webp = photo('image/webp')
  expect(await smallPhoto(webp, true)).toBe(webp)
})

test('what is small enough, no photo, or does not get smaller stays as it is', async () => {
  const gif = photo('image/gif')
  expect(await smallPhoto(gif, true)).toBe(gif)
  width = 1500
  const small = photo('image/jpeg', 400_000)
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
