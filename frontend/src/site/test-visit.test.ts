import { afterEach, expect, test, vi } from 'vitest'

const beacon = vi.fn<(url: string, data: URLSearchParams) => boolean>(() => true)

/** The page as a browser loads it: with Clarity filled in, on the real address. */
async function open(address: string, webdriver = false) {
  vi.resetModules()
  beacon.mockClear()
  Object.defineProperty(navigator, 'webdriver', { value: webdriver, configurable: true })
  Object.defineProperty(navigator, 'sendBeacon', { value: beacon, configurable: true })
  Object.defineProperty(document, 'visibilityState', { value: 'visible', configurable: true })
  performance.getEntriesByType = () => []
  history.replaceState(null, '', address)
  document.head.innerHTML =
    '<meta name="measure-clarity" content="abc"><meta name="measure-live" content="1">'
  const { useMeasuring } = await import('./measuring')
  const measuring = useMeasuring()
  measuring.start()
  measuring.start()
  return measuring
}
const events = () => beacon.mock.calls.map(([url, data]) => `${url} ${data.toString()}`)
const services = () => document.querySelectorAll('script[src*="clarity.ms"]').length

afterEach(() => {
  localStorage.clear()
  sessionStorage.clear()
})

test('a visitor counts once with the notice and once with the first answer', async () => {
  const { asking, answer, ask } = await open('/')
  expect(asking.value).toBe(true)
  expect(events()).toEqual(['/keuze event=shown'])
  answer(true)
  expect(services()).toBe(1)
  // The link in the footer: a change of an earlier choice.
  ask()
  answer(true)
  expect(events()).toEqual(['/keuze event=shown', '/keuze event=agreed'])
})

test('somebody who chose before is not asked and does not count', async () => {
  ;(await open('/')).answer(true)
  const { asking } = await open('/contact')
  expect(asking.value).toBe(false)
  expect(events()).toEqual([])
  expect(services()).toBe(1)
})

test('a check of the site sees the notice, but nothing measures it', async () => {
  for (const [address, webdriver] of [
    ['/', true],
    ['/#niet-meten', false],
    // A next page in the same tab.
    ['/contact', false],
  ] as const) {
    localStorage.clear()
    const { asking, answer } = await open(address, webdriver)
    expect(asking.value).toBe(true)
    answer(true)
    expect(asking.value).toBe(false)
    expect(events()).toEqual([])
    expect(services()).toBe(0)
  }
})
