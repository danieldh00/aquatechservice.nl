import type { PageProps } from '@inertiajs/core'

// The data Laravel sends to the CMS (backend/app/Domains/Cms/).

export type CmsProps = PageProps & {
  user: { name: string; email: string } | null
  flash: string | null
}

export interface Option {
  value: string
  label: string
}

export interface FormField {
  name: string
  label: string
  type:
    'text' | 'textarea' | 'html' | 'image' | 'number' | 'select' | 'slug' | 'checkbox' | 'password'
  /** Fields with the same section share a card that folds; '' is the open card at the top. */
  section: string
  hint: string | null
  required: boolean
  options: Option[]
  /** For an image its address, or null without one. */
  value: string | null
  locked: boolean
}

export interface Row {
  id: number
  cells: Record<string, string | number | null>
  editPath: string | null
  destroyPath: string | null
}

/** The connection with Microsoft 365: where to make it, and until when it works ('d-m-Y'). */
export interface Connection {
  path: string
  sender: string
  until: string | null
  endsSoon: boolean
  /** For an app that may only mail as the sender: what still has to run in Exchange Online. */
  commands: string | null
}

/** What the CMS shows with a sent contact form. */
export interface ContactInfo {
  photo: string | null
  status: string
  error: string | null
  resendPath: string
}

export interface Photo {
  id: number
  image: string
  text: string
  updatePath: string
  destroyPath: string
}

export interface Pages {
  current: number
  last: number
  from: number
  to: number
  total: number
}
