import { expect, test } from 'vitest'
import { adOf, visitFrom } from './count-visit'

test('a visit starts from another site or from nowhere', () => {
  expect(visitFrom('https://www.google.com/', 'aquatechservice.nl')).toBe('www.google.com')
  expect(visitFrom('', 'aquatechservice.nl')).toBe('')
  expect(visitFrom('no address', 'aquatechservice.nl')).toBe('')
})

test('a next page of the site is not another visit, with or without www', () => {
  expect(visitFrom('https://www.aquatechservice.nl/diensten', 'aquatechservice.nl')).toBeNull()
  expect(visitFrom('https://aquatechservice.nl/', 'aquatechservice.nl')).toBeNull()
})

test('an advertisement is known by its marks, with the campaign but not the click', () => {
  expect(adOf('?gclid=abc&gad_campaignid=123')).toEqual({ campaign: '123' })
  expect(adOf('?utm_medium=CPC&utm_campaign=voorjaar&gad_campaignid=1')).toEqual({
    campaign: 'voorjaar',
  })
  expect(adOf('?msclkid=abc')).toEqual({ campaign: '' })
  expect(adOf('?utm_medium=email&utm_campaign=nieuwsbrief')).toBeNull()
  expect(adOf('')).toBeNull()
})
