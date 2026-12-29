import { expect, test } from 'vitest'
import { currentItem, currentSetting, SETTINGS, SETTINGS_MENU } from './menu'

test('every screen of the settings menu belongs to Instellingen and to itself', () => {
  for (const { path } of SETTINGS_MENU.flatMap((group) => group.items)) {
    expect(currentItem(path)).toBe(SETTINGS)
    expect(currentSetting(path)).toBe(path)
  }
})

test('a screen below an item, or with a query, belongs to that item', () => {
  expect(currentSetting('/gebruikers/toevoegen')).toBe('/gebruikers')
  expect(currentSetting('/gebruikers?zoek=jan&page=2')).toBe('/gebruikers')
  expect(currentSetting('/instellingen/microsoft?x=1')).toBe('/instellingen/microsoft')
  expect(currentSetting('/dashboard')).toBeUndefined()
})
