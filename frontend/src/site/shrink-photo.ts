/** Longest side of an uploaded photo, in pixels: sharp on a wide screen. */
const MAX_SIDE = 2000
/** A WebP of the site is lighter than this when it can be, in bytes. From 300 kB on the SEO tips call it heavy (Rules.php). */
const LIGHT = 290_000
/** Longest side and quality of a WebP, best first: the first one that is light enough is taken. A photo of grass needs the last ones. */
const STEPS = [
  [MAX_SIDE, 0.82],
  [MAX_SIDE, 0.72],
  [1600, 0.7],
  [1400, 0.62],
  [1200, 0.55],
  [1000, 0.5],
] as const

const scaleTo = (side: number, image: HTMLImageElement): number =>
  Math.min(1, side / Math.max(image.width, image.height))

/** Null when the browser cannot draw it or cannot make this kind: Safari gives a PNG when it is asked for a WebP. */
async function draw(
  image: HTMLImageElement,
  type: string,
  side: number,
  quality: number,
): Promise<Blob | null> {
  const scale = scaleTo(side, image)
  const canvas = document.createElement('canvas')
  canvas.width = Math.round(image.width * scale)
  canvas.height = Math.round(image.height * scale)
  const context = canvas.getContext('2d')
  if (!context) return null
  if (type === 'image/jpeg') {
    // It has no transparency.
    context.fillStyle = '#fff'
    context.fillRect(0, 0, canvas.width, canvas.height)
  }
  context.drawImage(image, 0, 0, canvas.width, canvas.height)
  const blob = await new Promise<Blob | null>((resolve) => {
    canvas.toBlob(resolve, type, quality)
  })
  return blob?.type === type ? blob : null
}

async function lightest(image: HTMLImageElement): Promise<Blob | null> {
  let best: Blob | null = null
  for (const [side, quality] of STEPS) {
    const blob = await draw(image, 'image/webp', side, quality)
    if (blob === null) return null
    if (best === null || blob.size < best.size) best = blob
    if (best.size < LIGHT) break
  }
  return best
}

/** A WebP that moves would stand still. */
async function moves(file: File): Promise<boolean> {
  const bytes = new Uint8Array(await file.slice(0, 21).arrayBuffer())
  return String.fromCharCode(...bytes.slice(12, 16)) === 'VP8X' && ((bytes[20] ?? 0) & 2) !== 0
}

/**
 * Makes a chosen photo smaller before it is uploaded: those of a phone are far too large. Gives the original when it is no photo
 * the browser can draw, or when the result is not smaller. For the site it becomes a WebP, also with a transparent background, and a
 * photo that is light enough is left alone; a browser that cannot make a WebP keeps the kind. Otherwise everything becomes a JPEG.
 */
export async function smallPhoto(file: File, forSite: boolean): Promise<File> {
  if (!/^image\/(jpeg|png|webp)$/.test(file.type)) return file
  const url = URL.createObjectURL(file)
  try {
    if (file.type === 'image/webp' && (await moves(file))) return file
    const image = new Image()
    image.src = url
    await image.decode()
    if (forSite && scaleTo(MAX_SIDE, image) === 1 && file.size < LIGHT) return file

    const blob =
      (forSite ? await lightest(image) : null) ??
      (await draw(image, forSite ? file.type : 'image/jpeg', MAX_SIDE, 0.85))
    if (blob === null || blob.size >= file.size) return file
    const kind = blob.type === 'image/webp' ? 'webp' : 'jpg'
    const name = blob.type === file.type ? file.name : `${file.name.replace(/\.\w+$/, '')}.${kind}`
    return new File([blob], name, { type: blob.type })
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
