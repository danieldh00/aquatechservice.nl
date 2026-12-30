import { onBeforeUnmount, onMounted } from 'vue'

/** The photo viewer of the old site. The library listens to every link with data-lightbox by itself. */
export function usePhotoViewer(): void {
  onMounted(() => import('lightbox2'))
  // Its overlay is not a part of the page: after the Back button of a phone it would stay over the next one.
  onBeforeUnmount(async () => {
    try {
      const { default: viewer } = await import('lightbox2')
      viewer.end()
    } catch {
      // It never loaded, so there is no overlay.
    }
  })
}
