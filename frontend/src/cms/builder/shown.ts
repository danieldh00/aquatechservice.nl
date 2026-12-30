import type { BuiltBlock } from '../../site/blocks'
import type { RichText } from '../../site/model'
import { asItems, asText, lookOf, type EditorBlock } from './editor-blocks'
import type { Loose, SiteLists } from './model'

/**
 * A block as the components of the site draw it: what backend/app/Domains/Builder/BuiltPage.php does for visitors. Here
 * the texts also have the form in which they are stored, to type in, and what is empty stays.
 */

const LISTS: Partial<Record<string, keyof SiteLists>> = {
  services: 'services',
  projects: 'projects',
  'project-slider': 'projects',
  reviews: 'reviews',
  steps: 'steps',
  locations: 'locations',
}

const IN_PARAGRAPH = ['hero', 'intro', 'photo-text', 'photo-blocks', 'contact']
/** The other fields of a contact block with a text. */
const DETAILS = ['address', 'contact', 'hours']

export const imageUrl = (path: string): string => (path === '' ? '' : `/storage/${path}`)

/** The name of an image without the folder and the times that the old site put in front. */
export const nameOf = (path: string): string => path.replace(/^images\/(?:\d{9,}_)*/, '')

/** The text as a browser puts it on the page; only the example needs that. */
function rich(raw: string, inParagraph: boolean, editing: boolean): RichText {
  if (editing) return { html: '', nodes: 1, raw, inParagraph }
  const page = new DOMParser().parseFromString(
    `<!DOCTYPE html><body>${inParagraph ? `<p>${raw}</p>` : raw.trim()}</body>`,
    'text/html',
  )
  return { html: page.body.innerHTML, nodes: page.body.childNodes.length }
}

function fields(type: string, data: Loose, editing: boolean): Loose {
  return Object.fromEntries(
    Object.entries(data).map(([key, value]): [string, unknown] => {
      if (key === 'items') return [key, asItems(value).map((item) => fields(type, item, editing))]
      if (key === 'image') return [key, imageUrl(asText(value))]
      if (key === 'html') return [key, rich(asText(value), IN_PARAGRAPH.includes(type), editing)]
      if (type === 'contact' && DETAILS.includes(key))
        return [key, rich(asText(value), false, editing)]
      return [key, value]
    }),
  )
}

export function shown(
  block: EditorBlock,
  lists: SiteLists,
  editing: boolean,
  epoch: number,
): BuiltBlock {
  const list = LISTS[block.type]
  return {
    type: block.type,
    ...fields(block.type, block.data, editing),
    ...(list === undefined ? {} : { list: lists[list] }),
    look: lookOf(block.look),
    editKey: [block.uid, epoch].join('.'),
  } as unknown as BuiltBlock
}
