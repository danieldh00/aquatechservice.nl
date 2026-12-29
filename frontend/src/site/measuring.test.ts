import { expect, test } from 'vitest'
import { isValid } from './measuring'

const DAY = 24 * 60 * 60 * 1000
const choice = { agreed: true, services: ['a'], at: 0 }

test('a choice holds for half a year', () => {
  expect(isValid(choice, ['a'], 179 * DAY)).toBe(true)
  expect(isValid(choice, ['a'], 181 * DAY)).toBe(false)
  expect(isValid(null, ['a'], 0)).toBe(false)
})

test('a service that came later is asked again, one that went away is not', () => {
  expect(isValid(choice, ['a', 'b'], DAY)).toBe(false)
  expect(isValid({ ...choice, services: ['a', 'b'] }, ['a'], DAY)).toBe(true)
})
