import { afterEach, beforeEach, expect, test, vi } from 'vitest'
import { createApp } from 'vue'
import type { App } from 'vue'
import { useUnsavedGuard } from './unsaved'

let app: App
let isDirty = false
let status = 204
const asked = vi.fn(() => Promise.resolve({ status }))
beforeEach(() => {
  isDirty = false
  status = 204
  vi.useFakeTimers()
  vi.stubGlobal('fetch', asked)
  // Not in jsdom.
  HTMLDialogElement.prototype.showModal = function () {
    this.open = true
  }
  HTMLDialogElement.prototype.close = function () {
    this.open = false
  }
  app = createApp({
    setup() {
      useUnsavedGuard(() => isDirty)
      return () => null
    },
  })
  app.mount(document.createElement('div'))
})
afterEach(() => {
  app.unmount()
  asked.mockClear()
  document.body.replaceChildren()
  vi.useRealTimers()
  vi.unstubAllGlobals()
})

const HOUR = 60 * 60_000
const dialogs = () => document.querySelectorAll('dialog')

test('the session goes on while there is something that is not saved, and only then', async () => {
  await vi.advanceTimersByTimeAsync(2 * HOUR)
  expect(asked).not.toHaveBeenCalled()
  isDirty = true
  await vi.advanceTimersByTimeAsync(2 * HOUR)
  expect(asked).toHaveBeenCalledTimes(12)
  expect(asked).toHaveBeenLastCalledWith('/sessie', { headers: { Accept: 'application/json' } })
  expect(dialogs()).toHaveLength(0)
  app.unmount()
  await vi.advanceTimersByTimeAsync(2 * HOUR)
  expect(asked).toHaveBeenCalledTimes(12)
})

test('a session that ended is told once, with the text still on the screen', async () => {
  isDirty = true
  status = 401
  await vi.advanceTimersByTimeAsync(HOUR)
  expect(dialogs()).toHaveLength(1)
  expect(dialogs()[0]?.textContent).toContain('Je bent uitgelogd')

  const open = vi.fn()
  vi.stubGlobal('open', open)
  const buttons = [...document.querySelectorAll('button')]
  buttons.find((button) => button.textContent.includes('Inloggen'))?.click()
  await vi.advanceTimersByTimeAsync(0)
  expect(open).toHaveBeenCalledWith('/login', '_blank', 'noopener')
  expect(dialogs()).toHaveLength(0)
})
