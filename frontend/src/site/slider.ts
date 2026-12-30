import { onBeforeUnmount, onMounted, type Ref } from 'vue'
import { useEdit } from './edit-context'

/** The part of the Slick options the site uses. */
export interface SliderOptions {
  slidesToShow: number
  arrows?: boolean
  prevArrow?: string
  nextArrow?: string
  responsive?: { breakpoint: number; settings: { slidesToShow: number; slidesToScroll: number } }[]
}

/** jQuery with the plugins that are loaded onto it here. */
type SlickElement = JQuery & { slick(options: object | 'unslick'): JQuery }

/** Turns the children of an element into the slider of the old site: same library and version, same settings. */
export function useSlider(
  element: Readonly<Ref<HTMLElement | null>>,
  options: SliderOptions,
): void {
  // In the page builder everything stays where it is.
  if (useEdit().inFrame) return
  let slider: SlickElement | undefined
  let left = false

  onMounted(async () => {
    const { default: $ } = await import('jquery')
    // The minified file on purpose: the package's own slick.js wraps every slide in extra elements, which changes the
    // layout. The old site loaded the minified one.
    await import('slick-carousel/slick/slick.min.js')
    if (left || !element.value) return
    slider = $(element.value) as SlickElement
    slider.slick({
      autoplay: true,
      autoplaySpeed: 3000,
      slidesToScroll: 1,
      infinite: true,
      ...options,
    })
  })

  onBeforeUnmount(() => {
    left = true
    slider?.slick('unslick')
  })
}
