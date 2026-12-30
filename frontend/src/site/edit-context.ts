import { inject, type InjectionKey } from 'vue'

type Marks = Record<string, string>

/**
 * How the page builder of the admin (src/cms/builder/) finds the texts and pictures of a block on the page. The site itself
 * never provides this, so for visitors the components draw exactly what they always did.
 */
export interface EditContext {
  /** False for the example in the page builder: the page as a visitor sees it. */
  on: boolean
  text: (path: string, placeholder: string) => Marks
  rich: (path: string) => Marks
  picture: (path: string) => Marks
}

export const EDIT_KEY: InjectionKey<EditContext> = Symbol('page-builder')

const none = (): Marks => ({})

/** `inFrame`: drawn in the frame of the page builder, where the libraries that change the page stay out. */
export function useEdit(): EditContext & { inFrame: boolean } {
  const context = inject(EDIT_KEY, null)
  if (context === null) return { on: false, inFrame: false, text: none, rich: none, picture: none }
  return context.on
    ? { ...context, inFrame: true }
    : { on: false, inFrame: true, text: none, rich: none, picture: none }
}
