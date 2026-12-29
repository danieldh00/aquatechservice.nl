import { h, render } from 'vue'

import UiButton from './UiButton.vue'
import UiDialog from './UiDialog.vue'

interface Question {
  title: string
  text: string
  /** Text of the button that goes on. */
  confirm: string
  /** Text of the other button; "Annuleren" when left out. */
  cancel?: string
  danger?: boolean
}

/**
 * Shows a question in the app's own dialog. Leaving the screen with the back button, or a close by the browser itself
 * (a second Escape in a row), counts as the cancel button.
 */
function ask(question: Question, finished: (confirmed: boolean) => void): void {
  const host = document.createElement('div')
  document.body.append(host)
  const finish = (confirmed: boolean): void => {
    window.removeEventListener('popstate', cancel)
    render(null, host)
    host.remove()
    finished(confirmed)
  }
  const cancel = (): void => {
    finish(false)
  }
  const confirm = (): void => {
    finish(true)
  }
  window.addEventListener('popstate', cancel)
  render(
    h(
      UiDialog,
      { open: true, title: question.title, 'onUpdate:open': cancel },
      {
        default: () => h('p', question.text),
        actions: () => [
          h(UiButton, { autofocus: true, onClick: cancel }, () => question.cancel ?? 'Annuleren'),
          h(
            UiButton,
            { variant: question.danger ? 'danger' : 'primary', onClick: confirm },
            () => question.confirm,
          ),
        ],
      },
    ),
    host,
  )
}

/**
 * Asks a yes/no question in the app's own dialog, in place of the browser's `confirm`. Resolves
 * true for the confirm button and false for the cancel button.
 */
export function askConfirm(question: Question): Promise<boolean> {
  return new Promise((resolve) => {
    ask(question, resolve)
  })
}

/** Asks before something goes to the archive. */
export function askArchive(what: string): Promise<boolean> {
  return askConfirm({
    title: `${what} verwijderen`,
    text: 'Dit gaat naar het archief. Daar kun je het terugzetten of definitief verwijderen.',
    confirm: 'Verwijderen',
    danger: true,
  })
}

/** Asks before something is deleted for good. */
export function askDelete(
  what: string,
  text = 'Weet je het zeker?',
  verb = 'verwijderen',
): Promise<boolean> {
  return askConfirm({
    title: `${what} ${verb}`,
    text: `${text} Dit is niet terug te draaien.`,
    confirm: 'Verwijderen',
    danger: true,
  })
}

/** Asks before drafts of pages go online. */
export function askOnline(what: string): Promise<boolean> {
  return askConfirm({
    title: `${what} online zetten`,
    text: 'Bezoekers en Google zien dit meteen. Het webadres ligt daarna vast.',
    confirm: 'Online zetten',
  })
}
