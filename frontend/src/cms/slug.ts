/** The last part of an address made from a title, by the rule of the old CMS. */
export function slugFrom(title: string): string {
  return title
    .trim()
    .toLowerCase()
    .replace(/[,*/?#%\\]/g, '')
    .replace(/\s+/g, '-')
}
