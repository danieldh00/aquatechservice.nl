import { expect, test } from 'vitest'
import type { SeoFinding } from './model'
import { byCheck } from './seo'

const tip = (check: string, place: string): SeoFinding => ({
  check,
  place,
  level: 'advice',
  title: '',
  advice: '',
  source: null,
  detail: '',
})

test('findings of one check come together and keep their order', () => {
  const groups = byCheck([tip('a', '1'), tip('b', '2'), tip('a', '3')])
  expect(groups.map((group) => group.map((found) => found.place))).toEqual([['1', '3'], ['2']])
})
