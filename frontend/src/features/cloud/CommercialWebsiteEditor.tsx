import { useEffect, useState, type FormEvent } from 'react'
import { useQuery } from '@tanstack/react-query'
import { ErrorNotice, Field, Loading } from '../../components/ui'
import { ApiError } from '../../lib/api'
import { randomUuid } from '../../lib/uuid'
import { cloudApi } from './cloud-api'
import type { WebsiteConfig } from '../public/types'

const sectionLabels: Record<string, string> = {
  benefits: 'Beneficios',
  showcase: 'Demostración visual',
  features: 'Funcionalidades',
  solutions: 'Soluciones',
  studio: 'Nexora Studio',
  plans: 'Planes',
  faq: 'Preguntas frecuentes',
  contact: 'Contacto',
}
type PlanRow = { public_id: string; conditions: { name: string; visible: boolean; state: string } }
export function CommercialWebsiteEditor({
  canEdit,
  canPublish,
}: {
  canEdit: boolean
  canPublish: boolean
}) {
  const query = useQuery({
    queryKey: ['cloud', 'website-editor'],
    queryFn: ({ signal }) =>
      cloudApi<{
        data: {
          revision: number
          draft: WebsiteConfig
          defaults: WebsiteConfig
          published_at: string | null
        }
      }>('website', { signal }),
  })
  const [draft, setDraft] = useState<WebsiteConfig | null>(null)
  const [revision, setRevision] = useState(0)
  const [dirty, setDirty] = useState(false)
  const [tab, setTab] = useState('Identidad')
  const [pending, setPending] = useState(false)
  const [frozen, setFrozen] = useState<Record<string, unknown> | null>(null)
  const [error, setError] = useState<unknown>(null)
  const [message, setMessage] = useState('')
  const [planPage, setPlanPage] = useState(1)
  const [historyPage, setHistoryPage] = useState(1)
  const history = useQuery({
    queryKey: ['cloud', 'website-history', revision, historyPage],
    queryFn: ({ signal }) =>
      cloudApi<{
        data: { revision: number; kind: string; reason: string; created_at: string }[]
        last_page: number
      }>(`website/history?page=${historyPage}`, { signal }),
    enabled: tab === 'SEO y legales',
  })
  const plans = useQuery({
    queryKey: ['cloud', 'website-plans', planPage],
    queryFn: ({ signal }) =>
      cloudApi<{ data: PlanRow[]; meta: { last_page: number } }>(
        `plans?state=active&page=${planPage}`,
        { signal },
      ),
    enabled: tab === 'Planes',
  })
  useEffect(() => {
    if (query.data && !draft) {
      setDraft(query.data.data.draft)
      setRevision(query.data.data.revision)
    }
  }, [query.data, draft])
  function change(fn: (next: WebsiteConfig) => void) {
    setDraft((old) => {
      if (!old) return old
      const next = structuredClone(old)
      fn(next)
      return next
    })
    setDirty(true)
    setMessage('')
  }
  async function submit(e: FormEvent<HTMLFormElement>) {
    e.preventDefault()
    if (!draft) return
    const form = new FormData(e.currentTarget)
    const button = (e.nativeEvent as SubmitEvent).submitter as HTMLButtonElement
    const kind = button?.value === 'publish' ? 'publish' : 'save'
    const data = frozen ?? {
      operation_id: randomUuid(),
      revision,
      kind,
      reason: String(form.get('reason')),
      confirmed: form.get('confirmed') === 'on',
      ...(kind === 'save' ? { config: draft } : {}),
    }
    setFrozen(data)
    setPending(true)
    setError(null)
    try {
      const response = await cloudApi<{ data: { revision: number } }>('website', {
        method: 'POST',
        body: data,
      })
      setRevision(response.data.revision)
      setFrozen(null)
      setDirty(false)
      setMessage(
        data.kind === 'publish'
          ? 'Sitio publicado.'
          : 'Borrador guardado. La página pública no cambió.',
      )
      void query.refetch()
    } catch (err) {
      setError(err)
      if (err instanceof ApiError && [401, 403, 404, 409, 419, 422, 429].includes(err.status))
        setFrozen(null)
    } finally {
      setPending(false)
    }
  }
  if (query.isPending) return <Loading />
  if (query.error) return <ErrorNotice error={query.error} />
  if (!draft) return null
  const d = draft
  const defaults = query.data?.data.defaults
  return (
    <section className="panel commercial-editor" aria-label="Sitio web comercial">
      <div className="operation-toolbar">
        <div>
          <h1>Sitio web comercial</h1>
          <p>Revisión {revision} · Borrador y publicación independientes</p>
        </div>
        <a
          className="button"
          href="/sitio/vista-previa"
          target="_blank"
          rel="noopener"
          aria-disabled={dirty}
          onClick={(e) => {
            if (dirty) e.preventDefault()
          }}
        >
          Vista previa guardada
        </a>
        <a className="button" href="/" target="_blank" rel="noopener">
          Ver sitio público
        </a>
      </div>
      <p>
        El azul oficial es #1769CB. Las imágenes deben estar alojadas públicamente; no se admiten
        archivos privados ni código. Guarda antes de abrir la vista previa.
      </p>
      <nav className="operation-toolbar" aria-label="Configuración del sitio">
        {['Identidad', 'Contenido', 'Planes', 'Contacto', 'SEO y legales'].map((t) => (
          <button key={t} aria-pressed={tab === t} onClick={() => setTab(t)}>
            {t}
          </button>
        ))}
      </nav>
      {tab === 'SEO y legales' && (
        <details>
          <summary>Versiones del sitio y documentos legales</summary>
          <ErrorNotice error={history.error} />
          {history.data?.data.map((v) => (
            <p key={v.revision}>
              Revisión {v.revision} · {v.kind === 'publish' ? 'Publicación' : 'Borrador'} ·{' '}
              {new Date(v.created_at).toLocaleString('es-CO')} · {v.reason}{' '}
              <a href={`/sitio/vista-previa?revision=${v.revision}`} target="_blank" rel="noopener">
                Ver versión {v.revision}
              </a>
            </p>
          ))}
          <button disabled={historyPage === 1} onClick={() => setHistoryPage((p) => p - 1)}>
            Versiones anteriores
          </button>
          <button
            disabled={!history.data || historyPage >= history.data.last_page}
            onClick={() => setHistoryPage((p) => p + 1)}
          >
            Más versiones
          </button>
        </details>
      )}
      <form onSubmit={submit}>
        <ErrorNotice error={error} />
        {message && <p role="status">{message}</p>}
        <fieldset disabled={!canEdit || pending || !!frozen}>
          {tab === 'Identidad' && (
            <div className="form-grid">
              <Field label="Eslogan">
                <input
                  value={d.brand.slogan}
                  maxLength={100}
                  onChange={(e) =>
                    change((n) => {
                      n.brand.slogan = e.target.value
                    })
                  }
                />
              </Field>
              <Field label="Azul oficial">
                <input value={d.brand.primary} readOnly />
              </Field>
              <Field label="Azul marino">
                <select
                  value={d.brand.navy}
                  onChange={(e) =>
                    change((n) => {
                      n.brand.navy = e.target.value
                    })
                  }
                >
                  {['#0b1d36', '#102b4f', '#0b2447'].map((x) => (
                    <option key={x}>{x}</option>
                  ))}
                </select>
              </Field>
              {(['logo', 'favicon', 'share_image'] as const).map((k) => (
                <Field
                  key={k}
                  label={
                    k === 'logo'
                      ? 'Logotipo público'
                      : k === 'favicon'
                        ? 'Favicon público'
                        : 'Imagen para compartir'
                  }
                >
                  <input
                    value={d.brand[k]}
                    maxLength={500}
                    onChange={(e) =>
                      change((n) => {
                        n.brand[k] = e.target.value
                      })
                    }
                  />
                </Field>
              ))}
            </div>
          )}
          {tab === 'Contenido' && (
            <>
              <h2>Sección principal</h2>
              <div className="form-grid">
                {(Object.keys(d.hero) as (keyof WebsiteConfig['hero'])[]).map((k) => (
                  <Field
                    key={k}
                    label={
                      {
                        eyebrow: 'Antetítulo',
                        title: 'Título principal',
                        description: 'Descripción principal',
                        primary_cta: 'Botón principal',
                        secondary_cta: 'Botón de planes',
                      }[k]
                    }
                  >
                    <textarea
                      rows={2}
                      value={d.hero[k]}
                      maxLength={500}
                      onChange={(e) =>
                        change((n) => {
                          n.hero[k] = e.target.value
                        })
                      }
                    />
                  </Field>
                ))}
              </div>
              <h2>Orden y visibilidad</h2>
              <div className="commercial-section-controls">
                {d.sections.map((id, i) => (
                  <div key={id}>
                    <span>{sectionLabels[id]}</span>
                    <button
                      type="button"
                      aria-label={`Subir ${sectionLabels[id]}`}
                      disabled={i === 0}
                      onClick={() =>
                        change((n) => {
                          ;[n.sections[i - 1], n.sections[i]] = [n.sections[i], n.sections[i - 1]]
                        })
                      }
                    >
                      ↑
                    </button>
                    <button
                      type="button"
                      aria-label={`Bajar ${sectionLabels[id]}`}
                      disabled={i === d.sections.length - 1}
                      onClick={() =>
                        change((n) => {
                          ;[n.sections[i + 1], n.sections[i]] = [n.sections[i], n.sections[i + 1]]
                        })
                      }
                    >
                      ↓
                    </button>
                    <button
                      type="button"
                      onClick={() =>
                        change((n) => {
                          n.sections = n.sections.filter((x) => x !== id)
                        })
                      }
                    >
                      Ocultar
                    </button>
                  </div>
                ))}
              </div>
              {Object.keys(sectionLabels)
                .filter((id) => !d.sections.includes(id))
                .map((id) => (
                  <button
                    type="button"
                    key={id}
                    onClick={() =>
                      change((n) => {
                        n.sections.push(id)
                      })
                    }
                  >
                    Mostrar {sectionLabels[id]}
                  </button>
                ))}
              {(['benefits', 'features', 'solutions', 'faq'] as const).map((list) => (
                <details key={list}>
                  <summary>
                    {
                      {
                        benefits: 'Beneficios',
                        features: 'Módulos visibles',
                        solutions: 'Soluciones por negocio',
                        faq: 'Preguntas frecuentes',
                      }[list]
                    }{' '}
                    ({d[list].length})
                  </summary>
                  {d[list].map((row, i) => (
                    <div className="panel" key={'id' in row ? row.id : i}>
                      <div className="form-grid">
                        <Field label={`Título ${list} ${i + 1}`}>
                          <input
                            value={row.title}
                            maxLength={140}
                            onChange={(e) =>
                              change((n) => {
                                n[list][i].title = e.target.value
                              })
                            }
                          />
                        </Field>
                        <Field label={`Descripción ${list} ${i + 1}`}>
                          <textarea
                            value={row.text}
                            maxLength={2000}
                            rows={3}
                            onChange={(e) =>
                              change((n) => {
                                n[list][i].text = e.target.value
                              })
                            }
                          />
                        </Field>
                      </div>
                      {list === 'features' && (
                        <Field label={`Características del módulo ${i + 1}`}>
                          <textarea
                            rows={4}
                            value={d.features[i].bullets.join('\n')}
                            onChange={(e) =>
                              change((n) => {
                                n.features[i].bullets = e.target.value.split('\n')
                              })
                            }
                          />
                        </Field>
                      )}
                      <button
                        type="button"
                        onClick={() =>
                          change((n) => {
                            n[list].splice(i, 1)
                          })
                        }
                      >
                        Quitar elemento
                      </button>
                    </div>
                  ))}
                  {list === 'faq' || list === 'benefits' ? (
                    <button
                      type="button"
                      onClick={() =>
                        change((n) => {
                          n[list].push({ title: '', text: '' })
                        })
                      }
                    >
                      Agregar elemento
                    </button>
                  ) : (
                    defaults?.[list]
                      .filter((row) => !d[list].some((x) => 'id' in x && x.id === row.id))
                      .map((row) => (
                        <button
                          key={row.id}
                          type="button"
                          onClick={() =>
                            change((n) => {
                              if (list === 'features')
                                n.features.push(
                                  structuredClone(row) as WebsiteConfig['features'][number],
                                )
                              else
                                n.solutions.push(
                                  structuredClone(row) as WebsiteConfig['solutions'][number],
                                )
                            })
                          }
                        >
                          Restaurar {row.title}
                        </button>
                      ))
                  )}
                </details>
              ))}
            </>
          )}
          {tab === 'Planes' && (
            <>
              <p>
                Selecciona únicamente planes activos y visibles. Los DEMO e internos no se publican.
                Los precios y derechos se editan en el catálogo de planes, nunca aquí.
              </p>
              <ErrorNotice error={plans.error} />
              {plans.data?.data
                .filter(
                  (p) =>
                    p.conditions.visible && !/\b(demo|interno|internal)\b/i.test(p.conditions.name),
                )
                .map((p) => (
                  <label className="checkbox" key={p.public_id}>
                    <input
                      type="checkbox"
                      checked={(d.plan_ids ?? []).includes(p.public_id)}
                      onChange={(e) =>
                        change((n) => {
                          n.plan_ids = e.target.checked
                            ? [...(n.plan_ids ?? []), p.public_id]
                            : (n.plan_ids ?? []).filter((x) => x !== p.public_id)
                          if (n.featured_plan === p.public_id && !e.target.checked)
                            n.featured_plan = null
                        })
                      }
                    />
                    {p.conditions.name}
                  </label>
                ))}
              <div className="operation-toolbar">
                <button
                  type="button"
                  disabled={planPage === 1}
                  onClick={() => setPlanPage((p) => p - 1)}
                >
                  Anteriores
                </button>
                <span>Página {planPage}</span>
                <button
                  type="button"
                  disabled={!plans.data || planPage >= plans.data.meta.last_page}
                  onClick={() => setPlanPage((p) => p + 1)}
                >
                  Siguientes
                </button>
              </div>
              <Field label="Plan destacado">
                <select
                  value={d.featured_plan ?? ''}
                  onChange={(e) =>
                    change((n) => {
                      n.featured_plan = e.target.value || null
                    })
                  }
                >
                  <option value="">Sin destacado</option>
                  {(d.plan_ids ?? []).map((id) => (
                    <option key={id} value={id}>
                      {plans.data?.data.find((p) => p.public_id === id)?.conditions.name ?? id}
                    </option>
                  ))}
                </select>
              </Field>
              <Field label="Nota comercial de planes">
                <textarea
                  value={d.plan_note}
                  maxLength={1000}
                  onChange={(e) =>
                    change((n) => {
                      n.plan_note = e.target.value
                    })
                  }
                />
              </Field>
              <p>
                El catálogo vigente admite precios mensuales y anuales. Licencias permanentes o
                promociones automáticas dependen de futuras condiciones comerciales; no se simulan
                aquí.
              </p>
            </>
          )}
          {tab === 'Contacto' && (
            <>
              <div className="form-grid">
                {(['email', 'phone', 'whatsapp', 'hours'] as const).map((k) => (
                  <Field
                    key={k}
                    label={
                      {
                        email: 'Correo comercial',
                        phone: 'Teléfono comercial',
                        whatsapp: 'WhatsApp internacional, solo dígitos',
                        hours: 'Horarios de atención',
                      }[k]
                    }
                  >
                    <input
                      value={d.contact[k] ?? ''}
                      onChange={(e) =>
                        change((n) => {
                          n.contact[k] = e.target.value
                        })
                      }
                    />
                  </Field>
                ))}
              </div>
              <p>
                Deja vacío un canal que aún no esté habilitado. WhatsApp solo aparece con un número
                válido.
              </p>
              {d.contact.socials.map((s, i) => (
                <div className="form-grid" key={i}>
                  <Field label={`Nombre de red ${i + 1}`}>
                    <input
                      value={s.label}
                      onChange={(e) =>
                        change((n) => {
                          n.contact.socials[i].label = e.target.value
                        })
                      }
                    />
                  </Field>
                  <Field label={`URL de red ${i + 1}`}>
                    <input
                      type="url"
                      value={s.url}
                      onChange={(e) =>
                        change((n) => {
                          n.contact.socials[i].url = e.target.value
                        })
                      }
                    />
                  </Field>
                  <button
                    type="button"
                    onClick={() =>
                      change((n) => {
                        n.contact.socials.splice(i, 1)
                      })
                    }
                  >
                    Quitar red
                  </button>
                </div>
              ))}
              <button
                type="button"
                disabled={d.contact.socials.length >= 6}
                onClick={() =>
                  change((n) => {
                    n.contact.socials.push({ label: '', url: '' })
                  })
                }
              >
                Agregar red social
              </button>
            </>
          )}
          {tab === 'SEO y legales' && (
            <>
              <div className="form-grid">
                <Field label="Título SEO">
                  <input
                    value={d.seo.title}
                    maxLength={100}
                    onChange={(e) =>
                      change((n) => {
                        n.seo.title = e.target.value
                      })
                    }
                  />
                </Field>
                <Field label="Metadescripción">
                  <textarea
                    value={d.seo.description}
                    maxLength={300}
                    onChange={(e) =>
                      change((n) => {
                        n.seo.description = e.target.value
                      })
                    }
                  />
                </Field>
                <Field label="URL pública oficial, HTTPS">
                  <input
                    value={d.seo.site_url ?? ''}
                    type="url"
                    placeholder="Configurar solo cuando exista un dominio oficial"
                    onChange={(e) =>
                      change((n) => {
                        n.seo.site_url = e.target.value
                      })
                    }
                  />
                </Field>
                <label className="checkbox">
                  <input
                    type="checkbox"
                    checked={d.seo.indexable}
                    onChange={(e) =>
                      change((n) => {
                        n.seo.indexable = e.target.checked
                      })
                    }
                  />
                  Permitir indexación del sitio publicado
                </label>
              </div>
              <p>
                Publica únicamente textos legales aprobados. Los cambios quedan versionados en
                auditoría. Sin privacidad y tratamiento publicados, el formulario no recibe datos.
              </p>
              {(['privacy', 'terms', 'data_policy'] as const).map((k) => (
                <Field
                  key={k}
                  label={
                    {
                      privacy: 'Política de privacidad aprobada',
                      terms: 'Términos y condiciones aprobados',
                      data_policy: 'Tratamiento de datos aprobado',
                    }[k]
                  }
                >
                  <textarea
                    rows={8}
                    value={d.legal[k]}
                    maxLength={20000}
                    onChange={(e) =>
                      change((n) => {
                        n.legal[k] = e.target.value
                      })
                    }
                  />
                </Field>
              ))}
            </>
          )}
          <Field label="Motivo del cambio del sitio">
            <input name="reason" required minLength={5} maxLength={500} />
          </Field>
          <label className="checkbox">
            <input name="confirmed" type="checkbox" required />
            Confirmo que revisé el contenido y que los canales y textos legales que publique están
            aprobados.
          </label>
        </fieldset>
        {frozen && (
          <p>
            Operación sin confirmar. Reintenta exactamente los mismos datos; conserva este editor
            abierto.
          </p>
        )}
        <div className="operation-toolbar">
          <button type="submit" value="save" disabled={!canEdit || pending}>
            {frozen ? 'Reintentar operación' : 'Guardar borrador'}
          </button>
          {!frozen && (
            <button
              type="submit"
              value="publish"
              className="button primary"
              disabled={!canPublish || pending || dirty}
            >
              Publicar sitio
            </button>
          )}
          <button
            type="button"
            disabled={pending || !!frozen}
            onClick={async () => {
              const result = await query.refetch()
              if (result.data) {
                setDraft(result.data.data.draft)
                setRevision(result.data.data.revision)
                setDirty(false)
              }
            }}
          >
            Recargar versión
          </button>
        </div>
      </form>
    </section>
  )
}
