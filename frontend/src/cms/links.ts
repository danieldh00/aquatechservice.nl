import type { Link } from '../site/model'

/** Links as they are stored: one per line, "text | address" (CompanyDetails::links). */
export function readLinks(lines: string): Link[] {
  return lines
    .split('\n')
    .filter((line) => line.trim() !== '')
    .map((line) => {
      const [label = '', ...path] = line.split('|')
      return { label: label.trim(), path: path.join('|').trim() }
    })
}

/** A row that is still empty is left out; one that is half filled in stays, so that the server can say so. */
export function writeLinks(links: Link[]): string {
  return links
    .map(({ label, path }) => ({ label: label.replaceAll('|', ' ').trim(), path: path.trim() }))
    .filter(({ label, path }) => label !== '' || path !== '')
    .map(({ label, path }) => `${label} | ${path}`)
    .join('\n')
}
