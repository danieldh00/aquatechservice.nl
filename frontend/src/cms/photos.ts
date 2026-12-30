import { nameOf } from './builder/shown'
import type { SitePhoto } from './model'

export const PHOTO_FILTERS = {
  alles: "Alle foto's",
  tekst: "Foto's in een tekst",
  'zonder-alt': 'Zonder alt-tekst',
  zwaar: "Zware foto's",
  ongebruikt: 'Op geen pagina',
} as const
export type PhotoFilter = keyof typeof PHOTO_FILTERS

const FITS: Record<PhotoFilter, (photo: SitePhoto) => boolean> = {
  alles: () => true,
  tekst: (photo) => photo.pages.some((page) => page.alt !== null),
  'zonder-alt': (photo) => photo.pages.some((page) => page.noAlt),
  zwaar: (photo) => photo.heavy && photo.pages.length > 0,
  ongebruikt: (photo) => photo.pages.length === 0,
}

/** The filter in an address; everything when there is none that exists. */
export function filterIn(url: string): PhotoFilter {
  const name = new URLSearchParams(url.split('?')[1] ?? '').get('toon') ?? ''
  return Object.hasOwn(PHOTO_FILTERS, name) ? (name as PhotoFilter) : 'alles'
}

/** The photos that fit, by the words in their name or in that of a page. */
export function findPhotos(photos: SitePhoto[], filter: PhotoFilter, search: string): SitePhoto[] {
  const words = search.toLowerCase().split(/\s+/)
  return photos.filter((photo) => {
    if (!FITS[filter](photo)) return false
    const text = [nameOf(photo.path), ...photo.pages.map((page) => page.label)]
      .join(' ')
      .toLowerCase()
    return words.every((word) => text.includes(word))
  })
}

/** Whether the button can do something: not twice for one photo, and a GIF can move. */
export const canBeLighter = (photo: SitePhoto): boolean =>
  photo.heavy && photo.originalSize === null && !/\.gif$/i.test(photo.path)

const kilobytes = (size: number): string => `${String(Math.max(1, Math.round(size / 1000)))} kB`

export function sizeOf(photo: SitePhoto): string {
  if (photo.size === null) return 'Bestand ontbreekt'
  const was = photo.originalSize === null ? '' : `, was ${kilobytes(photo.originalSize)}`
  return kilobytes(photo.size) + was
}
