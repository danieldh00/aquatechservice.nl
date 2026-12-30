import { onBeforeUnmount, onMounted } from 'vue'
import { router } from '@inertiajs/vue3'
import { askConfirm } from './components/ui/ask-confirm'
import { tellSignedOut } from './signed-out'

const KEEP_ALIVE_MS = 10 * 60_000

/**
 * Asks before the user leaves the screen while `dirty` says there is something that is not saved. As long as there is, the session
 * goes on: typing is no request, so the server would sign the user out. Not without it, or an open screen is a session without end.
 */
export function useUnsavedGuard(dirty: () => boolean): void {
  let leaving = false
  const stopVisit = router.on('before', (event) => {
    const { visit } = event.detail
    // A visit for only some of the data stays on this screen.
    if (leaving || visit.method !== 'get' || visit.prefetch || visit.only.length > 0) return
    if (!dirty()) return
    event.preventDefault()
    void askConfirm({
      title: 'Niet opgeslagen',
      text: 'Je wijzigingen zijn nog niet opgeslagen. Wil je toch weg?',
      confirm: 'Weggaan zonder opslaan',
      cancel: 'Blijven',
      danger: true,
    }).then((confirmed) => {
      if (!confirmed) return
      leaving = true
      router.visit(visit.url.href)
    })
  })
  const onUnload = (event: BeforeUnloadEvent): void => {
    if (dirty()) event.preventDefault()
  }
  const keepAlive = async (): Promise<void> => {
    if (!dirty()) return
    try {
      const { status } = await fetch('/sessie', { headers: { Accept: 'application/json' } })
      if (status === 401) await tellSignedOut()
    } catch {
      // No connection now; the next time is soon enough.
    }
  }
  let timer: ReturnType<typeof setInterval> | undefined
  onMounted(() => {
    window.addEventListener('beforeunload', onUnload)
    timer = setInterval(() => void keepAlive(), KEEP_ALIVE_MS)
  })
  onBeforeUnmount(() => {
    stopVisit()
    clearInterval(timer)
    window.removeEventListener('beforeunload', onUnload)
  })
}
