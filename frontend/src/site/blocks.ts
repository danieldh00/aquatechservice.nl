import type { ImageBlock, Review, RichText, Step, Tile } from './model'

// The blocks of a page of the page builder, as Laravel sends them (backend/app/Domains/Builder/BuiltPage.php).

/** What differs from the normal look. */
export interface BlockLook {
  bg?: 'wit' | 'grijs' | 'groen' | 'blauw'
  space?: 'klein' | 'ruim'
  pc?: false
  phone?: false
}

interface WithButton {
  button: string
  link: string
}

interface WithImage {
  image: string
  alt: string
}

export interface LocationLink {
  path: string
  title: string
  text: string
}

export type BlockContent =
  | ({ type: 'hero'; title: string; html: RichText; image: string } & WithButton & {
        items: { image: string }[]
      })
  | { type: 'banner'; title: string; image: string }
  | ({ type: 'intro'; title: string; html: RichText } & WithButton & WithImage)
  | ({ type: 'photo-text'; subtitle: string; title: string; html: RichText } & WithButton &
      WithImage)
  | ({ type: 'between'; title: string; html: RichText; image: string } & WithButton)
  | { type: 'heading'; title: string; html: RichText }
  | { type: 'photo-blocks'; items: (WithImage & { html: RichText })[] }
  | { type: 'services' | 'projects'; list: Tile[] }
  | { type: 'project-slider'; title: string; list: Tile[] }
  | { type: 'reviews'; title: string; list: Review[] }
  | { type: 'usps' }
  | { type: 'steps'; list: Step[] }
  | { type: 'contact-form'; subtitle: string; title: string; image: string }
  | {
      type: 'contact'
      title: string
      html: RichText
      address: RichText
      contact: RichText
      hours: RichText
      formTitle: string
    }
  | { type: 'locations'; list: LocationLink[] }
  | { type: 'text'; html: RichText }
  | ({ type: 'image'; caption: string; link: string } & WithImage)
  | ({ type: 'split'; title: string; html: RichText; side: 'links' | 'rechts' } & WithButton &
      WithImage)
  | { type: 'columns'; items: { title: string; text: string }[] }
  | { type: 'faq'; title: string; items: { question: string; answer: string }[] }
  | ({ type: 'cta'; title: string; text: string } & WithButton)
  | { type: 'gallery'; items: WithImage[] }
  | { type: 'space'; size: 'klein' | 'normaal' | 'ruim' }

/** `editKey`: which block of the page builder this is; visitors never get it. */
export type BuiltBlock = BlockContent & { look?: BlockLook; editKey?: string }

export type PhotoBlock = ImageBlock & { alt?: string }
