/**
 * Cloudflare Turnstile: shows the server that a person sends the form (App\Domains\Contact\Turnstile). Most visitors never see
 * it; Cloudflare only shows a box to tick when it is not sure. It is protection, not measuring, so it does not wait for the
 * cookie notice.
 */
interface Api {
  render: (place: HTMLElement, options: Record<string, unknown>) => string | undefined
  reset: (widget: string) => void
  remove: (widget: string) => void
}

const SCRIPT = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit'
/** How long sending waits for Cloudflare, in milliseconds. Without an answer the server decides. */
const WAIT = 10_000
/** The same when the visitor has a box to tick. */
const WAIT_FOR_VISITOR = 60_000

let loading: Promise<Api | undefined> | undefined

const api = () => (window as typeof window & { turnstile?: Api }).turnstile

/** The key in the head of the page (`app.blade.php`); '' when Turnstile is off. */
export const siteKey = () =>
  document.querySelector<HTMLMetaElement>('meta[name="turnstile"]')?.content ?? ''

function load(): Promise<Api | undefined> {
  loading ??= new Promise((resolve) => {
    const script = document.createElement('script')
    script.async = true
    script.src = SCRIPT
    script.onload = () => {
      resolve(api())
    }
    script.onerror = () => {
      // The next attempt loads it again.
      loading = undefined
      script.remove()
      resolve(undefined)
    }
    document.head.append(script)
  })
  return loading
}

/**
 * One form. Call `start` when somebody begins to fill it in, so that nothing goes to Cloudflare for who only looks at the page.
 * `onAsk` hears whether there is a box to tick.
 */
export function createTurnstile(onAsk: (visible: boolean) => void = () => undefined) {
  let started = false
  let stopped = false
  let asking = false
  let widget: string | undefined
  let token = ''
  let waiting: (() => void)[] = []

  function settle(value: string): void {
    token = value
    ask(false)
    for (const go of waiting) go()
    waiting = []
  }

  function ask(visible: boolean): void {
    asking = visible
    onAsk(visible)
  }

  function render(turnstile: Api | undefined, place: HTMLElement, key: string): string | undefined {
    try {
      return turnstile?.render(place, {
        sitekey: key,
        action: 'contact',
        appearance: 'interaction-only',
        language: 'nl',
        size: 'flexible',
        theme: 'light',
        'response-field': false,
        callback: settle,
        'expired-callback': () => {
          token = ''
        },
        'before-interactive-callback': () => {
          ask(true)
        },
        'after-interactive-callback': () => {
          ask(false)
        },
      })
    } catch {
      // Cloudflare throws on a key that it does not know.
      return undefined
    }
  }

  /** Resolves with the token, or after the time that is left for it. */
  function wait(): Promise<void> {
    return new Promise((resolve) => {
      waiting.push(resolve)
      setTimeout(() => {
        if (asking) setTimeout(resolve, WAIT_FOR_VISITOR)
        else resolve()
      }, WAIT)
    })
  }

  return {
    async start(place: HTMLElement, key: string): Promise<void> {
      if (started || key === '') return
      started = true
      const turnstile = await load()
      if (stopped) return
      widget = render(turnstile, place, key)
      if (widget === undefined) {
        // Sending does not wait for it, and tries it again.
        started = false
        settle('')
      }
    },
    /** The token, or '' when it is off or when there is none in time. */
    async token(): Promise<string> {
      if (started && token === '') await wait()
      return token
    },
    /** A token counts once, so another attempt needs a new one. Without a token Cloudflare is still busy. */
    again(): void {
      if (token !== '' && widget !== undefined) api()?.reset(widget)
      token = ''
    },
    stop(): void {
      stopped = true
      if (widget !== undefined) api()?.remove(widget)
      widget = undefined
    },
  }
}
