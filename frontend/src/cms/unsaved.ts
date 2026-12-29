import { onBeforeUnmount, onMounted } from 'vue'
import { router } from '@inertiajs/vue3'
import { askConfirm } from './components/ui/ask-confirm'

/** Asks before the user leaves the screen while `dirty` says there is something that is not saved. */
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
  onMounted(() => {
    window.addEventListener('beforeunload', onUnload)
  })
  onBeforeUnmount(() => {
    stopVisit()
    window.removeEventListener('beforeunload', onUnload)
  })
}
