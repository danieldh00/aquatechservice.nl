import type { UpdateRun, UpdateStep } from './model'

type StepState = 'done' | 'running' | 'failed' | 'open'

const formatter = new Intl.DateTimeFormat('nl-NL', {
  day: 'numeric',
  month: 'long',
  hour: '2-digit',
  minute: '2-digit',
  timeZone: 'Europe/Amsterdam',
})

/** A time of the server in words, for example "29 december om 10:35"; empty when it is not a time. */
export function moment(iso: string): string {
  const date = new Date(iso)
  return Number.isNaN(date.getTime()) ? '' : formatter.format(date)
}

/** When the site updates by itself (backend/app/Domains/Updates/UpdateWindow.php): 'altijd', or two hours such as '02-05'. */
export const ALWAYS = 'altijd'

export const HOURS = Array.from({ length: 24 }, (_, hour) => {
  const value = String(hour).padStart(2, '0')
  return { value, label: `${value}:00` }
})

/** The window in words, for example "tussen 02:00 en 05:00 uur". */
export function windowText(window: string): string {
  const [from = '', until] = window.split('-')
  return until === undefined ? 'dag en nacht' : `tussen ${from}:00 en ${until}:00 uur`
}

/** How far each step is. A run that found nothing new ends at its first step; the others then stay open. */
export function stepStates<Item extends { step: UpdateStep }>(
  steps: Item[],
  run: Pick<UpdateRun, 'state' | 'step'>,
): (Item & { state: StepState })[] {
  const at = steps.findIndex(({ step }) => step === run.step)
  return steps.map((item, index) => ({
    ...item,
    state: index < at ? 'done' : index > at ? 'open' : run.state,
  }))
}
