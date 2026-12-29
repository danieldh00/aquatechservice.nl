import { expect, it } from 'vitest'
import { slugFrom } from './slug'

it('makes the addresses the old CMS made', () => {
  expect(slugFrom('Water & pomptechniek')).toBe('water-&-pomptechniek')
  expect(slugFrom('Aanleg, Onderhoud & Service')).toBe('aanleg-onderhoud-&-service')
  expect(slugFrom('Beregeningsproject in Zwolle')).toBe('beregeningsproject-in-zwolle')
})

it('leaves out what cannot be in an address', () => {
  expect(slugFrom(' 50% korting / actie? ')).toBe('50-korting-actie')
})
