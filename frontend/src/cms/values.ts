import { nextTick } from 'vue'
import type { FormField } from './model'

/** The start values of a form. An image starts empty: without a new file the one that is there stays. */
export function valuesOf(fields: FormField[]): Record<string, string | File | null> {
  return Object.fromEntries(
    fields.map((field) => [field.name, field.type === 'image' ? null : (field.value ?? '')]),
  )
}

/** Opens the cards with an error in them and scrolls to the first one. */
export function showFirstError(): void {
  void nextTick(() => {
    document.querySelectorAll('details:has([role="alert"])').forEach((card) => {
      card.setAttribute('open', '')
    })
    document.querySelector('form [role="alert"]')?.scrollIntoView({ block: 'center' })
  })
}
