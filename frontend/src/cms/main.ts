import { createApp, h } from 'vue'
import type { DefineComponent } from 'vue'
import { createInertiaApp, router } from '@inertiajs/vue3'
import './styles/huisstijl.css'
import './styles/shell.css'
import './styles/base.css'
import CmsLayout from './components/CmsLayout.vue'
import { tellSignedOut } from './signed-out'

// The CMS: an app of its own next to the public site, with the look of the Aquatech project and without server rendering.
const pages = import.meta.glob<{ default: DefineComponent }>('./pages/*.vue')

// Saving after the session ended: the screen stays as it is.
router.on('httpException', (event) => {
  if (event.detail.response.status !== 401) return
  event.preventDefault()
  void tellSignedOut()
})

void createInertiaApp({
  title: (title) => (title === '' ? 'CMS | AquaTech Service' : `${title} | CMS AquaTech Service`),
  resolve: async (name) => {
    const load = pages[`./pages/${name}.vue`]
    if (!load) throw new Error(`Unknown page ${name}`)
    const page = (await load()).default
    if (name !== 'LoginPage' && name !== 'PageBuilder') page.layout ??= CmsLayout
    return page
  },
  progress: { color: '#137a41' },
  setup({ el, App, props, plugin }) {
    createApp({ render: () => h(App, props) })
      .use(plugin)
      .mount(el)
  },
})
