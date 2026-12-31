export interface MenuItem {
  label: string
  path: string
  /** Start of the addresses that belong to this item. */
  under: string[]
  /** SVG of the icon, in a box of 24 by 24. */
  icon: string
}

export const DASHBOARD: MenuItem = {
  label: 'Dashboard',
  path: '/dashboard',
  under: ['/dashboard'],
  icon: '<path d="M3 11 12 4l9 7"/><path d="M5 10v10h5v-6h4v6h5V10"/>',
}

export const CONTENT: MenuItem[] = [
  {
    label: "Pagina's",
    path: '/page/content/index',
    under: ['/page/'],
    icon: '<path d="M7 3h7l5 5v13H7z"/><path d="M14 3v5h5"/><path d="M10 13h6"/><path d="M10 17h6"/>',
  },
  {
    label: 'Diensten',
    path: '/projecten/beheren',
    under: ['/projecten/'],
    icon: '<path d="M12 21v-6"/><path d="M8 21h8"/><circle cx="12" cy="12" r="3"/><path d="M5 9c1.5-2 4-3.5 7-3.5S17.5 7 19 9"/><path d="M2.5 6C5 3.5 8.3 2 12 2s7 1.5 9.5 4"/>',
  },
  {
    label: 'Stappen',
    path: '/step/beheren',
    under: ['/step/'],
    icon: '<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4h6v3H9z"/><path d="m9 12 2 2 4-4"/><path d="M9 17h6"/>',
  },
  {
    label: 'Projecten',
    path: '/works/beheren',
    under: ['/works/'],
    icon: '<path d="M14.7 6.3a4 4 0 0 0-5.2 5.2L3 18l3 3 6.5-6.5a4 4 0 0 0 5.2-5.2L15 12l-3-3z"/>',
  },
  {
    label: 'Afbeeldingen',
    path: '/project/cms/images',
    under: ['/project/cms/images'],
    icon: '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="8.5" cy="9.5" r="1.5"/><path d="m4 18 5-5 3 3 4-5 4 5"/>',
  },
  {
    label: 'Reviews',
    path: '/review/beheren',
    under: ['/review/'],
    icon: '<path d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1.1 6.2L12 17.3l-5.6 2.9 1.1-6.2L3 9.6l6.2-.9z"/>',
  },
  {
    label: 'SEO-tips',
    path: '/seo-tips',
    under: ['/seo-tips'],
    icon: '<circle cx="11" cy="11" r="7"/><path d="m16 16 5 5"/><path d="m8 11.5 2 2 4-4.5"/>',
  },
]

export const CONTACT: MenuItem[] = [
  {
    label: 'Contactformulier',
    path: '/contact/index',
    under: ['/contact/'],
    icon: '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m4 7 8 6 8-6"/>',
  },
]

export const FIGURES: MenuItem[] = [
  {
    label: 'Bezoekcijfers',
    path: '/bezoekcijfers',
    under: ['/bezoekcijfers'],
    icon: '<path d="M4 20h16"/><path d="M7 20v-7"/><path d="M12 20V5"/><path d="M17 20v-10"/>',
  },
  {
    label: 'Google-cijfers',
    path: '/google-cijfers',
    under: ['/google-cijfers'],
    icon: '<path d="M4 4v16h16"/><path d="m7 15 4-5 3 3 5-7"/>',
  },
  {
    label: 'Clarity-cijfers',
    path: '/clarity-cijfers',
    under: ['/clarity-cijfers'],
    icon: '<path d="m5 3 6 17 2.5-7L20 10.5z"/><path d="m14 14 6 6"/>',
  },
]

export const ADMIN: MenuItem[] = [
  {
    label: 'Archief',
    path: '/archief',
    under: ['/archief'],
    icon: '<rect x="3" y="4" width="18" height="5" rx="1"/><path d="M5 9v11h14V9"/><path d="M10 13h4"/>',
  },
]

export const SETTINGS: MenuItem = {
  label: 'Instellingen',
  path: '/instellingen',
  under: ['/instellingen', '/gebruikers', '/updates'],
  icon: '<path d="M4 7h10"/><path d="M18 7h2"/><circle cx="16" cy="7" r="2"/><path d="M4 17h2"/><path d="M10 17h10"/><circle cx="8" cy="17" r="2"/>',
}

export const SITE_ICON =
  '<circle cx="12" cy="12" r="9"/><path d="M3 12h18"/><path d="M12 3c2.5 2.6 3.8 5.6 3.8 9s-1.3 6.4-3.8 9c-2.5-2.6-3.8-5.6-3.8-9S9.5 5.6 12 3z"/>'

/** The menu item an address belongs to. */
export function currentItem(url: string): MenuItem | undefined {
  return [DASHBOARD, ...CONTENT, ...CONTACT, ...FIGURES, ...ADMIN, SETTINGS].find((item) =>
    item.under.some((start) => url.startsWith(start)),
  )
}

export interface SettingsGroup {
  title: string
  items: { label: string; path: string }[]
}

/** The menu inside Instellingen, with the groups and names of the Aquatech Hub. */
export const SETTINGS_MENU: SettingsGroup[] = [
  {
    title: 'Website',
    items: [
      { label: 'Contactformulier', path: '/instellingen' },
      { label: 'Footer en bedrijfsgegevens', path: '/instellingen/footer' },
      { label: 'Statistieken', path: '/instellingen/metingen' },
      { label: 'Werkgebied', path: '/instellingen/werkgebied' },
    ],
  },
  {
    title: 'Organisatie & gebruikers',
    items: [{ label: 'Gebruikers', path: '/gebruikers' }],
  },
  {
    title: 'Koppelingen',
    items: [
      { label: 'AquaTech Hub', path: '/instellingen/hub' },
      { label: 'Microsoft 365 (mail)', path: '/instellingen/microsoft' },
      { label: 'Google Search Console', path: '/instellingen/search-console' },
      { label: 'Microsoft Clarity', path: '/instellingen/clarity' },
      { label: 'Cloudflare Turnstile', path: '/instellingen/turnstile' },
      { label: 'AI-voorstellen', path: '/instellingen/ai' },
    ],
  },
  {
    title: 'Systeem',
    items: [
      { label: 'Versie en updates', path: '/updates' },
      { label: 'Statusmonitor', path: '/instellingen/statusmonitor' },
    ],
  },
]

/** The path in the menu of Instellingen an address belongs to: the longest one that fits. */
export function currentSetting(url: string): string | undefined {
  const path = url.replace(/[?#].*$/, '')
  return SETTINGS_MENU.flatMap((group) => group.items.map((item) => item.path))
    .filter((start) => path === start || path.startsWith(`${start}/`))
    .sort((a, b) => b.length - a.length)[0]
}
