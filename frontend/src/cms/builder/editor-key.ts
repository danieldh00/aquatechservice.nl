import type { InjectionKey, Ref } from 'vue'

/** What every part of the page builder needs from the screen around it. */
export interface EditorContext {
  /** Paths inside /storage/, newest first. */
  images: Ref<string[]>
  uploadPath: string
  /** Shows an error in the bar of the editor. */
  fail: (message: string) => void
  /** Pages of the site, for a link. */
  linkChoices: { path: string; label: string }[]
}

export const EDITOR_KEY: InjectionKey<EditorContext> = Symbol('page-builder-editor')
