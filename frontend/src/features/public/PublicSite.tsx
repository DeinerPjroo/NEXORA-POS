import { useEffect, useState, type CSSProperties, type ReactNode } from 'react'
import { Link, useLocation } from 'react-router-dom'
import {
  ArrowDown,
  ArrowRight,
  BarChart3,
  Check,
  CheckCircle2,
  ChefHat,
  ChevronDown,
  CircleDollarSign,
  Clock3,
  Layers3,
  LayoutTemplate,
  Menu,
  MessageCircle,
  Package,
  ShieldCheck,
  Sparkles,
  UtensilsCrossed,
  X,
} from 'lucide-react'
import { Brand } from '../../components/ui'
import { cloudApi } from '../cloud/cloud-api'
import { DemoForm } from './DemoForm'
import { ProductPreview, previewTabs } from './ProductPreview'
import { publicApi, type PublicPlan, type WebsiteData } from './types'
import './commercial.css'
import './commercial-responsive.css'

const links = [
  ['Inicio', 'inicio'],
  ['Funcionalidades', 'funcionalidades'],
  ['Soluciones', 'soluciones'],
  ['Planes y precios', 'planes'],
  ['Preguntas frecuentes', 'preguntas'],
  ['Contacto', 'contacto'],
]
const icons: Record<string, typeof UtensilsCrossed> = {
  pos: UtensilsCrossed,
  tables: Layers3,
  kitchen: ChefHat,
  payments: CircleDollarSign,
  capture: MessageCircle,
  cash: CircleDollarSign,
  inventory: Package,
  recipes: Layers3,
  purchasing: Package,
  team: ShieldCheck,
  customers: MessageCircle,
  delivery: Package,
  analytics: BarChart3,
  studio: LayoutTemplate,
}
export function price(value: string | null, currency: string) {
  if (value === null) return 'Consultar'
  const [integer, decimal = '00'] = String(value).split('.')
  return `${currency} ${integer.replace(/\B(?=(\d{3})+(?!\d))/g, '.')},${decimal.padEnd(2, '0')}`
}
function limit(p: PublicPlan, k: 'branch' | 'employee' | 'terminal') {
  return p[`${k}_unlimited`]
    ? 'Sin límite'
    : p[`${k}_limit`] === null
      ? 'No definido'
      : String(p[`${k}_limit`])
}

export default function PublicSite() {
  const { pathname, search } = useLocation()
  const preview = pathname === '/sitio/vista-previa'
  const [data, setData] = useState<WebsiteData | null>(null)
  const [error, setError] = useState('')
  const [menu, setMenu] = useState(false)
  const [tab, setTab] = useState(previewTabs[0])
  const [solution, setSolution] = useState('0')
  const [interestedPlan, setInterestedPlan] = useState(
    new URLSearchParams(window.location.search).get('plan') ?? '',
  )
  const [period, setPeriod] = useState<'monthly_price' | 'annual_price'>('monthly_price')
  useEffect(() => {
    const controller = new AbortController()
    setData(null)
    setError('')
    const work = preview
      ? cloudApi<WebsiteData>(`website/preview${search}`, { signal: controller.signal })
      : publicApi<WebsiteData>('website', undefined, controller.signal)
    void work.then(setData).catch((e) => {
      if (!controller.signal.aborted) setError(e.message)
    })
    return () => controller.abort()
  }, [preview, search])
  useEffect(() => {
    if (!data) return
    const c = data.config
    const cleanups: (() => void)[] = []
    const oldTitle = document.title
    document.title = pathname.startsWith('/legal/')
      ? `${legalTitle(pathname)} · NEXORA POS`
      : c.seo.title
    const meta = (selector: string, attrs: Record<string, string>, content: string) => {
      let el = document.head.querySelector<HTMLMetaElement>(selector)
      const old = el?.getAttribute('content')
      const created = !el
      if (!el) {
        el = document.createElement('meta')
        Object.entries(attrs).forEach(([k, v]) => el!.setAttribute(k, v))
        document.head.append(el)
      }
      el.setAttribute('content', content)
      cleanups.push(() => {
        if (created) el?.remove()
        else if (old !== null && old !== undefined) el?.setAttribute('content', old)
      })
    }
    meta('meta[name="description"]', { name: 'description' }, c.seo.description)
    meta(
      'meta[name="robots"]',
      { name: 'robots' },
      !preview && c.seo.indexable && c.seo.site_url ? 'index,follow' : 'noindex,nofollow',
    )
    for (const [key, value] of Object.entries({
      'og:title': c.seo.title,
      'og:description': c.seo.description,
      'og:type': 'website',
      'og:locale': 'es_CO',
      ...(c.brand.share_image ? { 'og:image': c.brand.share_image } : {}),
      ...(c.seo.site_url ? { 'og:url': c.seo.site_url } : {}),
    }))
      meta(`meta[property="${key}"]`, { property: key }, value)
    const icon = document.querySelector<HTMLLinkElement>('link[rel="icon"]')
    const oldIcon = icon?.href
    if (icon) icon.href = c.brand.favicon
    let canonical: HTMLLinkElement | undefined
    if (c.seo.site_url && !preview) {
      canonical = document.createElement('link')
      canonical.rel = 'canonical'
      canonical.href =
        c.seo.site_url.replace(/\/$/, '') + (pathname.startsWith('/legal/') ? pathname : '/')
      document.head.append(canonical)
    }
    const structured = document.createElement('script')
    structured.type = 'application/ld+json'
    structured.textContent = JSON.stringify({
      '@context': 'https://schema.org',
      '@type': 'SoftwareApplication',
      name: 'NEXORA POS',
      applicationCategory: 'BusinessApplication',
      operatingSystem: 'Web',
      description: c.seo.description,
      ...(c.seo.site_url ? { url: c.seo.site_url } : {}),
    })
    document.head.append(structured)
    return () => {
      document.title = oldTitle
      cleanups.forEach((fn) => fn())
      canonical?.remove()
      structured.remove()
      if (icon && oldIcon) icon.href = oldIcon
    }
  }, [data, pathname, preview])
  if (!data)
    return (
      <main className="commercial-site commercial-loading">
        <Brand />
        <h1>{error ? 'Volvemos en un momento.' : 'Preparando tu próxima gran operación.'}</h1>
        <p role={error ? 'alert' : 'status'}>{error || 'Cargando NEXORA POS…'}</p>
        <Link to="/ingresar">Acceder al software</Link>
      </main>
    )
  const { config: c, plans } = data
  const selected = c.solutions.find((s) => s.id === solution) ?? c.solutions[0]
  const standalone =
    pathname === '/demostracion'
      ? 'contact'
      : pathname === '/planes'
        ? 'plans'
        : pathname === '/explorar'
          ? 'showcase'
          : null
  const contactHref = c.sections.includes('contact') && !standalone ? '#contacto' : '/demostracion'
  const plansHref = c.sections.includes('plans') && !standalone ? '#planes' : '/planes'
  const legal = pathname.startsWith('/legal/')
  const legalKey =
    pathname === '/legal/privacidad'
      ? 'privacy'
      : pathname === '/legal/terminos'
        ? 'terms'
        : 'data_policy'
  const logo = () =>
    c.brand.logo === '/nexora.svg' ? (
      <Brand />
    ) : (
      <img src={c.brand.logo} width="170" height="42" alt="NEXORA POS" />
    )
  const prefix = legal || preview || standalone ? '/' : ''
  const navigation = links.filter(
    ([, id]) =>
      id === 'inicio' ||
      c.sections.includes(
        (
          {
            funcionalidades: 'features',
            soluciones: 'solutions',
            planes: 'plans',
            preguntas: 'faq',
            contacto: 'contact',
          } as Record<string, string>
        )[id],
      ),
  )
  const sectionTitle = (tag: string, title: string, text?: string) => (
    <div className="commercial-section-title">
      <span className="commercial-eyebrow">{tag}</span>
      <h2>{title}</h2>
      {text && <p>{text}</p>}
    </div>
  )
  const blocks: Record<string, ReactNode> = {
    benefits: (
      <section className="commercial-section" id="beneficios">
        {sectionTitle(
          'MENOS FRICCIÓN. MÁS CLARIDAD.',
          'Una operación conectada, de principio a fin.',
        )}
        <div className="benefit-grid">
          {c.benefits.map((b, i) => (
            <article key={i}>
              <span className="benefit-number">0{i + 1}</span>
              <h3>{b.title}</h3>
              <p>{b.text}</p>
            </article>
          ))}
        </div>
      </section>
    ),
    showcase: (
      <section className="commercial-section showcase-section" id="demostracion">
        {sectionTitle(
          'EXPLORA NEXORA',
          'Así se ve tener el control.',
          'Recorre representaciones de nuestras interfaces. Todos los datos son ficticios y ninguna acción afecta un restaurante.',
        )}
        <div className="commercial-tabs" role="tablist" aria-label="Demostraciones del software">
          {previewTabs.map((t) => (
            <button
              key={t}
              role="tab"
              aria-selected={tab === t}
              id={`demo-tab-${previewTabs.indexOf(t)}`}
              aria-controls="demo-panel"
              onClick={() => setTab(t)}
            >
              {t}
            </button>
          ))}
        </div>
        <div
          role="tabpanel"
          id="demo-panel"
          aria-labelledby={`demo-tab-${previewTabs.indexOf(tab)}`}
        >
          <ProductPreview key={tab} tab={tab} />
        </div>
      </section>
    ),
    features: (
      <section className="commercial-section" id="funcionalidades">
        {sectionTitle(
          'UN SISTEMA. TODA TU OPERACIÓN.',
          'Hecho para restaurantes, de verdad.',
          'Cada módulo conserva el contexto de tu negocio. Activa las capacidades incluidas en tu plan y define los permisos de tu equipo.',
        )}
        <div className="feature-grid">
          {c.features.map((f) => {
            const Icon = icons[f.id] ?? Layers3
            return (
              <article key={f.id}>
                <span className="feature-icon">
                  <Icon size={23} />
                </span>
                <h3>{f.title}</h3>
                <p>{f.text}</p>
                <ul>
                  {f.bullets.map((x) => (
                    <li key={x}>
                      <Check size={14} />
                      {x}
                    </li>
                  ))}
                </ul>
              </article>
            )
          })}
        </div>
        <p className="commercial-disclaimer">
          Los registros de transferencias, datáfonos y su verificación son manuales; no representan
          procesamiento bancario automático. Capture está validado físicamente en Samsung S25 Ultra
          con Chrome. Otros dispositivos y periféricos requieren validación.
        </p>
      </section>
    ),
    solutions: (
      <section className="commercial-section solutions-section" id="soluciones">
        {sectionTitle(
          'TU NEGOCIO TIENE SU PROPIO RITMO.',
          'Nexora se adapta a tu forma de atender.',
        )}
        <div className="solution-layout">
          <div className="solution-selector" aria-label="Tipo de establecimiento">
            {c.solutions.map((s) => (
              <button
                key={s.id}
                aria-pressed={selected?.id === s.id}
                onClick={() => setSolution(s.id)}
              >
                {s.title}
                <ArrowRight size={16} />
              </button>
            ))}
          </div>
          {selected && (
            <article className="solution-detail">
              <UtensilsCrossed size={38} />
              <h3>{selected.title}</h3>
              <p>{selected.text}</p>
              <div>
                {selected.modules.map((id) => (
                  <span key={id}>{c.features.find((f) => f.id === id)?.title ?? id}</span>
                ))}
              </div>
              <a className="commercial-button" href={contactHref}>
                Hablemos de tu negocio <ArrowRight size={17} />
              </a>
              <small>Los mismos módulos y reglas de negocio, configurados para tu operación.</small>
            </article>
          )}
        </div>
      </section>
    ),
    studio: (
      <section className="studio-spotlight" id="studio">
        <div>
          <span className="commercial-eyebrow">NEXORA STUDIO</span>
          <h2>
            Tu restaurante es único.
            <br />
            Tu sistema también puede serlo.
          </h2>
          <p>
            Diseña un espacio de trabajo que siga el ritmo de tu equipo. Distribuye paneles, ajusta
            colores y tamaños y personaliza las superficies disponibles.
          </p>
          <ul>
            <li>
              <CheckCircle2 />
              Terminal, tarjetas de mesas y cocina
            </li>
            <li>
              <CheckCircle2 />
              Recogidas, domicilios y dashboard
            </li>
            <li>
              <CheckCircle2 />
              Formatos, plantillas y versiones de diseño
            </li>
            <li>
              <CheckCircle2 />
              Vista previa antes de publicar
            </li>
          </ul>
          <a
            href={c.sections.includes('showcase') ? '#demostracion' : '/explorar'}
            onClick={() => setTab('Nexora Studio')}
          >
            Explorar Studio <ArrowRight size={17} />
          </a>
        </div>
        <div className="studio-visual">
          <span className="studio-window-label">
            <LayoutTemplate size={17} /> Vista previa de diseño
          </span>
          <ProductPreview tab="Nexora Studio" />
        </div>
      </section>
    ),
    plans: (
      <section className="commercial-section" id="planes">
        {sectionTitle(
          'CRECE CON TU OPERACIÓN.',
          'Elige las herramientas que necesitas.',
          'Condiciones comerciales publicadas desde Nexora Cloud. Sin cobros automáticos desde esta página.',
        )}{' '}
        {plans.length > 0 ? (
          <>
            <div className="price-period" aria-label="Periodicidad del plan">
              <button
                aria-pressed={period === 'monthly_price'}
                onClick={() => setPeriod('monthly_price')}
              >
                Mensual
              </button>
              <button
                aria-pressed={period === 'annual_price'}
                onClick={() => setPeriod('annual_price')}
              >
                Anual
              </button>
            </div>
            <div className="plan-grid">
              {plans.map((p) => (
                <article key={p.id} className={p.recommended ? 'plan-recommended' : ''}>
                  {p.recommended && <span className="plan-badge">Recomendado</span>}
                  <h3>{p.name}</h3>
                  <p>{p.description}</p>
                  <strong className="plan-price">{price(p[period], p.currency)}</strong>
                  <small>
                    {p[period] !== null
                      ? period === 'monthly_price'
                        ? 'por mes'
                        : 'por año'
                      : 'Solicita una cotización'}
                  </small>
                  <ul>
                    <li>
                      <Check /> {limit(p, 'branch')} sucursales
                    </li>
                    <li>
                      <Check /> {limit(p, 'employee')} empleados
                    </li>
                    <li>
                      <Check /> {limit(p, 'terminal')} terminales
                    </li>
                    {p.features.map((x) => (
                      <li key={x}>
                        <Check />
                        {x}
                      </li>
                    ))}
                    {p.capability_labels.map((x) => (
                      <li key={x}>
                        <Check />
                        {x}
                      </li>
                    ))}
                    {p.additional_limits.map((x) => (
                      <li key={x.key}>
                        {x.label}:{' '}
                        {x.included
                          ? x.unlimited
                            ? 'Sin l?mite'
                            : x.limit === null
                              ? 'No definido'
                              : String(x.limit)
                          : 'No incluido'}
                      </li>
                    ))}
                  </ul>
                  {p.support_level && <p>Soporte: {p.support_level}</p>}
                  <a
                    href={contactHref.startsWith('#') ? contactHref : `${contactHref}?plan=${p.id}`}
                    onClick={() => setInterestedPlan(p.id)}
                    className="commercial-button"
                  >
                    Solicitar información <ArrowRight size={16} />
                  </a>
                </article>
              ))}
            </div>
            <div className="comparison-scroll" tabIndex={0} aria-label="Comparación de planes">
              <table>
                <caption>Compara las funciones incluidas</caption>
                <thead>
                  <tr>
                    <th>Módulo</th>
                    {plans.map((p) => (
                      <th key={p.id}>{p.name}</th>
                    ))}
                  </tr>
                </thead>
                <tbody>
                  {[...new Set(plans.flatMap((p) => p.modules))].map((id) => (
                    <tr key={id}>
                      <th>
                        {plans.find((p) => p.modules.includes(id))?.module_labels[
                          plans.find((p) => p.modules.includes(id))!.modules.indexOf(id)
                        ] ?? id}
                      </th>
                      {plans.map((p) => (
                        <td key={p.id}>{p.modules.includes(id) ? 'Incluido' : 'No incluido'}</td>
                      ))}
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </>
        ) : (
          <div className="quote-card">
            <div>
              <span className="feature-icon">
                <Layers3 />
              </span>
              <h3>Un plan a la medida de tu operación.</h3>
              <p>
                Conversemos sobre los módulos, las sucursales y el equipo que necesitas. Te ayudamos
                a evaluar una propuesta comercial.
              </p>
            </div>
            <a className="commercial-button" href={contactHref}>
              Solicitar cotización <ArrowRight size={18} />
            </a>
          </div>
        )}
        <p className="commercial-disclaimer">{c.plan_note}</p>
      </section>
    ),
    faq: (
      <section className="commercial-section faq-section" id="preguntas">
        {sectionTitle('RESOLVAMOS TUS DUDAS.', 'Antes de dar el siguiente paso.')}
        <div>
          {c.faq.map((f, i) => (
            <details key={i}>
              <summary>
                {f.title}
                <ChevronDown size={19} />
              </summary>
              <p>{f.text}</p>
            </details>
          ))}
        </div>
      </section>
    ),
    contact: (
      <section className="commercial-section contact-section" id="contacto">
        <div>
          <span className="commercial-eyebrow">HABLEMOS DE TU RESTAURANTE</span>
          <h2>Tu próxima gran operación empieza aquí.</h2>
          <p>Cuéntanos cómo trabajas. Exploremos juntos cómo Nexora puede acompañar a tu equipo.</p>
          <div className="contact-points">
            <span>
              <ShieldCheck />
              Sin contratación automática
            </span>
            <span>
              <UtensilsCrossed />
              Una conversación sobre tu operación
            </span>
            <span>
              <Clock3 />
              Seguimiento desde el equipo comercial
            </span>
          </div>
          {c.contact.email && <a href={`mailto:${c.contact.email}`}>{c.contact.email}</a>}
          {c.contact.phone && (
            <p>
              <a href={`tel:${c.contact.phone.replace(/[^+0-9]/g, '')}`}>{c.contact.phone}</a>
            </p>
          )}
          {c.contact.hours && <p>Atención: {c.contact.hours}</p>}
          {c.contact.socials.map((s) => (
            <a
              className="commercial-social"
              href={s.url}
              key={s.url}
              target="_blank"
              rel="noopener noreferrer"
            >
              {s.label}
              <ArrowRight size={13} />
            </a>
          ))}
        </div>
        <DemoForm
          plans={plans}
          planId={interestedPlan}
          policy={data.policy_hash}
          preview={preview}
        />
      </section>
    ),
  }
  return (
    <div
      className="commercial-site"
      style={
        { '--commercial-blue': c.brand.primary, '--commercial-navy': c.brand.navy } as CSSProperties
      }
    >
      <a className="commercial-skip" href="#contenido">
        Saltar al contenido
      </a>
      {preview && (
        <div className="commercial-preview-banner">
          Vista previa privada · cambios sin publicar · formulario deshabilitado{' '}
          <Link to="/cloud/sitio-web">Volver al editor</Link>
        </div>
      )}
      <header className="commercial-header">
        <a href="/" className="commercial-logo" aria-label="NEXORA POS · Inicio">
          {logo()}
        </a>
        <button
          className="commercial-menu"
          aria-expanded={menu}
          aria-controls="commercial-navigation"
          aria-label={menu ? 'Cerrar menú' : 'Abrir menú'}
          onClick={() => setMenu(!menu)}
        >
          {menu ? <X /> : <Menu />}
        </button>
        <nav
          id="commercial-navigation"
          className={menu ? 'is-open' : ''}
          aria-label="Navegación comercial"
        >
          {navigation.map(([label, id]) => (
            <a key={id} href={`${prefix}#${id}`} onClick={() => setMenu(false)}>
              {label}
            </a>
          ))}
          <Link to="/ingresar" className="commercial-login">
            Iniciar sesión
          </Link>
          <a
            href={legal || preview || standalone ? '/demostracion' : contactHref}
            className="commercial-button commercial-header-cta"
            onClick={() => setMenu(false)}
          >
            {c.hero.primary_cta}
          </a>
        </nav>
      </header>
      <main id="contenido">
        {legal ? (
          <section className="commercial-section legal-section">
            <span className="commercial-eyebrow">NEXORA POS · DOCUMENTACIÓN</span>
            <h1>{legalTitle(pathname)}</h1>
            {data.publication?.published_at && (
              <p>
                Versi?n {data.publication.revision} ? Publicado:{' '}
                {new Date(data.publication.published_at).toLocaleDateString('es-CO')}
              </p>
            )}
            {c.legal[legalKey] ? (
              <div>{c.legal[legalKey]}</div>
            ) : (
              <p>
                Este documento aún no ha sido publicado. No se presenta como una política o
                condición contractual aprobada.
              </p>
            )}
            <Link to="/">
              Volver al inicio <ArrowRight size={16} />
            </Link>
          </section>
        ) : standalone ? (
          blocks[standalone]
        ) : (
          <>
            <section className="commercial-hero" id="inicio">
              <div className="hero-orbit" aria-hidden="true" />
              <div className="hero-content">
                <span className="hero-eyebrow">
                  <span />
                  {c.hero.eyebrow}
                </span>
                <h1>{c.hero.title}</h1>
                <p>{c.hero.description}</p>
                <div className="hero-buttons">
                  <a href={contactHref} className="commercial-button">
                    {c.hero.primary_cta}
                    <ArrowRight size={19} />
                  </a>
                  <a href={plansHref} className="commercial-button commercial-button-light">
                    {c.hero.secondary_cta}
                    <ArrowDown size={18} />
                  </a>
                </div>
                <div className="hero-proof">
                  <span>
                    <CheckCircle2 size={16} />
                    Diseñado para restaurantes
                  </span>
                  <span>
                    <LayoutTemplate size={16} />
                    Personalizable con Studio
                  </span>
                </div>
              </div>
              <div className="hero-product">
                <div className="hero-product-label">
                  <span />
                  <span>De la mesa a la cocina. Todo conectado.</span>
                  <Sparkles size={15} />
                </div>
                <ProductPreview />
                <div className="hero-kitchen-card">
                  <span>
                    <ChefHat size={22} />
                  </span>
                  <div>
                    <b>Cocina al día</b>
                    <small>Ejemplo: Mesa 04 · En preparación</small>
                  </div>
                  <CheckCircle2 size={19} />
                </div>
              </div>
            </section>
            <div className="commercial-flow">
              <span>UN SOLO FLUJO DE TRABAJO</span>
              {['Pedido', 'Cocina', 'Cobro', 'Inventario', 'Análisis'].map((x, i) => (
                <span key={x}>
                  {x}
                  {i < 4 && <ArrowRight size={15} />}
                </span>
              ))}
            </div>
            {c.sections.map((id) => (
              <div key={id}>{blocks[id]}</div>
            ))}
            <section className="commercial-final">
              <h2>
                Más claridad para ti.
                <br />
                Mejor coordinación para tu equipo.
              </h2>
              <a href={contactHref} className="commercial-button">
                Conoce NEXORA POS <ArrowRight size={19} />
              </a>
            </section>
          </>
        )}
      </main>
      <footer className="commercial-footer">
        <div>
          <a href="/" aria-label="NEXORA POS">
            {logo()}
          </a>
          <p>{c.brand.slogan}</p>
          <small>Software para gestionar y operar restaurantes.</small>
        </div>
        <div>
          <b>Explora Nexora</b>
          {navigation.slice(1).map(([label, id]) => (
            <a key={id} href={`/#${id}`}>
              {label}
            </a>
          ))}
        </div>
        <div>
          <b>Acceso y documentos</b>
          <Link to="/ingresar">Acceder al software</Link>
          <Link to="/legal/privacidad">Política de privacidad</Link>
          <Link to="/legal/terminos">Términos y condiciones</Link>
          <Link to="/legal/tratamiento">Tratamiento de datos personales</Link>
          {c.contact.socials.map((s) => (
            <a key={s.url} href={s.url} target="_blank" rel="noopener noreferrer">
              {s.label}
            </a>
          ))}
        </div>
        <div className="commercial-copyright">
          © {new Date().getFullYear()} NEXORA POS. Todos los derechos reservados.
          <span>El futuro de tu restaurante.</span>
        </div>
      </footer>
      {c.contact.whatsapp && (
        <a
          className="commercial-whatsapp"
          aria-label="Contactar por WhatsApp"
          href={`https://wa.me/${c.contact.whatsapp}`}
          target="_blank"
          rel="noopener noreferrer"
        >
          <MessageCircle size={23} />
        </a>
      )}
    </div>
  )
}
function legalTitle(path: string) {
  return path === '/legal/privacidad'
    ? 'Política de privacidad'
    : path === '/legal/terminos'
      ? 'Términos y condiciones'
      : 'Tratamiento de datos personales'
}
