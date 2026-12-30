import { computed, type ComputedRef } from 'vue'
import { usePage } from '@inertiajs/vue3'
import type { Company, Link, SharedProps } from './model'

export const MENU: Link[] = [
  { path: '/', label: 'Home' },
  { path: '/over-ons', label: 'Over ons' },
  { path: '/diensten', label: 'Diensten' },
  { path: '/projecten', label: 'Projecten' },
  { path: '/levering-producten', label: 'Levering producten' },
  { path: '/contact', label: 'Contact' },
  { path: '/offerte-aanvragen', label: 'Offerte aanvragen' },
]

/** Phone, address, accounts and links of the footer, as filled in in the admin. The page builder gets them the same way. */
export function useCompany(): ComputedRef<Company> {
  const page = usePage<Pick<SharedProps, 'footer'>>()
  return computed(() => page.props.footer.company)
}
