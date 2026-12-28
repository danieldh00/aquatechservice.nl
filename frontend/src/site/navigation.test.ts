import { describe, expect, it } from 'vitest'
import { isPageLink } from './navigation'

const current = new URL('https://aquatechservice.nl/diensten/levering-producten')

function link(attributes: Record<string, string>): HTMLAnchorElement {
  const element = document.createElement('a')
  for (const [name, value] of Object.entries(attributes)) element.setAttribute(name, value)
  // jsdom resolves href against its own address; the browser does it against the page.
  Object.defineProperty(element, 'href', { value: new URL(attributes.href ?? '', current).href })
  return element
}

describe('isPageLink', () => {
  it.each([
    ['/contact'],
    ['../../hvtberegening/tuinberegening'],
    ['https://aquatechservice.nl/diensten/water-&-pomptechniek'],
    ["/hvtberegening/'t harde"],
    ['/contact#formulier'],
  ])('takes over %s', (href) => {
    expect(isPageLink(link({ href }), current)).toBe(true)
  })

  it.each([
    ['another site', { href: 'https://www.instagram.com/hvtberegening/' }],
    ['a phone number', { href: 'tel:0647212019' }],
    ['a mail address', { href: 'mailto:info@aquatechservice.nl' }],
    ['a file', { href: '/pdf/Algemene voorwaarden HVT Beregening.pdf' }],
    ['a new tab', { href: '/contact', target: '_blank' }],
    ['a photo in the lightbox', { href: '/foto', 'data-lightbox': 'project-gallery' }],
    ['an anchor on this page', { href: '#prijzen' }],
  ])('leaves %s to the browser', (_, attributes) => {
    expect(isPageLink(link(attributes), current)).toBe(false)
  })
})
