/** One sent form of the old CMS, as the server takes it. */
export interface OldRequest {
  old_id: number
  first_name: string
  last_name: string
  email: string
  phone: string
  address: string
  message: string
  photo: File | null
  /** When it was sent (ISO). The old CMS only had the time of a photo; '' is unknown. */
  sent_at: string
}

const WRONG_FILE = 'Dit is niet het bestand met de inzendingen van het oude CMS.'

function isRecord(value: unknown): value is Record<string, unknown> {
  return typeof value === 'object' && value !== null
}

function text(from: Record<string, unknown>, name: string): string {
  const value = from[name]
  if (typeof value !== 'string') throw new Error(WRONG_FILE)
  return value
}

function photoOf(value: unknown): File | null {
  if (value === null) return null
  if (!isRecord(value)) throw new Error(WRONG_FILE)
  const [, type, data] =
    /^data:(image\/(?:jpeg|png|webp|gif));base64,([\w+/=]+)$/.exec(text(value, 'data')) ?? []
  if (type === undefined || data === undefined)
    throw new Error('Een foto in het bestand is beschadigd.')
  const bytes = Uint8Array.from(atob(data), (letter) => letter.charCodeAt(0))
  if (bytes.length !== value.bytes) throw new Error('Een foto in het bestand is niet compleet.')
  return new File([bytes], `foto.${type.slice('image/'.length)}`, { type })
}

/**
 * Reads the file with the requests of the old CMS. It is a page with the data in a script element; a parsed document
 * runs and loads nothing, and only the data in that element is used.
 */
export function readOldRequests(html: string): OldRequest[] {
  const data = new DOMParser().parseFromString(html, 'text/html').getElementById('inzendingen')
  let content: unknown
  try {
    content = JSON.parse(data?.textContent ?? '')
  } catch {
    throw new Error(WRONG_FILE)
  }
  if (!isRecord(content) || content.versie !== 1 || !Array.isArray(content.inzendingen))
    throw new Error(WRONG_FILE)
  const items: unknown[] = content.inzendingen
  if (items.length !== content.aantal)
    throw new Error('Het bestand is niet compleet: het aantal inzendingen klopt niet.')

  return items.map((item) => {
    if (!isRecord(item) || typeof item.id !== 'number') throw new Error(WRONG_FILE)
    return {
      old_id: item.id,
      first_name: text(item, 'voornaam'),
      last_name: text(item, 'achternaam'),
      email: text(item, 'email'),
      phone: text(item, 'telefoon'),
      address: text(item, 'adres'),
      message: text(item, 'bericht'),
      photo: photoOf(item.foto),
      sent_at: isRecord(item.foto) ? text(item.foto, 'gewijzigd') : '',
    }
  })
}
