import type { PageProps } from '@inertiajs/core'

// The data Laravel sends to the pages (backend/app/Domains/Site/). It describes what a page shows, not where it is
// stored, so it stays the same when the content moves to the database.

/** Editor HTML with its number of top-level nodes; see RichHtml.php. */
export interface RichText {
  html: string
  nodes: number
  /** Only in the page builder: the text as it is stored, and whether the page prints it inside a <p>. */
  raw?: string
  inParagraph?: boolean
}

export interface Link {
  path: string
  label: string
}

/** A link with a photo behind it: a service or a project. */
export interface Tile {
  path: string
  image: string
  title: string
}

export interface Step {
  title: string
  text: string
}

export interface Review {
  text: string
  author: string
}

export interface Banner {
  title: string
  image: string
}

/** The block with a heading on the left (HTML) and text on the right. */
export interface Intro {
  title: string
  text: RichText
}

export interface ImageBlock {
  image: string
  text: RichText
}

/** What every page gets, for <head> and the footer. */
export type SharedProps = PageProps & {
  seo: {
    title: string
    description: string | null
    keywords: string | null
    author: string | null
    canonical: string
  }
  footer: { services: Link[]; locations: Link[] }
}

/** The homepage and the location pages. */
export interface LandingProps {
  hero: { title: string; text: RichText; image: string; slides: string[] }
  intro: Intro
  between: { title: string; text: RichText; image: string }
  specialities: { title: string; text: RichText }
  services: Tile[]
  reviews: Review[]
  steps: Step[]
}
