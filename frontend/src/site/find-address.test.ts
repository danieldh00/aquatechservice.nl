import { afterEach, expect, it, vi } from 'vitest'
import { findAddress } from './find-address'

const answer = (status: number, body: string): void => {
  vi.stubGlobal('fetch', () => Promise.resolve(new Response(body, { status })))
}
afterEach(() => vi.unstubAllGlobals())

it('gives the address, or the reason why there is none', async () => {
  answer(200, '{"address":"Dorpsstraat 1, 1234 AB Voorbeeld","message":null}')
  expect((await findAddress('1234AB', '1', '')).address).toBe('Dorpsstraat 1, 1234 AB Voorbeeld')
  answer(429, '{"address":null,"message":"Te vaak"}')
  expect(await findAddress('1234AB', '1', '')).toEqual({ address: null, message: 'Te vaak' })
})

it('always has a message when it fails', async () => {
  answer(500, '<html>')
  expect((await findAddress('1234AB', '1', '')).message).toContain('gewoon versturen')
})
