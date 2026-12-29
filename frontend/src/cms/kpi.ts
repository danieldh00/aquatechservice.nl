import type { KpiBar, KpiSummary } from './model'
import { count } from './search'

const percent = new Intl.NumberFormat('nl-NL', { style: 'percent', maximumFractionDigits: 1 })

/** 7 dagen, 4 weken, 13 weken. */
export const periodName = (days: number): string =>
  days <= 7 ? `${String(days)} dagen` : `${String(days / 7)} weken`

export const rate = (value: number | null): string => (value === null ? '–' : percent.format(value))

/** The top of the axis: the first round number that fits and has a whole number halfway. */
export function axisTop(values: (number | null)[]): number {
  const most = Math.max(2, ...values.map((value) => value ?? 0))
  const power = 10 ** Math.floor(Math.log10(most))
  return (
    [1, 2, 4, 6, 8, 10].map((step) => step * power).find((top) => top >= most && top % 2 === 0) ??
    10 * power
  )
}

/** The path of a page as a person would call it; '' stands for every address outside the sitemap. */
export const pageName = (path: string): string =>
  path === '' ? 'Overige adressen' : path === '/' ? 'Homepage' : path

/** 1:05 */
export const minutes = (seconds: number | null): string =>
  seconds === null
    ? '–'
    : `${String(Math.floor(seconds / 60))}:${String(seconds % 60).padStart(2, '0')}`

export const barName = (bar: KpiBar): string =>
  bar.from === bar.until ? bar.from : `${bar.from} t/m ${bar.until}`

export interface Tile {
  label: string
  value: string
  hint: string
  path?: string
}

/** The figures at the top. Without a full period before it, a tile says since when it counts instead of comparing. */
export function kpiTiles(kpis: KpiSummary): Record<'requests' | 'visits' | 'views' | 'rate', Tile> {
  const { now, before, since } = kpis
  const than = `in de ${periodName(kpis.days)} ervoor`
  const start = since === null ? 'Nog niets geteld' : `Geteld sinds ${since}`
  const visits = (value: string) => (before.hasVisits ? `${value} ${than}` : start)
  const known = (value: number) => (since === null ? '–' : count(value))
  return {
    requests: {
      label: 'Nieuwe aanvragen',
      value: count(now.requests),
      hint: before.hasRequests
        ? `${count(before.requests)} ${than}`
        : 'Nog geen eerdere periode om mee te vergelijken',
    },
    visits: { label: 'Bezoeken', value: known(now.visits), hint: visits(count(before.visits)) },
    views: {
      label: 'Bekeken pagina’s',
      value: known(now.views),
      hint: visits(count(before.views)),
    },
    rate: { label: 'Aanvragen per bezoek', value: rate(now.rate), hint: visits(rate(before.rate)) },
  }
}
