import { expect, test } from 'vitest'
import { axisTop, barName, kpiTiles, minutes } from './kpi'
import type { Kpis } from './model'

const kpis: Kpis = {
  days: 28,
  from: '02-12-2026',
  until: '29-12-2026',
  since: '29-12-2026',
  now: { requests: 3, visits: 60, views: 1200, rate: 0.05 },
  before: { requests: 0, visits: 0, views: 0, rate: null, hasRequests: false, hasVisits: false },
  bars: [],
  pages: [],
  sources: [],
}

test('the axis ends on a round number with a whole number halfway', () => {
  expect([[], [null, 1], [3], [9], [15], [41], [80], [101]].map(axisTop)).toEqual([
    2, 2, 4, 10, 20, 60, 80, 200,
  ])
})

test('a bar is a day or a range', () => {
  const bar = { requests: 0, visits: 0 }
  expect(barName({ ...bar, from: '01-12', until: '01-12' })).toBe('01-12')
  expect(barName({ ...bar, from: '01-12', until: '07-12' })).toBe('01-12 t/m 07-12')
})

test('nothing is compared with a time that was not counted', () => {
  expect(kpiTiles(kpis).map((tile) => [tile.value, tile.hint])).toEqual([
    ['3', 'Nog geen eerdere periode om mee te vergelijken'],
    ['60', 'Geteld sinds 29-12-2026'],
    ['1.200', 'Geteld sinds 29-12-2026'],
    ['5%', 'Geteld sinds 29-12-2026'],
  ])
  expect(kpiTiles({ ...kpis, since: null })[1]).toMatchObject({
    value: '–',
    hint: 'Nog niets geteld',
  })
})

test('with a full period before it, that is next to it', () => {
  const before = {
    requests: 2,
    visits: 50,
    views: 90,
    rate: 0.04,
    hasRequests: true,
    hasVisits: true,
  }
  expect(kpiTiles({ ...kpis, before }).map((tile) => tile.hint)).toEqual([
    '2 in de 4 weken ervoor',
    '50 in de 4 weken ervoor',
    '90 in de 4 weken ervoor',
    '4% in de 4 weken ervoor',
  ])
})

test('a time is in minutes and seconds', () => {
  expect([null, 0, 65, 600].map(minutes)).toEqual(['–', '0:00', '1:05', '10:00'])
})
