const MARK = 'niet-meten'

/**
 * Whether this is a check of the site and no visitor, so that nothing measures it: not the own count, Clarity or Google.
 * An automatic browser says so itself. Any other one opens its first page with #niet-meten behind the address; that
 * holds until the tab is closed. The site itself stays the same, the cookie notice too.
 */
export function isTestVisit(): boolean {
  if (navigator.webdriver) return true
  const marked = location.hash === `#${MARK}`
  try {
    if (marked) sessionStorage.setItem(MARK, '1')
    return marked || sessionStorage.getItem(MARK) !== null
  } catch {
    // Storage is blocked: only the page with the mark itself is known.
    return marked
  }
}
