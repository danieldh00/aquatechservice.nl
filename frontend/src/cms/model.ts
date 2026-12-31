import type { PageProps } from '@inertiajs/core'

// The data Laravel sends to the CMS (backend/app/Domains/Cms/).

export type CmsProps = PageProps & {
  user: { name: string; email: string } | null
  flash: string | null
}

/** MFA of who is signed in (backend/app/Domains/Cms/Http/MfaController.php). */
export interface MfaState {
  enabled: boolean
  recoveryLeft: number
  /** While setting up: the QR code as an image, and the same key as text. */
  setup: { qr: string; key: string } | null
  /** Only right after they were made. */
  codes: string[] | null
}

export interface Option {
  value: string
  label: string
}

export interface FormField {
  name: string
  label: string
  type:
    | 'text'
    | 'textarea'
    | 'html'
    | 'image'
    | 'number'
    | 'select'
    | 'slug'
    | 'checkbox'
    | 'password'
    | 'links'
  /** Fields with the same section share a card that folds; '' is the open card at the top. */
  section: string
  hint: string | null
  required: boolean
  options: Option[]
  /** For an image its address, or null without one. */
  value: string | null
  locked: boolean
}

export interface Row {
  id: number | string
  cells: Record<string, string | number | null>
  editPath: string | null
  destroyPath: string | null
}

/** The connection with Microsoft 365: where to make it, and until when it works ('d-m-Y'). */
export interface WaitingConnection {
  sender: string
  /** Why the permission could not be made; '' when it was. */
  error: string
  /** What Microsoft answered to the last test mail. */
  refused: string
  /** Test mails in a row that Microsoft took, and how many it takes to change over. */
  good: number
  needed: number
  gaveUp: boolean
  /** The same by hand, in Exchange Online PowerShell. */
  commands: string | null
}

export interface Connection {
  path: string
  sender: string
  until: string | null
  endsSoon: boolean
  /** Whether the site may only mail from the mailbox of the sender. */
  limited: boolean
  /** A connection for one mailbox that does not work yet; until then the site mails through the one it has. */
  waiting: WaitingConnection | null
  /** Why Microsoft refuses the mail of the connection of now; '' when it does not. */
  refused: string
  /** The connection of before may still mail from every mailbox. */
  oldPermission: boolean
}

/** What the CMS shows with a sent contact form. */
export interface ContactInfo {
  photo: string | null
  /** Where the visitor came from; null when that is not known. */
  origin: string | null
  status: string
  error: string | null
  /** The number in the Hub, or why it is not there yet. */
  hub: string | null
  resendPath: string
}

export interface Photo {
  id: number
  image: string
  text: string
  updatePath: string
  destroyPath: string
}

export interface Pages {
  current: number
  last: number
  from: number
  to: number
  total: number
}

/** A version of the site: a commit on main, mostly a merged pull request. */
export interface Version {
  commit: string
  /** For people, such as 1.0.12; missing in what an older server script wrote down. */
  number?: string
  date: string
  title: string
}

export type UpdateStep = 'check' | 'backup' | 'build' | 'start'

/** The last check or update somebody asked for or that installed something, as the server wrote it down. */
export interface UpdateRun {
  kind: 'check' | 'update'
  state: 'running' | 'done' | 'failed'
  step: UpdateStep
  startedAt: string
  changedAt: string
  message: string
}

export interface UpdateState {
  /** False where the server does not take requests, for example on a computer of a developer. */
  available: boolean
  /** Asked for, but not picked up yet. */
  requested: 'check' | 'update' | null
  version: {
    current: Version | null
    available: Version | null
    /** What is new in the available version, newest first. */
    changes: Version[]
    /** Commit of a version that did not work; the server only tries it again when somebody asks. */
    failed: string
    checkedAt: string
  } | null
  run: UpdateRun | null
}

export type SeoLevel = 'error' | 'advice' | 'rule'

/** What an SEO check says (backend/app/Domains/Seo/Check.php). */
export interface SeoCheck {
  check: string
  level: SeoLevel
  title: string
  advice: string
  /** Page of Google with the explanation. */
  source: string | null
}

/** Where a check found something, and what it measured there. */
export interface SeoFinding extends SeoCheck {
  /** Label of the field, or '' for the whole page. */
  place: string
  detail: string
}

/** A page where a visitor sees a photo. */
export interface PhotoPage {
  key: string
  label: string
  editPath: string
  places: string[]
  /** Null when the photo is in none of its texts. */
  alt: string | null
  /** Whether one of its texts shows the photo without one. */
  noAlt: boolean
  /** Only for a photo that was added to a service. */
  destroyPath: string | null
}

export interface SitePhoto {
  /** Inside /storage/. */
  path: string
  url: string
  /** In bytes; null when the file is not there. */
  size: number | null
  pages: PhotoPage[]
  /** Whether the SEO tips call it heavy. */
  heavy: boolean
  /** In bytes; null for a photo that was not made lighter. */
  originalSize: number | null
}

export interface SeoGroup extends SeoCheck {
  pages: {
    label: string
    path: string | null
    editPath: string
    tips: { place: string; detail: string }[]
    /** Only for a page without links: it can go on the sitemap, or be left out. */
    choice: { id: number; canShow: boolean } | null
  }[]
}

/** Where to ask AI for a proposal, and whether its key is filled in. */
export interface SeoOffer {
  path: string
  ready: boolean
}

export interface SeoSuggestion {
  title: string
  description: string
  /** A new piece of text for the page, only in a proposal for searches. */
  heading?: string
  paragraphs?: string[]
  /** `number`: which image in that field, from 1. */
  alts?: { place: string; number: number; text: string }[]
  questions: string[]
  /** A text was left out, because it had a number or address that is not on the page. */
  dropped: boolean
}

/** How often the site was shown and clicked in Google, and where it stood on average. */
export interface SearchTotals {
  clicks: number
  impressions: number
  position: number
}

/** The same for one search or one page; `name` is the search or the key of the page. */
export interface SearchRow extends SearchTotals {
  name: string
}

export interface SearchQuery extends SearchRow {
  /** Key of the page to improve (SearchTargets); null when none fits. */
  page: string | null
}

/** The searches of Google that belong to one page (backend/app/Domains/SearchConsole/PageSearches.php). */
export interface PageSearches extends SeoOffer {
  /** `elsewhere`: Google showed other pages for it. `missing`: the words that are nowhere on the page. */
  rows: (SearchRow & { elsewhere: boolean; missing: string[] })[]
  total: number
  /** The fields that can take a new piece of text; none for a page from the page builder. */
  fields: { name: string; label: string }[]
  error?: string
}

/** Four weeks of Google Search Console (backend/app/Domains/SearchConsole/SearchFigures.php). */
export interface SearchReport {
  from: string
  until: string
  now: SearchTotals
  before: SearchTotals
  queries: SearchQuery[]
  pages: SearchRow[]
  sitemaps: {
    path: string
    read: string | null
    pending: boolean
    errors: number
    warnings: number
  }[]
  /** "tot 60 km van Nunspeet"; null when every place counts. */
  area: string | null
  /** The searches that do not count because they are about a place outside it. */
  outside: string[]
}

/** A page of the site; `index` is null as long as nobody asked Google about it. */
export interface SearchPage {
  key: string
  label: string
  editPath: string
  index: { indexed: boolean; state: string; crawled: string | null } | null
}

export interface KpiTotals {
  requests: number
  visits: number
  views: number
  /** Requests per visit, from 0 to 1; null without visits. */
  rate: number | null
}

/** One or more days, 'd-m'. Null is a time in which nothing was counted yet. */
export interface KpiBar {
  from: string
  until: string
  requests: number | null
  visits: number | null
}

/** The totals of a period (backend/app/Domains/Statistics/Kpis.php). */
export interface KpiSummary {
  days: number
  /** First day with visits, 'd-m-Y'; null as long as there are none. */
  since: string | null
  now: KpiTotals
  /** `has…`: whether that whole period was counted, so that it can be compared. */
  before: KpiTotals & { hasRequests: boolean; hasVisits: boolean }
}

/** With everything behind them. */
export interface Kpis extends KpiSummary {
  from: string
  until: string
  bars: KpiBar[]
  /** `path` is '' for all addresses outside the sitemap; `visits` is how many started there. */
  pages: { path: string; views: number; visits: number }[]
  sources: { label: string; visits: number; requests: number }[]
}

export interface CookieTotals {
  /** Visits in which the notice was on the screen. */
  shown: number
  agreed: number
  refused: number
}

/** Visits in which somebody clicked on the phone number or on WhatsApp. */
export interface ContactTotals {
  phone: number
  whatsapp: number
}

/** Totals per day of something that visitors did (backend/app/Domains/Statistics/DayFigures.php). */
export interface DayFigures<Totals> {
  /** First day it was counted, 'd-m-Y'; null as long as nothing was. */
  since: string | null
  now: Totals
  /** Null when that period was not counted as a whole. */
  before: Totals | null
  bars: (Totals & { from: string; until: string })[]
}

/** What Clarity saw on the site or on one page (backend/app/Domains/Clarity/FiguresController.php). */
export interface ClarityRow {
  /** '' is all addresses outside the sitemap. */
  path: string
  sessions: number
  /** How far down visitors came, from 0 to 1. */
  scroll: number | null
  /** Active time per visit. */
  seconds: number | null
  /** Visits in which this happened. */
  deadClicks: number
  rageClicks: number
  quickBacks: number
  errors: number
}
