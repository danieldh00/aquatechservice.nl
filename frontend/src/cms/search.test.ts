import { expect, test } from 'vitest'
import { chances, clickRate, figureRows, position } from './search'

const row = (name: string, impressions: number, at: number) => ({
  name,
  clicks: 1,
  impressions,
  position: at,
})

test('a chance is shown often enough and stands just too low, the most shown first', () => {
  const rows = [
    row('top', 90, 2),
    row('b', 20, 8),
    row('a', 50, 12),
    row('rare', 9, 8),
    row('far', 90, 31),
  ]
  expect(chances(rows).map(({ name }) => name)).toEqual(['a', 'b'])
})

test('a page of the site gets its name and form, another address stays as it is', () => {
  const page = { key: '/contact', label: 'contact', editPath: '/page/content/edit/5', index: null }
  const rows = figureRows([row('/contact', 1200, 3.25), row('/oud', 4, 9)], [page])
  expect(rows[0]).toMatchObject({
    cells: { name: 'contact', impressions: '1.200' },
    editPath: page.editPath,
  })
  expect(rows[1]).toMatchObject({ cells: { name: '/oud', rate: '25%' }, editPath: null })
})

test('without impressions there is no rate and no position', () => {
  expect([clickRate(0, 0), position(0)]).toEqual(['–', '–'])
})
