import { afterEach, expect, it, vi } from 'vitest'
import { sendForm } from './send-form'

const noFormData = vi.fn()
vi.stubGlobal('FormData', noFormData)
const form = { action: '/contact/vraag/indienen' } as HTMLFormElement
const answer = (status: number, body: string): void => {
  vi.stubGlobal('fetch', () => Promise.resolve(new Response(body, { status })))
}
afterEach(() => {
  vi.unstubAllGlobals()
  vi.stubGlobal('FormData', noFormData)
})

it('gives the next address, or the first message per field', async () => {
  answer(200, '{"redirect":"/bedankt"}')
  expect(await sendForm(form)).toEqual({ redirect: '/bedankt' })
  answer(422, '{"errors":{"email":["Eerste","Tweede"]}}')
  expect(await sendForm(form)).toEqual({ errors: { email: 'Eerste' } })
})

it('always has a message when it fails', async () => {
  for (const [status, body] of [
    [500, '<html>'],
    [413, '{}'],
  ] as const) {
    answer(status, body)
    expect(await sendForm(form)).toHaveProperty('errors.form')
  }
})
