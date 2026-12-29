/**
 * Cloudflare Turnstile: shows the server that a person sends the form (App\\Domains\\Contact\\Turnstile). Off without the tag in
 * the head (`app.blade.php`). Most visitors never see it; Cloudflare only shows a box to tick when it is not sure.
 */
interface Api {
  render: (place: HTMLElement, options: Record<string, unknown>) => string | undefined
  reset: (widget: string) => void
  remove: (widget: string) => void
}

const SCRIPT = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit'
/** How long sending waits for Cloudflare, in milliseconds. Without an answer the server decides. */
const WAIT = 10_000

let loading: Promise<Api | undefined> | undefined

const api = () => (window as typeof window & { turnstile?: Api }).turnstile

function load(): Promise<Api | undefined> {
  loading ??= new Promise((resolve) => {
    const script = document.createElement('script')
    script.async = true
    script.src = SCRIPT
    script.onload = () => {
      resolve(api())
    }
    script.onerror = () => {
      // The next form tries again.
      loading = undefined
      resolve(undefined)
    }
    document.head.append(script)
  })
  return loading
}

/** One form. `start` when somebody begins to fill it in, so that nothing goes to Cloudflare for who only looks at the page. */
export function createTurnstile() {
  let started = false
  let stopped = false
  let widget: string | undefined
  let token = ''
  let ready: (() => void)[] = []

  function settle(value: string): void {
    token = value
    for (const go of ready) go()
    ready = []
  }

  return {
    async start(place: HTMLElement): Promise<void> {
      const key = document.querySelector<HTMLMetaElement>('meta[name="turnstile"]')?.content ?? ''
      if (started || key === '') return
      started = true
      const turnstile = await load()
      if (stopped) return
      widget = turnstile?.render(place, {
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
      })
      if (widget === undefined) settle('')
    },
    /** The token, or '' when it is off or when there is none in time. */
    async token(): Promise<string> {
      if (started && token === '') {
        await new Promise<void>((resolve) => {
          ready.push(resolve)
          setTimeout(resolve, WAIT)
        })
      }
      return token
    },
    /** A token counts once, so another attempt needs a new one. */
    again(): void {
      token = ''
      if (widget !== undefined) api()?.reset(widget)
    },
    stop(): void {
      stopped = true
      if (widget !== undefined) api()?.remove(widget)
    },
  }
}
