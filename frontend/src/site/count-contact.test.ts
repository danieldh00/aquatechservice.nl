import { expect, test, vi } from 'vitest'
import { contactWay, countContact } from './count-contact'

test('a call and a chat are known by the link', () => {
  expect(contactWay('tel:+31612345678')).toBe('phone')
  expect(contactWay('TEL:0612345678')).toBe('phone')
  for (const link of [
    'https://wa.me/31612345678',
    'https://api.whatsapp.com/send?phone=31612345678',
    'whatsapp://send?phone=31612345678',
  ]) {
    expect(contactWay(link)).toBe('whatsapp')
  }
  for (const link of ['', '/contact', 'mailto:a@example.com', 'https://wa.me.example.com/']) {
    expect(contactWay(link)).toBeNull()
  }
})

test('each way counts once, and a check of the site not at all', () => {
  const beacon = vi.fn<(url: string, data: URLSearchParams) => boolean>(() => true)
  const automatic = (value: boolean) =>
    Object.defineProperty(navigator, 'webdriver', { value, configurable: true })
  Object.defineProperty(navigator, 'sendBeacon', { value: beacon, configurable: true })
  document.body.innerHTML =
    '<a href="tel:06"><p>Bel</p></a><a href="https://wa.me/316"><i></i></a><a href="#x"><b></b></a>'
  const click = (selector: string) => document.querySelector<HTMLElement>(selector)?.click()
  countContact()
  // jsdom cannot follow the links.
  document.addEventListener('click', (event) => {
    event.preventDefault()
  })

  automatic(true)
  click('p')
  expect(beacon).not.toHaveBeenCalled()
  automatic(false)
  for (const selector of ['p', 'p', 'b', 'i', 'i']) click(selector)
  expect(beacon.mock.calls.map(([url, data]) => `${url} ${data.toString()}`)).toEqual([
    '/contactwijze event=phone',
    '/contactwijze event=whatsapp',
  ])
})
