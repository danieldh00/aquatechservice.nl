import { afterEach, beforeEach, expect, it, vi } from 'vitest'

type Options = Record<string, (value?: string) => void>

let options: Options
let script: { onload: () => void; onerror: () => void; src: string } | undefined
const reset = vi.fn()
const remove = vi.fn()
const render = vi.fn((_place: unknown, given: Options) => {
  options = given
  return 'widget'
})
const place = {} as HTMLElement

beforeEach(() => {
  vi.resetModules()
  vi.clearAllMocks()
  vi.useFakeTimers()
  script = undefined
  vi.stubGlobal('window', { turnstile: { render, reset, remove } })
  vi.stubGlobal('document', {
    createElement: () =>
      (script = { onload: vi.fn(), onerror: vi.fn(), src: '', remove: vi.fn() } as never),
    head: { append: vi.fn() },
  })
})
afterEach(() => {
  vi.useRealTimers()
  vi.unstubAllGlobals()
})

const create = async (onAsk?: (visible: boolean) => void) =>
  (await import('./turnstile')).createTurnstile(onAsk)

it('loads nothing and waits for nothing without a key', async () => {
  const turnstile = await create()
  await turnstile.start(place, '')
  expect(await turnstile.token()).toBe('')
  expect(script).toBeUndefined()
})

it('gives a token, and a new one for another attempt', async () => {
  const turnstile = await create()
  const started = turnstile.start(place, 'key')
  const token = turnstile.token()
  script?.onload()
  await started
  options.callback?.('first')
  expect(await token).toBe('first')
  turnstile.again()
  expect(reset).toHaveBeenCalledWith('widget')
  const second = turnstile.token()
  options.callback?.('second')
  expect(await second).toBe('second')
  options['expired-callback']?.()
  turnstile.stop()
  expect(remove).toHaveBeenCalledWith('widget')
})

it('does not hold up the form when Cloudflare cannot be loaded, and tries again', async () => {
  const turnstile = await create()
  const started = turnstile.start(place, 'key')
  script?.onerror()
  await started
  expect(await turnstile.token()).toBe('')
  const again = turnstile.start(place, 'key')
  script?.onload()
  await again
  options.callback?.('later')
  expect(await turnstile.token()).toBe('later')
})

it('does not hold up the form when Cloudflare refuses the key', async () => {
  render.mockImplementationOnce(() => {
    throw new Error('Invalid sitekey')
  })
  const turnstile = await create()
  const started = turnstile.start(place, 'key')
  script?.onload()
  await started
  expect(await turnstile.token()).toBe('')
})

it('stops waiting after ten seconds, but gives the visitor time to tick a box', async () => {
  const onAsk = vi.fn()
  const turnstile = await create(onAsk)
  const started = turnstile.start(place, 'key')
  script?.onload()
  await started
  const none = turnstile.token()
  await vi.advanceTimersByTimeAsync(10_000)
  expect(await none).toBe('')
  // Still busy: a new attempt goes on with the same question.
  turnstile.again()
  expect(reset).not.toHaveBeenCalled()

  options['before-interactive-callback']?.()
  expect(onAsk).toHaveBeenLastCalledWith(true)
  const ticked = turnstile.token()
  await vi.advanceTimersByTimeAsync(30_000)
  options.callback?.('ticked')
  expect(await ticked).toBe('ticked')
  expect(onAsk).toHaveBeenLastCalledWith(false)
})
