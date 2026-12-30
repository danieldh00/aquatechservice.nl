import type { BlockLook } from '../../site/blocks'
import type { IconName } from './icons'
import type { Loose } from './model'

/**
 * The blocks of the page builder: per kind its name, its place in the list, the fields of the settings panel and what a
 * new one starts with. The server cleans every block again with the same limits (backend/app/Domains/Builder/Blocks.php);
 * PageBuilderTest checks that both know the same blocks.
 */

/** The look of a block with every choice filled in; an empty text is the normal look. */
export interface EditorLook {
  bg: '' | NonNullable<BlockLook['bg']>
  space: '' | NonNullable<BlockLook['space']>
  pc: boolean
  phone: boolean
}

export interface EditorBlock {
  uid: number
  type: BlockType
  data: Loose
  look: EditorLook
}

/** One field of the settings panel; `key` is the field in the block. */
export type BlockField =
  | { kind: 'text' | 'area'; key: string; label: string; max: number; hint?: string }
  | { kind: 'link'; key: string; label: string; hint?: string }
  | { kind: 'image'; key: string; label: string; hint?: string }
  | { kind: 'choice'; key: string; label: string; options: [value: string, label: string][] }
  | { kind: 'hint'; key: string; label: string }
  | {
      kind: 'items'
      key: string
      label: string
      one: string
      max: number
      fields: BlockField[]
      start: Loose
    }

export const BLOCK_GROUPS = ['Basis', 'Kop van de pagina', 'Van de site', 'Formulieren'] as const
export type BlockGroup = (typeof BLOCK_GROUPS)[number]

interface BlockKind {
  label: string
  group: BlockGroup
  icon: IconName
  /** May get a background. */
  band?: boolean
  /** A page has it at most once. */
  once?: boolean
  fields: BlockField[]
  start: Loose
}

const text = (key: string, label: string, max = 200, hint?: string): BlockField => ({
  kind: 'text',
  key,
  label,
  max,
  hint,
})
const hint = (label: string): BlockField => ({ kind: 'hint', key: '', label })
const image = (label = 'Afbeelding', note?: string): BlockField => ({
  kind: 'image',
  key: 'image',
  label,
  hint: note,
})
const TITLE = text('title', 'Kop')
const ALT = text('alt', 'Beschrijving (voor slechtzienden en zoekmachines)')
const BUTTON: BlockField[] = [
  text('button', 'Tekst op de knop', 60),
  {
    kind: 'link',
    key: 'link',
    label: 'Knop gaat naar',
    hint: 'Zonder tekst of zonder adres is er geen knop.',
  },
]
const ON_PAGE = hint(
  'Klik in de tekst op de pagina en typ. De knoppen voor koppen, lijsten en links verschijnen dan boven de pagina.',
)
const P = '<p>Typ hier je tekst.</p>'
const PHOTO = 'images/1699613971_banner.jpg'

export const BLOCK_KINDS = {
  text: {
    label: 'Tekst',
    group: 'Basis',
    icon: 'text',
    band: true,
    fields: [ON_PAGE],
    start: { html: `<h2>Nieuwe kop</h2>${P}` },
  },
  heading: {
    label: 'Kop',
    group: 'Basis',
    icon: 'list',
    band: true,
    fields: [ON_PAGE],
    start: { title: 'Nieuwe kop', html: '' },
  },
  image: {
    label: 'Afbeelding',
    group: 'Basis',
    icon: 'image',
    band: true,
    fields: [
      image(),
      ALT,
      text('caption', 'Bijschrift (onder de afbeelding)', 300),
      { kind: 'link', key: 'link', label: 'Afbeelding gaat naar' },
    ],
    start: { image: '', alt: '', caption: '', link: '' },
  },
  split: {
    label: 'Tekst naast foto',
    group: 'Basis',
    icon: 'split',
    band: true,
    fields: [
      TITLE,
      ON_PAGE,
      ...BUTTON,
      image(),
      ALT,
      {
        kind: 'choice',
        key: 'side',
        label: 'Foto staat',
        options: [
          ['links', 'Links'],
          ['rechts', 'Rechts'],
        ],
      },
    ],
    start: {
      title: 'Kop naast een foto',
      html: P,
      button: '',
      link: '',
      image: '',
      alt: '',
      side: 'rechts',
    },
  },
  columns: {
    label: 'Kolommen',
    group: 'Basis',
    icon: 'columns',
    band: true,
    fields: [
      {
        kind: 'items',
        key: 'items',
        label: 'Kolommen',
        one: 'Kolom',
        max: 4,
        fields: [TITLE, { kind: 'area', key: 'text', label: 'Tekst', max: 1000 }],
        start: { title: 'Nieuwe kolom', text: 'Korte tekst.' },
      },
    ],
    start: {
      items: [1, 2, 3].map((number) => ({
        title: `Kolom ${String(number)}`,
        text: 'Korte tekst.',
      })),
    },
  },
  gallery: {
    label: "Foto's",
    group: 'Basis',
    icon: 'banners',
    band: true,
    fields: [
      {
        kind: 'items',
        key: 'items',
        label: "Foto's",
        one: 'Foto',
        max: 40,
        fields: [image(), ALT],
        start: { image: '', alt: '' },
      },
    ],
    start: {
      items: [
        { image: '', alt: '' },
        { image: '', alt: '' },
        { image: '', alt: '' },
      ],
    },
  },
  faq: {
    label: 'Veelgestelde vragen',
    group: 'Basis',
    icon: 'faq',
    band: true,
    fields: [
      TITLE,
      {
        kind: 'items',
        key: 'items',
        label: 'Vragen',
        one: 'Vraag',
        max: 40,
        fields: [
          text('question', 'Vraag', 300),
          { kind: 'area', key: 'answer', label: 'Antwoord', max: 3000 },
        ],
        start: { question: 'Nieuwe vraag', answer: 'Typ hier het antwoord.' },
      },
    ],
    start: {
      title: 'Veelgestelde vragen',
      items: [{ question: 'Nieuwe vraag', answer: 'Typ hier het antwoord.' }],
    },
  },
  cta: {
    label: 'Balk met knop',
    group: 'Basis',
    icon: 'button',
    fields: [TITLE, { kind: 'area', key: 'text', label: 'Tekst', max: 600 }, ...BUTTON],
    start: {
      title: 'Hulp nodig bij je project?',
      text: 'We denken graag met je mee.',
      button: 'Contact opnemen',
      link: '/contact',
    },
  },
  space: {
    label: 'Witruimte',
    group: 'Basis',
    icon: 'space',
    fields: [
      {
        kind: 'choice',
        key: 'size',
        label: 'Hoogte',
        options: [
          ['klein', 'Klein'],
          ['normaal', 'Normaal'],
          ['ruim', 'Ruim'],
        ],
      },
    ],
    start: { size: 'normaal' },
  },
  hero: {
    label: 'Grote kop met foto',
    group: 'Kop van de pagina',
    icon: 'hero',
    fields: [
      TITLE,
      ON_PAGE,
      ...BUTTON,
      image('Foto achter de tekst'),
      {
        kind: 'items',
        key: 'items',
        label: "Wisselende foto's",
        one: 'Foto',
        max: 6,
        fields: [image()],
        start: { image: '' },
      },
      hint("De foto's rechts wisselen vanzelf op de site; hier zie je de eerste."),
    ],
    start: {
      title: 'Nieuwe kop',
      html: P,
      button: 'Contact opnemen',
      link: '/contact',
      image: PHOTO,
      items: [{ image: PHOTO }],
    },
  },
  banner: {
    label: 'Paginakop',
    group: 'Kop van de pagina',
    icon: 'page',
    fields: [TITLE, image('Foto achter de kop')],
    start: { title: 'Nieuwe kop', image: PHOTO },
  },
  intro: {
    label: 'Inleiding',
    group: 'Van de site',
    icon: 'layers',
    band: true,
    fields: [ON_PAGE, ...BUTTON, image('Afbeelding onder de tekst'), ALT],
    start: { title: 'Nieuwe kop', html: P, button: '', link: '', image: '', alt: '' },
  },
  'photo-text': {
    label: 'Foto met tekstvak',
    group: 'Van de site',
    icon: 'business',
    fields: [text('subtitle', 'Kleine kop'), TITLE, ON_PAGE, ...BUTTON, image(), ALT],
    start: {
      subtitle: 'Kleine kop',
      title: 'Nieuwe kop',
      html: P,
      button: '',
      link: '',
      image: PHOTO,
      alt: '',
    },
  },
  between: {
    label: 'Tekst op foto',
    group: 'Van de site',
    icon: 'quote',
    fields: [TITLE, ON_PAGE, ...BUTTON, image('Foto achter de tekst')],
    start: {
      title: 'Nieuwe kop',
      html: P,
      button: 'Meer informatie?',
      link: '/contact',
      image: PHOTO,
    },
  },
  'photo-blocks': {
    label: "Foto's met tekst",
    group: 'Van de site',
    icon: 'grid',
    fields: [
      {
        kind: 'items',
        key: 'items',
        label: 'Blokken',
        one: 'Blok',
        max: 24,
        fields: [image(), ALT, ON_PAGE],
        start: { image: PHOTO, alt: '', html: P },
      },
    ],
    start: { items: [1, 2, 3].map(() => ({ image: PHOTO, alt: '', html: P })) },
  },
  services: {
    label: 'Diensten',
    group: 'Van de site',
    icon: 'grid',
    once: true,
    fields: [hint('Alle diensten. Je past ze aan bij Diensten in het menu.')],
    start: {},
  },
  projects: {
    label: 'Projecten',
    group: 'Van de site',
    icon: 'grid',
    once: true,
    fields: [hint('Alle projecten. Je past ze aan bij Projecten in het menu.')],
    start: {},
  },
  'project-slider': {
    label: 'Projecten (wisselend)',
    group: 'Van de site',
    icon: 'banners',
    once: true,
    fields: [TITLE, hint('Op de site schuiven de projecten vanzelf door.')],
    start: { title: 'Bekijk onze projecten!' },
  },
  reviews: {
    label: 'Reviews',
    group: 'Van de site',
    icon: 'star',
    once: true,
    fields: [
      TITLE,
      hint('Op de site schuiven de reviews vanzelf door. Je past ze aan bij Reviews.'),
    ],
    start: { title: 'Tevreden klanten' },
  },
  usps: {
    label: 'Pluspunten',
    group: 'Van de site',
    icon: 'check',
    once: true,
    fields: [hint('De vaste balk met pluspunten.')],
    start: {},
  },
  steps: {
    label: 'Stappenplan',
    group: 'Van de site',
    icon: 'list',
    once: true,
    fields: [hint('De stappen. Je past ze aan bij Stappenplan in het menu.')],
    start: {},
  },
  locations: {
    label: 'Locaties',
    group: 'Van de site',
    icon: 'tag',
    once: true,
    fields: [hint("Links naar alle locatiepagina's.")],
    start: {},
  },
  'contact-form': {
    label: 'Contactformulier',
    group: 'Formulieren',
    icon: 'pencil',
    once: true,
    fields: [
      text('subtitle', 'Kleine kop', 60),
      TITLE,
      image('Foto naast het formulier', 'Leeg = de vaste foto.'),
    ],
    start: {
      subtitle: 'Contact',
      title: 'Laat je gegevens achter voor een vrijblijvend advies gesprek',
      image: '',
    },
  },
  contact: {
    label: 'Contactgegevens',
    group: 'Formulieren',
    icon: 'business',
    once: true,
    fields: [ON_PAGE, hint('Google leest de openingstijden uit dit blok.')],
    start: {
      title: 'Contact',
      html: P,
      address: P,
      contact: P,
      hours: P,
      formTitle: 'Vul het contactformulier in',
    },
  },
} satisfies Record<string, BlockKind>

export type BlockType = keyof typeof BLOCK_KINDS

export const kindOf = (type: BlockType): BlockKind => BLOCK_KINDS[type]
export const BLOCK_TYPES = Object.keys(BLOCK_KINDS) as BlockType[]

/** At most this many blocks on a page, as on the server. */
export const MAX_BLOCKS = 40

/** Two blocks with a contact form on one page would fill in each other's address. */
const FORMS: BlockType[] = ['contact', 'contact-form']

/** Why this block cannot be added; null when it can. */
export function refusal(type: BlockType, used: readonly BlockType[]): string | null {
  if (kindOf(type).once === true && used.includes(type)) return 'Staat al op de pagina'
  if (FORMS.includes(type) && used.some((other) => FORMS.includes(other)))
    return 'Er staat al een formulier op de pagina'
  return null
}

/* ---------- small helpers for loose data ---------- */

export const asText = (value: unknown): string => (typeof value === 'string' ? value : '')
export const asObject = (value: unknown): Loose =>
  value !== null && typeof value === 'object' && !Array.isArray(value) ? (value as Loose) : {}
export const asItems = (value: unknown): Loose[] =>
  Array.isArray(value) ? value.map(asObject) : []

/** A copy without any link to the original (blocks are plain JSON). */
export function copyOf<Value>(value: Value): Value {
  return JSON.parse(JSON.stringify(value)) as Value
}

/** Sets the value at a path such as `title` or `items.2.text`; a path that does not exist is left alone. */
export function setAt(data: Loose, path: string, next: unknown): void {
  const steps = path.split('.')
  const last = steps.pop() ?? ''
  let owner: unknown = data
  for (const step of steps)
    owner = owner !== null && typeof owner === 'object' ? (owner as Loose)[step] : undefined
  if (owner !== null && typeof owner === 'object') (owner as Loose)[last] = next
}

/* ---------- blocks ---------- */

let lastUid = 0

function lookFrom(value: unknown): EditorLook {
  const { bg, space, pc, phone } = asObject(value)
  return {
    bg: bg === 'wit' || bg === 'grijs' || bg === 'groen' || bg === 'blauw' ? bg : '',
    space: space === 'klein' || space === 'ruim' ? space : '',
    pc: pc !== false,
    phone: phone !== false,
  }
}

/** Only what differs from the normal look, as it is stored; undefined when nothing does. */
export function lookOf(look: EditorLook): BlockLook | undefined {
  const stored: BlockLook = {}
  if (look.bg !== '') stored.bg = look.bg
  if (look.space !== '') stored.space = look.space
  if (!look.pc) stored.pc = false
  if (!look.phone) stored.phone = false
  return Object.keys(stored).length === 0 ? undefined : stored
}

/** The stored blocks for the editor; a kind that this version does not know is left out. */
export function blocksFrom(value: unknown): EditorBlock[] {
  return asItems(value).flatMap(({ type, look, ...data }) =>
    typeof type === 'string' && Object.hasOwn(BLOCK_KINDS, type)
      ? [{ uid: ++lastUid, type: type as BlockType, data: copyOf(data), look: lookFrom(look) }]
      : [],
  )
}

export function newBlock(type: BlockType): EditorBlock {
  return { uid: ++lastUid, type, data: copyOf(kindOf(type).start), look: lookFrom({}) }
}

/** The same block once more. */
export function duplicate(block: EditorBlock): EditorBlock {
  return { ...copyOf(block), uid: ++lastUid }
}

/** The blocks as the server expects them. */
export function blocksForServer(blocks: readonly EditorBlock[]): Loose[] {
  return blocks.map(({ type, data, look }) => ({ type, ...data, look: lookOf(look) ?? {} }))
}

/** What a block is called in the list: its own heading, else its kind. */
export function blockName(block: EditorBlock): string {
  const title = asText(block.data.title)
    .replace(/<[^>]*>/g, ' ')
    .replace(/&nbsp;/g, ' ')
    .replace(/&amp;/g, '&')
    .replace(/&#0?39;/g, "'")
    .replace(/\s+/g, ' ')
    .trim()
  return title === '' ? kindOf(block.type).label : title
}

/** Whether the server keeps this address of a link (Html::link). */
export function isLink(link: string): boolean {
  return (
    /^(?:https?:\/\/[^/]|mailto:|tel:)/i.test(link) || /^(?!\/\/)[^:/?#]*(?:[/?#]|$)/.test(link)
  )
}
