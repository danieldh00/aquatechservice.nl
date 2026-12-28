import type { DefineComponent } from 'vue'

const pages = import.meta.glob<{ default: DefineComponent }>('./pages/*.vue')

/** Loads the page component Laravel names. */
export async function resolvePage(name: string): Promise<DefineComponent> {
  const load = pages[`./pages/${name}.vue`]
  if (!load) throw new Error(`Unknown page ${name}`)
  return (await load()).default
}
