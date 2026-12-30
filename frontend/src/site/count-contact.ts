import { isTestVisit } from './test-visit'

/** Where the server counts these clicks (ContactClickController.php). It only gets which of the two it was. */
const CONTACT_PATH = '/contactwijze'

/** Whether this link calls the company or opens a chat in WhatsApp; null for any other link. */
export function contactWay(href: string): 'phone' | 'whatsapp' | null {
  if (/^tel:/i.test(href)) return 'phone'
  return /^(?:whatsapp:|https?:\/\/(?:wa\.me|(?:api\.|www\.)?whatsapp\.com)(?:[/?#]|$))/i.test(href)
    ? 'whatsapp'
    : null
}

/**
 * One listener for the whole page, because the links are also in texts of the editor. Each way counts once until the
 * site is loaded again: who taps twice still makes one call.
 */
export function countContact(): void {
  const told = new Set<string>()
  document.addEventListener(
    'click',
    (event) => {
      const link = event.target instanceof Element ? event.target.closest('a') : null
      const way = contactWay(link?.getAttribute('href') ?? '')
      if (way === null || told.has(way) || isTestVisit()) return
      told.add(way)
      navigator.sendBeacon(CONTACT_PATH, new URLSearchParams({ event: way }))
    },
    { capture: true },
  )
}
