import type { Link, Review, Step, Tile } from '../../site/model'
import type { LocationLink } from '../../site/blocks'

export type Loose = Record<string, unknown>

/** What is stored of a page in the page builder (BuilderController::state). */
export interface LayoutState {
  /** Null when nothing is stored yet: then the blocks are those of the ordinary page. */
  version: number | null
  live: boolean
  hasDraft: boolean
  isPublished: boolean
  canRevert: boolean
  publishedAt: string | null
  blocks?: Loose[]
}

/** The lists that come from their own tables. */
export interface SiteLists {
  services: Tile[]
  projects: Tile[]
  reviews: Review[]
  steps: Step[]
  locations: LocationLink[]
}

/** Another page that can be built. */
export interface PageChoice {
  id: number
  name: string
  address: string
}

export interface BuilderProps {
  name: string
  title: string
  /** Without a slash in front. */
  address: string
  path: string
  uploadPath: string
  formPath: string
  indexPath: string
  /** Visitors do not see this page yet, whatever is published here. */
  isDraft: boolean
  state: LayoutState
  pages: PageChoice[]
  images: string[]
  lists: SiteLists
  footer: { services: Link[]; locations: Link[] }
  styles: string[]
}
