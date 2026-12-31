import type { Row, SearchPage, SearchQuery, SearchRow } from './model'

const whole = new Intl.NumberFormat('nl-NL')
const oneDecimal = new Intl.NumberFormat('nl-NL', {
  minimumFractionDigits: 1,
  maximumFractionDigits: 1,
})
const percent = new Intl.NumberFormat('nl-NL', { style: 'percent', maximumFractionDigits: 1 })

export const count = (value: number): string => whole.format(value)
/** Position 0 is what Google gives when nobody saw the site. */
export const position = (value: number): string => (value > 0 ? oneDecimal.format(value) : '–')
export const clickRate = (clicks: number, impressions: number): string =>
  impressions > 0 ? percent.format(clicks / impressions) : '–'

/** Limits of our own: Google names none. */
const CHANCE = { from: 4, to: 20, impressions: 10, rows: 10 }

/** Searches where the site is shown often but stands just too low to be clicked. */
export function chances(queries: SearchQuery[]): SearchQuery[] {
  return queries
    .filter(
      (row) =>
        row.position >= CHANCE.from &&
        row.position <= CHANCE.to &&
        row.impressions >= CHANCE.impressions,
    )
    .sort((a, b) => b.impressions - a.impressions)
    .slice(0, CHANCE.rows)
}

/** The form of a page, opened to improve it for one search. */
export const improvePath = (editPath: string, search: string): string =>
  `${editPath}?${new URLSearchParams({ zoekopdracht: search }).toString()}`

export const searchFrom = (url: string): string =>
  new URLSearchParams(url.split('?')[1]).get('zoekopdracht') ?? ''

/** For DataTable: every search with the page that Google shows for it, and the way to improve that page. */
export function queryRows(rows: SearchQuery[], pages: SearchPage[]): Row[] {
  const known = new Map(pages.map((page) => [page.key, page]))
  return figureRows(rows).map((row, index) => {
    const page = known.get(rows[index]?.page ?? '')
    return {
      ...row,
      cells: { ...row.cells, page: page?.label ?? '–' },
      editPath: page ? improvePath(page.editPath, rows[index]?.name ?? '') : null,
    }
  })
}

/** For DataTable. A row of a page gets the name of that page and the way to its form. */
export function figureRows(rows: SearchRow[], pages: SearchPage[] = []): Row[] {
  const known = new Map(pages.map((page) => [page.key, page]))
  return rows.map((row, id) => ({
    id,
    cells: {
      name: known.get(row.name)?.label ?? row.name,
      clicks: count(row.clicks),
      impressions: count(row.impressions),
      rate: clickRate(row.clicks, row.impressions),
      position: position(row.position),
    },
    editPath: known.get(row.name)?.editPath ?? null,
    destroyPath: null,
  }))
}
