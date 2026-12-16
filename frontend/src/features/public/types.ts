import { ApiError } from '../../lib/api'
export type Block = { title: string; text: string }
export type WebsiteConfig = {
  brand: {
    slogan: string
    primary: string
    navy: string
    logo: string
    favicon: string
    share_image: string
  }
  hero: {
    eyebrow: string
    title: string
    description: string
    primary_cta: string
    secondary_cta: string
  }
  sections: string[]
  benefits: Block[]
  features: (Block & { id: string; bullets: string[] })[]
  solutions: (Block & { id: string; modules: string[] })[]
  faq: Block[]
  contact: {
    email: string
    phone: string
    whatsapp: string
    hours: string
    socials: { label: string; url: string }[]
  }
  seo: { title: string; description: string; site_url: string; indexable: boolean }
  legal: { privacy: string; terms: string; data_policy: string }
  plan_ids?: string[]
  featured_plan?: string | null
  plan_note: string
}
export type PublicPlan = {
  id: string
  name: string
  description: string
  currency: string
  monthly_price: string | null
  annual_price: string | null
  branch_limit: number | null
  branch_unlimited: boolean
  employee_limit: number | null
  employee_unlimited: boolean
  terminal_limit: number | null
  terminal_unlimited: boolean
  modules: string[]
  module_labels: string[]
  features: string[]
  support_level: string | null
  recommended: boolean
  capability_labels: string[]
  additional_limits: {
    key: string
    label: string
    included: boolean
    limit: number | null
    unlimited: boolean
  }[]
  payment_capabilities: string[] | null
}
export type WebsiteData = {
  publication?: { revision: number | null; published_at: string | null }
  config: WebsiteConfig
  plans: PublicPlan[]
  policy_hash: string | null
  preview: boolean
}
export async function publicApi<T>(path: string, body?: unknown, signal?: AbortSignal): Promise<T> {
  const r = await fetch(`/api/v1/public/${path}`, {
    credentials: 'omit',
    method: body ? 'POST' : 'GET',
    headers: {
      Accept: 'application/json',
      ...(body ? { 'Content-Type': 'application/json' } : {}),
    },
    signal,
    ...(body ? { body: JSON.stringify(body) } : {}),
  })
  const data = await r
    .json()
    .catch(() => ({ message: 'No se pudo conectar con el servicio comercial.' }))
  if (!r.ok)
    throw new ApiError(
      r.status,
      data.message ?? 'No se pudo completar la solicitud. Reintenta conservando tus datos.',
      data.errors ?? {},
    )
  return data as T
}
export const businessTypes = {
  restaurant: 'Restaurante',
  pizzeria: 'Pizzeria',
  burger: 'Hamburgueseria',
  cafe: 'Cafeteria',
  bar: 'Bar',
  gastrobar: 'Gastrobar',
  fast_food: 'Comidas rapidas',
  bakery: 'Panaderia',
  icecream: 'Heladeria',
  takeaway: 'Comida para llevar',
  chain: 'Cadena de restaurantes',
}
