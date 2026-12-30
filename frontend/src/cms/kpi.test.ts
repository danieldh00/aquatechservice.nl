import { expect, test } from 'vitest'
import { axisTop, barName, contactTiles, cookieShares, kpiTiles, minutes } from './kpi'
import type { KpiSummary } from './model'

const kpis: KpiSummary = {
  days: 28,
  since: '29-12-2026',
  now: { requests: 3, visits: 60, views: 1200, rate: 0.05 },
  before: { requests: 0, visits: 0, views: 0, rate: null, hasRequests: false, hasVisits: false },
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
  expect(Object.values(kpiTiles(kpis)).map((tile) => [tile.value, tile.hint])).toEqual([
    ['3', 'Nog geen eerdere periode om mee te vergelijken'],
    ['60', 'Geteld sinds 29-12-2026'],
    ['1.200', 'Geteld sinds 29-12-2026'],
    ['5%', 'Geteld sinds 29-12-2026'],
  ])
  expect(kpiTiles({ ...kpis, since: null }).visits).toMatchObject({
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
  expect(Object.values(kpiTiles({ ...kpis, before })).map((tile) => tile.hint)).toEqual([
    '2 in de 4 weken ervoor',
    '50 in de 4 weken ervoor',
    '90 in de 4 weken ervoor',
    '4% in de 4 weken ervoor',
  ])
})

test('a time is in minutes and seconds', () => {
  expect([null, 0, 65, 600].map(minutes)).toEqual(['–', '0:00', '1:05', '10:00'])
})

test('the shares of the cookie notice, also with answers to a notice of the day before', () => {
  expect(cookieShares({ shown: 20, agreed: 5, refused: 3 })).toEqual({
    agreed: 0.25,
    refused: 0.15,
    ignored: 0.6,
  })
  expect(cookieShares({ shown: 1, agreed: 1, refused: 1 }).ignored).toBe(0)
  expect(cookieShares({ shown: 0, agreed: 0, refused: 0 }).agreed).toBeNull()
})

test('clicks compare with the period before once that was counted', () => {
  const contact = { since: '31-12-2026', now: { phone: 4, whatsapp: 0 }, before: null, bars: [] }
  expect(contactTiles(contact, 28).map(({ value, hint }) => [value, hint])).toEqual([
    ['4', 'Eerste klik op 31-12-2026'],
    ['0', 'Eerste klik op 31-12-2026'],
  ])
  const [phone] = contactTiles({ ...contact, before: { phone: 2, whatsapp: 1 } }, 28)
  expect(phone?.hint).toBe('2 in de 4 weken ervoor')
  expect(contactTiles({ ...contact, since: null }, 28)[0]?.hint).toBe('Nog geen klik geteld')
})
