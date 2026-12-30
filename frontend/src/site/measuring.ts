import { computed, ref } from 'vue'
import { startsVisit, whenVisible } from './count-visit'
import { isTestVisit } from './test-visit'

/** Something that measures visitors. It starts only after the visitor agreed, and only on the real site. */
export interface Service {
  /** The tag in the head with the ID (`app.blade.php`). Without the tag the service is off. */
  meta: string
  name: string
  /** What it does, for the notice: "Met <name> <purpose>." */
  purpose: string
  /** How the names of its cookies start, to remove them when the visitor changes their mind. */
  cookies: string[]
  load: (id: string) => void
}

export const SERVICES: Service[] = [
  {
    meta: 'measure-google-analytics',
    name: 'Google Analytics',
    purpose: 'tellen wij bezoeken en zien wij welke pagina’s worden bekeken',
    cookies: ['_ga'],
    load: analytics,
  },
  {
    meta: 'measure-clarity',
    name: 'Microsoft Clarity',
    purpose: 'nemen wij op hoe u de website gebruikt: muisbewegingen, klikken en scrollen',
    cookies: ['_clck', '_clsk'],
    load: clarity,
  },
]

/** What the visitor chose, and for which services: a service that comes later is asked again. */
export interface Choice {
  agreed: boolean
  services: string[]
  /** In milliseconds. */
  at: number
}

const KEY = 'cookies'
/** After half a year the question comes again. */
const VALID = 180 * 24 * 60 * 60 * 1000

export function isValid(choice: Choice | null, services: string[], now: number): choice is Choice {
  return (
    choice !== null &&
    now - choice.at < VALID &&
    services.every((service) => choice.services.includes(service))
  )
}

// Filled in the browser only, so the HTML of the server is the same for every visitor and can be cached.
const active = ref<Service[]>([])
const choice = ref<Choice | null>(null)
const asking = ref(false)
const started = new Set<string>()
let shown = false

/** Where the server counts what visitors do with the notice (CookieController.php). It only gets the event. */
const EVENT_PATH = '/keuze'

function tell(event: 'shown' | 'agreed' | 'refused'): void {
  if (!isTestVisit()) navigator.sendBeacon(EVENT_PATH, new URLSearchParams({ event }))
}

/** Once in a visit, however many pages somebody opens without an answer. */
function tellShown(): void {
  if (shown) return
  shown = true
  if (startsVisit()) {
    whenVisible(() => {
      tell('shown')
    })
  }
}

const idOf = (service: Service) =>
  document.querySelector<HTMLMetaElement>(`meta[name="${service.meta}"]`)?.content ?? ''

function saved(): Choice | null {
  try {
    const value = JSON.parse(localStorage.getItem(KEY) ?? 'null') as Partial<Choice> | null
    return value && typeof value.at === 'number' && Array.isArray(value.services)
      ? { agreed: value.agreed === true, services: value.services, at: value.at }
      : null
  } catch {
    // Storage is blocked or holds something else: nothing chosen.
    return null
  }
}

function load(): void {
  if (!document.querySelector('meta[name="measure-live"]') || isTestVisit()) return
  for (const service of active.value) {
    if (started.has(service.meta)) continue
    started.add(service.meta)
    service.load(idOf(service))
  }
}

/** Runs on every page. Does nothing when no service is filled in. */
function start(): void {
  active.value = SERVICES.filter((service) => idOf(service) !== '')
  if (active.value.length === 0) return
  const last = choice.value ?? saved()
  const names = active.value.map((service) => service.meta)
  choice.value = isValid(last, names, Date.now()) ? last : null
  asking.value ||= choice.value === null
  if (choice.value === null) tellShown()
  if (choice.value?.agreed) load()
}

function answer(agreed: boolean): void {
  const services = active.value.map((service) => service.meta)
  // Somebody who changes an earlier choice did not answer the notice.
  if (choice.value === null) tell(agreed ? 'agreed' : 'refused')
  choice.value = { agreed, services, at: Date.now() }
  asking.value = false
  try {
    localStorage.setItem(KEY, JSON.stringify(choice.value))
  } catch {
    // Storage is blocked: the choice holds until the page is left.
  }
  if (agreed) {
    load()
  } else {
    removeCookies()
    // A script that runs cannot be stopped in another way.
    if (started.size > 0) location.reload()
  }
}

function removeCookies(): void {
  const prefixes = SERVICES.flatMap((service) => service.cookies)
  const host = location.hostname
  for (const cookie of document.cookie.split('; ')) {
    const name = cookie.split('=')[0] ?? ''
    if (!prefixes.some((prefix) => name.startsWith(prefix))) continue
    for (const domain of ['', `; domain=${host}`, `; domain=${host.replace(/^www\./, '')}`]) {
      document.cookie = `${name}=; path=/; max-age=0${domain}`
    }
  }
}

export function useMeasuring() {
  return {
    asking,
    choice,
    /** The services that are filled in. Empty on the server. */
    services: computed(() => active.value),
    start,
    answer,
    ask: () => {
      asking.value = true
    },
  }
}

function addScript(src: string): void {
  const script = document.createElement('script')
  script.async = true
  script.src = src
  document.head.append(script)
}

function analytics(id: string): void {
  const page = window as typeof window & { dataLayer?: unknown[] }
  const layer = (page.dataLayer ??= [])
  // Google reads the `arguments` object itself; an array does not work.
  const gtag: (...values: unknown[]) => void = function () {
    // eslint-disable-next-line prefer-rest-params
    layer.push(arguments)
  }
  gtag('js', new Date())
  gtag('config', id)
  addScript(`https://www.googletagmanager.com/gtag/js?id=${encodeURIComponent(id)}`)
}

/** Records visits. What is in the contact form stays out of it: that has `data-clarity-mask`. */
function clarity(id: string): void {
  type Queue = ((...values: unknown[]) => void) & { q?: unknown[] }
  const page = window as typeof window & { clarity?: Queue }
  const queue: Queue = function () {
    // As in the script of Microsoft, which reads the `arguments` object.
    // eslint-disable-next-line prefer-rest-params
    ;(queue.q ??= []).push(arguments)
  }
  page.clarity ??= queue
  // The visitor agreed to statistics, not to advertisements.
  page.clarity('consentv2', { ad_Storage: 'denied', analytics_Storage: 'granted' })
  addScript(`https://www.clarity.ms/tag/${encodeURIComponent(id)}`)
}
