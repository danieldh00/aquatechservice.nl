import type { SeoFinding, SeoLevel } from './model'

/** How sure a tip is. */
export const LEVELS: Record<SeoLevel, { label: string; hint: string }> = {
  error: { label: 'Fout', hint: 'Dit werkt niet.' },
  advice: { label: 'Advies van Google', hint: 'Google raadt dit aan in zijn documentatie.' },
  rule: { label: 'Vuistregel', hint: 'Google noemt hier geen grens; deze is van ons.' },
}

/** The findings of one check together, in the order they come in. */
export function byCheck(tips: SeoFinding[]): [SeoFinding, ...SeoFinding[]][] {
  const groups = new Map<string, [SeoFinding, ...SeoFinding[]]>()
  for (const tip of tips) {
    const group = groups.get(tip.check)
    if (group) group.push(tip)
    else groups.set(tip.check, [tip])
  }
  return [...groups.values()]
}

const escaped = (text: string): string =>
  text.replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;')

/** A proposal of AI as HTML for the text editor. It is plain text, so nothing in it can become a tag. */
export function textHtml(heading: string, paragraphs: string[]): string {
  return [
    ...(heading === '' ? [] : [`<h2>${escaped(heading)}</h2>`]),
    ...paragraphs.map((paragraph) => `<p>${escaped(paragraph)}</p>`),
  ].join('')
}
