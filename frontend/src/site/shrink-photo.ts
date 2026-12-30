/** Longest side of an uploaded photo, in pixels: sharp on a wide screen. */
const MAX_SIDE = 2000
/** A photo that is not larger than this, in bytes, stays as it is when it fits. */
const SMALL = 500_000

/**
 * Makes a chosen photo smaller before it is uploaded: those of a phone are far too large. Gives the original when it is no photo
 * the browser can draw, or when the result is not smaller. With `keepType` a PNG or WebP keeps its kind, for a logo with a
 * transparent background, and a small photo is left alone; otherwise everything becomes a JPEG.
 */
export async function smallPhoto(file: File, keepType: boolean): Promise<File> {
  if (!/^image\/(jpeg|png|webp)$/.test(file.type)) return file
  const url = URL.createObjectURL(file)
  try {
    const image = new Image()
    image.src = url
    await image.decode()
    const scale = Math.min(1, MAX_SIDE / Math.max(image.width, image.height))
    if (keepType && scale === 1 && file.size <= SMALL) return file

    const type = keepType ? file.type : 'image/jpeg'
    const canvas = document.createElement('canvas')
    canvas.width = Math.round(image.width * scale)
    canvas.height = Math.round(image.height * scale)
    const context = canvas.getContext('2d')
    if (!context) return file
    if (type === 'image/jpeg') {
      // It has no transparency.
      context.fillStyle = '#fff'
      context.fillRect(0, 0, canvas.width, canvas.height)
    }
    context.drawImage(image, 0, 0, canvas.width, canvas.height)
    const blob = await new Promise<Blob | null>((resolve) => {
      canvas.toBlob(resolve, type, 0.85)
    })
    // A browser that cannot make this kind gives another one.
    if (blob?.type !== type || blob.size >= file.size) return file
    const name = type === file.type ? file.name : `${file.name.replace(/\.\w+$/, '')}.jpg`
    return new File([blob], name, { type })
  } catch {
    return file
  } finally {
    URL.revokeObjectURL(url)
  }
}

/** Puts the smaller photo in the file field of the contact form. */
export async function shrinkPhoto(input: HTMLInputElement): Promise<void> {
  const file = input.files?.[0]
  if (!file || typeof DataTransfer === 'undefined') return
  const small = await smallPhoto(file, false)
  // Meanwhile somebody can choose another photo, or take it away.
  if (small === file || input.files?.[0] !== file) return
  const transfer = new DataTransfer()
  transfer.items.add(small)
  input.files = transfer.files
}
