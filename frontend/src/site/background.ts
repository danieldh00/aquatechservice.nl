/** The value of background-image for a photo with one of the gradients of the old site over it. */
export function photoBackground(image: string, gradient?: string): { backgroundImage: string } {
  const url = `url('${image.replace(/['\\]/g, '\\$&')}')`
  return { backgroundImage: gradient === undefined ? url : `linear-gradient(${gradient}), ${url}` }
}
