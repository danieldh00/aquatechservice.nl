/** Longest side of an uploaded photo, in pixels. */
const MAX_SIDE = 2000

/**
 * Makes the chosen photo smaller before it is uploaded, so photos from a phone are not too large. Keeps the original
 * when it is no photo the browser can draw or when the result is not smaller.
 */
export function shrinkPhoto(input: HTMLInputElement): void {
  const file = input.files?.[0]
  if (!file || !/^image\/(jpeg|png|webp)$/.test(file.type) || typeof DataTransfer === 'undefined')
    return

  const image = new Image()
  image.onload = () => {
    const scale = Math.min(1, MAX_SIDE / Math.max(image.width, image.height))
    const canvas = document.createElement('canvas')
    canvas.width = Math.round(image.width * scale)
    canvas.height = Math.round(image.height * scale)
    const context = canvas.getContext('2d')
    if (!context) return
    // JPEG has no transparency.
    context.fillStyle = '#fff'
    context.fillRect(0, 0, canvas.width, canvas.height)
    context.drawImage(image, 0, 0, canvas.width, canvas.height)
    URL.revokeObjectURL(image.src)

    canvas.toBlob(
      (blob) => {
        if (!blob || blob.size >= file.size) return
        const transfer = new DataTransfer()
        const name = `${file.name.replace(/\.\w+$/, '')}.jpg`
        transfer.items.add(new File([blob], name, { type: 'image/jpeg' }))
        input.files = transfer.files
      },
      'image/jpeg',
      0.85,
    )
  }
  image.src = URL.createObjectURL(file)
}
