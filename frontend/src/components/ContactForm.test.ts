import { afterEach, beforeEach, expect, test, vi } from 'vitest'
import { createApp, nextTick } from 'vue'
import type { App } from 'vue'
import ContactForm from './ContactForm.vue'

let app: App
let page: HTMLElement
beforeEach(() => {
  page = document.body.appendChild(document.createElement('div'))
  app = createApp(ContactForm)
  app.mount(page)
  // Not in jsdom.
  Element.prototype.scrollIntoView = vi.fn()
})
afterEach(() => {
  app.unmount()
  page.remove()
  vi.unstubAllGlobals()
})

const fields = () =>
  [...page.querySelectorAll<HTMLInputElement | HTMLTextAreaElement>('input, textarea')].filter(
    (field) => field.name !== 'my_name',
  )

test('every field has a label of its own, also the address that somebody types', async () => {
  page.querySelector<HTMLElement>('.address_switch')?.click()
  await nextTick()
  expect(fields().map((field) => [field.name, field.labels?.[0]?.textContent])).toEqual([
    ['first_name', 'Voornaam'],
    ['last_name', 'Achternaam'],
    ['email', 'E-mailadres'],
    ['phone', 'Telefoon'],
    ['postcode', 'Postcode'],
    ['house_number', 'Huisnr.'],
    ['suffix', 'Toev.'],
    ['address', 'Adres'],
    ['photo', 'Foto van tuin/project'],
    ['message', 'Uw bericht'],
  ])
})

test('the browser may fill in what it knows of the visitor', () => {
  const known = fields().map((field) => [field.name, field.autocomplete])
  expect(Object.fromEntries(known)).toMatchObject({
    first_name: 'given-name',
    last_name: 'family-name',
    email: 'email',
    phone: 'tel',
    postcode: 'postal-code',
  })
})

test('after a refusal the first wrong field says what is wrong and has the focus', async () => {
  const errors = { email: ['Vul een geldig e-mailadres in.'], message: ['Vul een bericht in.'] }
  vi.stubGlobal(
    'fetch',
    vi.fn(() => Promise.resolve(Response.json({ errors }, { status: 422 }))),
  )
  page.querySelector('form')?.dispatchEvent(new Event('submit', { cancelable: true }))
  await vi.waitFor(() => {
    expect(page.querySelectorAll('[aria-invalid="true"]')).toHaveLength(2)
  })

  const wrong = document.activeElement
  expect(wrong?.getAttribute('name')).toBe('email')
  const text = document.getElementById(wrong?.getAttribute('aria-describedby') ?? '')
  expect(text?.textContent).toBe('Vul een geldig e-mailadres in.')
  expect(page.querySelector('[name="first_name"]')?.hasAttribute('aria-invalid')).toBe(false)
})
