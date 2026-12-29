import { expect, it } from 'vitest'
import { readOldRequests } from './contact-import'

const PHOTO = {
  bestand: 'tuin.png',
  type: 'image/png',
  bytes: 3,
  gewijzigd: '2026-02-06T12:59:56.000Z',
  data: 'data:image/png;base64,AQID',
}
const ITEM = {
  id: 5,
  voornaam: 'Jan',
  achternaam: 'Voorbeeld',
  email: 'jan@example.com',
  telefoon: '',
  adres: '',
  bericht: 'Regel 1\n</script><b>Regel 2</b>',
  foto: null as unknown,
}

function page(items: unknown[], count = items.length): string {
  const data = JSON.stringify({ versie: 1, aantal: count, inzendingen: items })
  return `<!DOCTYPE html><p>Inzendingen</p><script type="application/json" id="inzendingen">${data.replaceAll('<', '\\u003c')}</script>`
}

it('reads the requests and their photos', () => {
  const [first, second] = readOldRequests(page([ITEM, { ...ITEM, id: 9, foto: PHOTO }]))
  expect(first).toMatchObject({ old_id: 5, message: ITEM.bericht, photo: null, sent_at: '' })
  expect(second).toMatchObject({ old_id: 9, sent_at: PHOTO.gewijzigd })
  expect([second?.photo?.name, second?.photo?.type, second?.photo?.size]).toEqual([
    'foto.png',
    'image/png',
    3,
  ])
})

it('refuses another or a damaged file', () => {
  expect(() => readOldRequests('<p>Iets anders</p>')).toThrow('niet het bestand')
  expect(() => readOldRequests(page([{ id: 5 }]))).toThrow('niet het bestand')
  expect(() => readOldRequests(page([ITEM], 2))).toThrow('niet compleet')
  expect(() => readOldRequests(page([{ ...ITEM, foto: { ...PHOTO, bytes: 4 } }]))).toThrow(
    'niet compleet',
  )
  const script = { ...PHOTO, data: 'data:text/html;base64,AQID' }
  expect(() => readOldRequests(page([{ ...ITEM, foto: script }]))).toThrow('beschadigd')
})
