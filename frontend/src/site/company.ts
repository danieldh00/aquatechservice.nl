import type { Link } from './model'

/** Fixed facts and menu of the site, in one place because several components show them. */
export const PHONE = '0647212019'
export const PHONE_DISPLAY = '06-47212019'
export const EMAIL = 'info@aquatechservice.nl'

export const MENU: Link[] = [
  { path: '/', label: 'Home' },
  { path: '/over-ons', label: 'Over ons' },
  { path: '/diensten', label: 'Diensten' },
  { path: '/projecten', label: 'Projecten' },
  { path: '/levering-producten', label: 'Levering producten' },
  { path: '/contact', label: 'Contact' },
  { path: '/offerte-aanvragen', label: 'Offerte aanvragen' },
]

export const FOOTER_MENU: Link[] = [
  { path: '/', label: 'Home' },
  { path: '/over-ons', label: 'Over ons' },
  { path: '/diensten', label: 'Diensten' },
  { path: '/contact', label: 'Contact' },
  { path: '/sitemap', label: 'Sitemap' },
]

export const DOCUMENTS: Link[] = [
  { path: '/pdf/algemene-voorwaarden-aquatech-service.pdf', label: 'Algemene voorwaarden' },
  { path: '/pdf/privacyverklaring-aquatech-service.pdf', label: 'Privacyverklaring' },
]

/** The old site has no addresses for the last three; the icons lead nowhere. */
export const SOCIAL: { icon: string; url: string }[] = [
  { icon: 'fa-instagram', url: 'https://www.instagram.com/hvtberegening/' },
  { icon: 'fa-facebook-f', url: '' },
  { icon: 'fa-linkedin-in', url: '' },
  { icon: 'fa-whatsapp', url: '' },
]
