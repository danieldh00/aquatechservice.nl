import { askConfirm } from './components/ui/ask-confirm'

let isOpen = false

/** Says that the session ended, on the screen that still has what was typed. */
export async function tellSignedOut(): Promise<void> {
  if (isOpen) return
  isOpen = true
  const login = await askConfirm({
    title: 'Je bent uitgelogd',
    text: 'Wat je hebt ingevuld, staat nog op dit scherm. Log in op een nieuw tabblad, kom hier terug en sla dan op.',
    confirm: 'Inloggen op een nieuw tabblad',
    cancel: 'Sluiten',
  })
  isOpen = false
  if (login) window.open('/login', '_blank', 'noopener')
}
