import { expect, test } from 'vitest'
import { readLinks, writeLinks } from './links'

test('links go to text and back', () => {
  const text = 'Home | /\nOver ons | /over-ons'
  expect(readLinks(text)).toEqual([
    { label: 'Home', path: '/' },
    { label: 'Over ons', path: '/over-ons' },
  ])
  expect(writeLinks(readLinks(text))).toBe(text)
  expect(readLinks('')).toEqual([])
})

test('an empty row is left out, a half one stays and a line in a text cannot shift the address', () => {
  expect(
    writeLinks([
      { label: ' ', path: '' },
      { label: 'Alleen tekst', path: '' },
      { label: 'A | b', path: ' /contact ' },
    ]),
  ).toBe('Alleen tekst | \nA   b | /contact')
})
