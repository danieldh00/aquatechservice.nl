import { expect, test } from 'vitest'
import { ALWAYS, HOURS, moment, stepStates, windowText } from './updates'

const steps = [{ step: 'check' }, { step: 'backup' }, { step: 'build' }, { step: 'start' }] as const

test('the steps before the current one are done, those after it open', () => {
  const states = (state: 'running' | 'done' | 'failed', step: 'check' | 'build' | 'start') =>
    stepStates([...steps], { state, step }).map((item) => item.state)

  expect(states('running', 'build')).toEqual(['done', 'done', 'running', 'open'])
  expect(states('failed', 'start')).toEqual(['done', 'done', 'done', 'failed'])
  expect(states('done', 'start')).toEqual(['done', 'done', 'done', 'done'])
  expect(states('done', 'check')).toEqual(['done', 'open', 'open', 'open'])
})

test('a time is shown in Dutch time', () => {
  expect(moment('2026-12-29T09:35:00Z')).toBe('29 december om 10:35')
  expect(moment('')).toBe('')
})

test('the time for updates in words', () => {
  expect(windowText(ALWAYS)).toBe('dag en nacht')
  expect(windowText('23-04')).toBe('tussen 23:00 en 04:00 uur')
  expect(HOURS).toHaveLength(24)
  expect(HOURS[2]).toEqual({ value: '02', label: '02:00' })
})
