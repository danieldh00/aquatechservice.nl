import { expect, test } from 'vitest'
import type { PhotoPage, SitePhoto } from './model'
import { canBeLighter, filterIn, findPhotos, sizeOf } from './photos'

const page = (label: string, alt: string | null, noAlt = false): PhotoPage => ({
  key: 'pages:1',
  label,
  editPath: '/page/edit/1',
  places: ['Tekst 2'],
  alt,
  noAlt,
  destroyPath: null,
})
const photo = (name: string, ...pages: PhotoPage[]): SitePhoto => ({
  path: `images/1767100000_${name}`,
  url: `/storage/images/1767100000_${name}`,
  size: 48_163,
  pages,
  heavy: false,
  originalSize: null,
})
const photos = [
  photo('pomp.webp', page('Bronpomp vervangen', '', true), page('Contact', 'Een pomp')),
  photo('tuin.jpg', page('Over ons', null)),
  photo('los.png'),
]
const names = (...found: Parameters<typeof findPhotos>): string[] =>
  findPhotos(...found).map(({ path }) => path.replace(/^.*_/, ''))

test('a filter or a word finds the photos', () => {
  expect(names(photos, 'alles', '')).toEqual(['pomp.webp', 'tuin.jpg', 'los.png'])
  expect(names(photos, 'tekst', '')).toEqual(['pomp.webp'])
  expect(names(photos, 'zonder-alt', '')).toEqual(['pomp.webp'])
  expect(names(photos, 'ongebruikt', '')).toEqual(['los.png'])
  expect(names(photos, 'alles', 'ONS tuin')).toEqual(['tuin.jpg'])
  // The time in front of a name is no word.
  expect(names(photos, 'alles', '1767')).toEqual([])
})

test('the filter comes from the address', () => {
  expect(filterIn('/project/cms/images?toon=zonder-alt')).toBe('zonder-alt')
  expect(filterIn('/project/cms/images?toon=toString')).toBe('alles')
  expect(filterIn('/project/cms/images')).toBe('alles')
})

test('the size', () => {
  expect(sizeOf(photo('a.png'))).toBe('48 kB')
  expect(sizeOf({ ...photo('a.png'), size: null })).toBe('Bestand ontbreekt')
})

test('what can be made lighter', () => {
  const heavy = { ...photo('tuin.jpg', page('Over ons', null)), size: 412_000, heavy: true }
  expect(names([...photos, heavy, { ...heavy, pages: [] }], 'zwaar', '')).toEqual(['tuin.jpg'])
  expect(canBeLighter(heavy)).toBe(true)
  expect(canBeLighter({ ...heavy, heavy: false })).toBe(false)
  expect(canBeLighter({ ...heavy, path: 'images/1_a.GIF' })).toBe(false)
  const done = { ...heavy, originalSize: 952_443 }
  expect(canBeLighter(done)).toBe(false)
  expect(sizeOf(done)).toBe('412 kB, was 952 kB')
})
