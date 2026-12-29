import type { LayoutState, Loose } from './model'

/** An answer other than what was asked for, with a text for the user. */
export class ApiError extends Error {
  constructor(
    message: string,
    readonly code = '',
  ) {
    super(message)
  }
}

function token(): string {
  const cookie = document.cookie.split('; ').find((part) => part.startsWith('XSRF-TOKEN='))
  return decodeURIComponent(cookie?.slice('XSRF-TOKEN='.length) ?? '')
}

async function call(path: string, body?: Loose | FormData): Promise<unknown> {
  let response: Response
  try {
    const isForm = body instanceof FormData
    response = await fetch(path, {
      method: body === undefined ? 'GET' : 'POST',
      headers: {
        Accept: 'application/json',
        'X-XSRF-TOKEN': token(),
        ...(body === undefined || isForm ? {} : { 'Content-Type': 'application/json' }),
      },
      body: body === undefined ? undefined : isForm ? body : JSON.stringify(body),
    })
  } catch {
    throw new ApiError('Geen verbinding. Je wijzigingen staan nog op dit scherm.')
  }
  const isJson = response.headers.get('Content-Type')?.includes('json') === true
  if (response.status === 413 && !isJson) throw new ApiError('Dit is te groot om op te slaan.')
  if (response.status === 429) throw new ApiError('Even te veel tegelijk. Wacht een minuut.')
  // An ended session sends the browser to another page.
  if (response.redirected || response.status === 401 || response.status === 419)
    throw new ApiError('Je sessie is verlopen. Log in op een ander tabblad en probeer het opnieuw.')
  if (!isJson) throw new ApiError('Er ging iets mis op de server. Probeer het nog eens.')
  const answer = (await response.json()) as Loose
  if (response.ok) return answer
  throw new ApiError(
    typeof answer.message === 'string' && answer.message !== '' && response.status < 500
      ? answer.message
      : 'Er ging iets mis op de server. Probeer het nog eens.',
    typeof answer.code === 'string' ? answer.code : '',
  )
}

export const fetchState = (path: string): Promise<LayoutState> =>
  call(`${path}/stand`) as Promise<LayoutState>

/** `seen` undefined goes over any version of somebody else. */
export const saveDraft = (
  path: string,
  blocks: Loose[],
  seen: number | null | undefined,
): Promise<LayoutState> => call(`${path}/concept`, { blocks, seen }) as Promise<LayoutState>

export const ACTIONS = {
  publish: 'publiceren',
  discard: 'weggooien',
  revert: 'terugzetten',
  off: 'uitzetten',
} as const
export type Action = keyof typeof ACTIONS

export const runAction = (
  path: string,
  action: Action,
  seen: number | null,
): Promise<LayoutState> => call(`${path}/${ACTIONS[action]}`, { seen }) as Promise<LayoutState>

/** Longest side of an uploaded photo, in pixels: sharp on a wide screen. */
const MAX_SIDE = 2000

/** A large photo made smaller. Only a JPEG: a PNG or WebP can be a logo with a transparent background. */
async function shrunk(file: File): Promise<Blob> {
  if (file.type !== 'image/jpeg') return file
  try {
    const image = await createImageBitmap(file)
    const scale = Math.min(1, MAX_SIDE / Math.max(image.width, image.height))
    if (scale === 1) return file
    const canvas = document.createElement('canvas')
    canvas.width = Math.round(image.width * scale)
    canvas.height = Math.round(image.height * scale)
    canvas.getContext('2d')?.drawImage(image, 0, 0, canvas.width, canvas.height)
    const small = await new Promise<Blob | null>((resolve) => {
      canvas.toBlob(resolve, 'image/jpeg', 0.85)
    })
    return small !== null && small.size < file.size ? small : file
  } catch {
    return file
  }
}

/** Uploads an image; gives its path inside /storage/. */
export async function uploadImage(path: string, file: File): Promise<string> {
  const data = new FormData()
  data.append('photo', await shrunk(file), file.name)
  return ((await call(path, data)) as { path: string }).path
}
