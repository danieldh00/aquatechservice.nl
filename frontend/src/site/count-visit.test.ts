import { expect, test } from 'vitest'
import { visitFrom } from './count-visit'

test('a visit starts from another site or from nowhere', () => {
  expect(visitFrom('https://www.google.com/', 'aquatechservice.nl')).toBe('www.google.com')
  expect(visitFrom('', 'aquatechservice.nl')).toBe('')
  expect(visitFrom('no address', 'aquatechservice.nl')).toBe('')
})

test('a next page of the site is not another visit, with or without www', () => {
  expect(visitFrom('https://www.aquatechservice.nl/diensten', 'aquatechservice.nl')).toBeNull()
  expect(visitFrom('https://aquatechservice.nl/', 'aquatechservice.nl')).toBeNull()
})
