import { smallPhoto } from '../../site/shrink-photo'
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

/** What the editor of a text can choose from, and where a new image goes. */
export const fetchImages = (): Promise<{ images: string[]; uploadPath: string }> =>
  call('/project/cms/images/lijst') as Promise<{ images: string[]; uploadPath: string }>

/** Uploads an image; gives its path inside /storage/. */
export async function uploadImage(path: string, file: File): Promise<string> {
  const data = new FormData()
  data.append('photo', await smallPhoto(file, true))
  return ((await call(path, data)) as { path: string }).path
}

/** Makes a photo of the site lighter in this browser, and shows that one everywhere. */
export async function lightenPhoto(
  path: string,
  photo: { path: string; url: string },
): Promise<void> {
  const answer = await fetch(photo.url).catch(() => null)
  if (answer?.ok !== true) throw new ApiError('De foto kon niet worden opgehaald.')
  const blob = await answer.blob()
  const file = new File([blob], 'foto', { type: blob.type })
  const small = await smallPhoto(file, true)
  if (small === file) throw new ApiError('Deze foto kan niet lichter.')
  if (small.type !== 'image/webp')
    throw new ApiError('Deze browser kan geen WebP maken. Gebruik Chrome, Edge of Firefox.')
  const data = new FormData()
  data.append('path', photo.path)
  data.append('photo', small, 'foto.webp')
  await call(path, data)
}
