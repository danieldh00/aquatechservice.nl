/**
 * The document of the page in the page builder: an iframe without an address of its own (`srcdoc`), with the stylesheets of
 * the site. So the page gets the real screen width of a pc or phone, and the styles of the admin stay outside.
 */

/** The empty document; the page is drawn into its body (Teleport). `marks` are the styles of the editor itself. */
export function frameDocument(styles: readonly string[], marks: string): string {
  const links = styles
    .map(
      (url) =>
        `<link rel="stylesheet" href="${url.replace(/&/g, '&amp;').replace(/"/g, '&quot;')}">`,
    )
    .join('')
  return `<!doctype html><html lang="nl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>De pagina</title>${links}<style>${marks}</style></head><body></body></html>`
}

/** The screens the page can be shown on: name and width in pixels. */
export const DEVICES = {
  pc: ['Pc', 1400],
  tablet: ['Tablet', 820],
  phone: ['Telefoon', 390],
} as const
export type Device = keyof typeof DEVICES

/** The text of an editable element, with a line break for every <br> when it may have more than one line. */
export function textOf(element: Element, long: boolean): string {
  const parts: string[] = []
  const walk = (node: Node): void => {
    if (node.nodeType === Node.TEXT_NODE) parts.push(node.nodeValue ?? '')
    else if (node.nodeName === 'BR') parts.push('\n')
    else node.childNodes.forEach(walk)
  }
  element.childNodes.forEach(walk)
  const text = parts.join('').replace(/\u00a0/g, ' ')
  // The templates have line breaks around a text, which a browser does not show.
  return long ? text.replace(/\n$/, '') : text.replace(/\s+/g, ' ').trim()
}

export interface Box {
  left: number
  top: number
  width: number
  height: number
}

/** Where an element stands in its document. */
export function boxOf(element: Element): Box {
  const rect = element.getBoundingClientRect()
  const view = element.ownerDocument.defaultView
  return {
    left: rect.left + (view?.scrollX ?? 0),
    top: rect.top + (view?.scrollY ?? 0),
    width: rect.width,
    height: rect.height,
  }
}

/** The place between the blocks for a height on the page: above the first block whose middle is lower. */
export function placeAt(boxes: readonly Box[], y: number): number {
  const place = boxes.findIndex((box) => y < box.top + box.height / 2)
  return place < 0 ? boxes.length : place
}
