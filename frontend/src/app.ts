import { createSSRApp, createApp, h } from 'vue'
import { createInertiaApp } from '@inertiajs/vue3'
import { resolvePage } from './pages'
import { countContact } from './site/count-contact'
import { countVisits } from './site/count-visit'
import { handlePageLinks } from './site/navigation'
// The libraries of the old site in the versions it used, in the order it loaded them.
import '@fortawesome/fontawesome-free/css/all.min.css'
import 'animate.css/animate.min.css'
import 'slick-carousel/slick/slick.css'
import 'slick-carousel/slick/slick-theme.css'
import 'lightbox2/dist/css/lightbox.css'
import './app.css'

void createInertiaApp({
  resolve: resolvePage,
  // Takes the place of the loading indicator of the browser, which an SPA does not trigger.
  progress: { color: '#009e57' },
  setup({ el, App, props, plugin }) {
    // Without server HTML (the SSR server is down) the page is built from scratch.
    const create = el.hasAttribute('data-server-rendered') ? createSSRApp : createApp
    create({ render: () => h(App, props) })
      .use(plugin)
      .mount(el)
  },
}).then(() => {
  handlePageLinks()
  countVisits()
  countContact()
})
