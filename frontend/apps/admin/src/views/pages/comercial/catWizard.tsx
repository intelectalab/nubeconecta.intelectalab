/**
 * Asistente «Nuevo servicio personalizado» (prototipo l.2356-2397): 6 pasos
 * (identidad, campos propios, precio, entrega y contrato, mapa y cliente,
 * venta) que crean un producto en GENPROD y, opcionalmente, una categoría.
 */
import { useEffect, useRef, useState } from 'react';
import { useTranslation } from 'react-i18next';
import i18n from '../../../i18n';
import { useApp } from '../../../app/context';
import { Icon } from '../../../components/Icon';
import { Modal } from '../../../components/Modal';
import { catCfg, CTPL, CYC, mgPct, moneyRaw, norm, TC } from '../../../data';
import type { Cur } from '../../../data';
import { allCats, catName, COMPS, CUSTOMCATS, FTYPES, G, GENPROD, LEGACY, SEES, WPROV, WSTEPS, type GenField, type GenProduct } from './catalogData';
import { html2txt, RichText } from './RichText';
import { MgChip } from './shared';

// Textos propios de la vista, co-ubicados en su espacio de nombres.
const NS = 'comercial-cat-wizard';
i18n.addResourceBundle('es', NS, {
  f_clientDomain: 'Dominio del cliente',
  task_kickoff: 'Reunión de inicio',
  task_execution: 'Ejecución',
  task_delivery: 'Entrega y conformidad',
  errServiceName: 'Ingrese el nombre del servicio.',
  errDupProduct: 'Ya existe un producto con ese nombre.',
  errCatName: 'Ingrese el nombre de la categoría.',
  errFieldLabel: 'Todos los campos necesitan una etiqueta.',
  errListOpts: 'Los campos de tipo lista necesitan opciones.',
  errPrice: 'Ingrese un precio mayor que 0.',
  errCost: 'Costo inválido.',
  errTask: 'Agregue al menos una tarea de entrega',
  noDirectCost: 'Sin costo directo',
  serviceName: 'Nombre del servicio *',
  phServiceName: 'Ej. Migración de sitio web',
  description: 'Descripción',
  serviceDesc: 'Descripción del servicio',
  category: 'Categoría',
  existingCat: 'Categoría existente',
  createCat: 'Crear categoría nueva',
  phCatName: 'Nombre de la categoría',
  newCatName: 'Nombre de la categoría nueva',
  fieldsIntro: 'Datos que se piden al contratar y que quedan en la ficha del servicio.',
  phLabel: 'Etiqueta',
  fieldLabel: 'Etiqueta del campo {{n}}',
  fieldType: 'Tipo del campo {{n}}',
  required: 'Obligatorio',
  removeField: 'Quitar campo {{n}}',
  phOptions: 'Opciones separadas por comas',
  fieldOptions: 'Opciones del campo {{n}}',
  noFields: 'Sin campos propios.',
  addField: 'Agregar campo',
  priceReq: 'Precio *',
  currency: 'Moneda',
  cycle: 'Ciclo',
  costOpt: 'Costo (US$, opcional)',
  providerOpt: 'Proveedor (opcional)',
  margin: 'Margen',
  deliveryTasks: 'Tareas de entrega',
  taskN: 'Tarea {{n}}',
  removeTask: 'Quitar tarea {{n}}',
  addTask: 'Agregar tarea',
  tasksNote: 'Al confirmarse un pedido se crean estas tareas en el tablero de Tareas.',
  needsContract: 'Requiere contrato firmado antes de entregar',
  contractTpl: 'Plantilla de contrato',
  mapComponent: 'Componente en el mapa de servicios',
  componentName: 'Nombre del componente',
  phComponent: 'Ej. Migración',
  clientSees: 'Qué ve el cliente en su portal',
  saleMode: 'Modalidad de venta',
  saleOnline: 'Venta en línea (se puede contratar desde la web y el portal)',
  saleQuote: 'Solo cotización (el botón abre una solicitud de cotización)',
  newSuffix: ' (nueva)',
  summaryCounts: '{{fields}} campos propios · {{tasks}} tareas',
  withContract: 'con contrato',
  withoutContract: 'sin contrato',
  summaryComponent: 'componente «{{name}}»',
  title: 'Nuevo servicio personalizado',
  stepOf: 'Paso {{n}} de {{total}}: {{name}}',
  cancel: 'Cancelar',
  prev: 'Anterior',
  next: 'Siguiente',
  saveService: 'Guardar servicio',
  steps: 'Pasos',
  'cy_Único': 'Único',
  cy_Mensual: 'Mensual',
  cy_Anual: 'Anual',
  'cy_Por hora': 'Por hora',
  'cy_Por consumo': 'Por consumo',
  ftype_Texto: 'Texto',
  'ftype_Número': 'Número',
  ftype_Lista: 'Lista',
  ftype_Fecha: 'Fecha',
  ftype_Archivo: 'Archivo',
  ftype_Casilla: 'Casilla',
  comp_Servidor: 'Servidor',
  'comp_Sitio web': 'Sitio web',
  comp_Correo: 'Correo',
  comp_Dominio: 'Dominio',
  comp_DNS: 'DNS',
  comp_CDN: 'CDN',
  'comp_Sistema a medida': 'Sistema a medida',
  comp_Otro: 'Otro',
  sees_Nombre: 'Nombre',
  sees_Precio: 'Precio',
  sees_Estado: 'Estado',
  'sees_Campos propios': 'Campos propios',
  'sees_Progreso de entrega': 'Progreso de entrega',
  'sees_Documentos y contrato': 'Documentos y contrato',
  wstep_Identidad: 'Identidad',
  'wstep_Campos propios': 'Campos propios',
  wstep_Precio: 'Precio',
  'wstep_Entrega y contrato': 'Entrega y contrato',
  'wstep_Mapa y cliente': 'Mapa y cliente',
  wstep_Venta: 'Venta',
  prov_Ninguno: 'Ninguno',
  'prov_Equipo interno': 'Equipo interno',
}, true, true);
i18n.addResourceBundle('en', NS, {
  f_clientDomain: 'Customer domain',
  task_kickoff: 'Kickoff meeting',
  task_execution: 'Execution',
  task_delivery: 'Delivery and sign-off',
  errServiceName: 'Enter the service name.',
  errDupProduct: 'A product with that name already exists.',
  errCatName: 'Enter the category name.',
  errFieldLabel: 'Every field needs a label.',
  errListOpts: 'List fields need options.',
  errPrice: 'Enter a price greater than 0.',
  errCost: 'Invalid cost.',
  errTask: 'Add at least one delivery task',
  noDirectCost: 'No direct cost',
  serviceName: 'Service name *',
  phServiceName: 'E.g. Website migration',
  description: 'Description',
  serviceDesc: 'Service description',
  category: 'Category',
  existingCat: 'Existing category',
  createCat: 'Create new category',
  phCatName: 'Category name',
  newCatName: 'New category name',
  fieldsIntro: 'Data requested at purchase time and kept on the service record.',
  phLabel: 'Label',
  fieldLabel: 'Label of field {{n}}',
  fieldType: 'Type of field {{n}}',
  required: 'Required',
  removeField: 'Remove field {{n}}',
  phOptions: 'Comma-separated options',
  fieldOptions: 'Options of field {{n}}',
  noFields: 'No custom fields.',
  addField: 'Add field',
  priceReq: 'Price *',
  currency: 'Currency',
  cycle: 'Cycle',
  costOpt: 'Cost (US$, optional)',
  providerOpt: 'Provider (optional)',
  margin: 'Margin',
  deliveryTasks: 'Delivery tasks',
  taskN: 'Task {{n}}',
  removeTask: 'Remove task {{n}}',
  addTask: 'Add task',
  tasksNote: 'When an order is confirmed, these tasks are created on the Tasks board.',
  needsContract: 'Requires a signed contract before delivery',
  contractTpl: 'Contract template',
  mapComponent: 'Component on the service map',
  componentName: 'Component name',
  phComponent: 'E.g. Migration',
  clientSees: 'What the customer sees in the portal',
  saleMode: 'Sales mode',
  saleOnline: 'Online sales (can be purchased from the website and the portal)',
  saleQuote: 'Quote only (the button opens a quote request)',
  newSuffix: ' (new)',
  summaryCounts: '{{fields}} custom fields · {{tasks}} tasks',
  withContract: 'with contract',
  withoutContract: 'without contract',
  summaryComponent: 'component “{{name}}”',
  title: 'New custom service',
  stepOf: 'Step {{n}} of {{total}}: {{name}}',
  cancel: 'Cancel',
  prev: 'Back',
  next: 'Next',
  saveService: 'Save service',
  steps: 'Steps',
  'cy_Único': 'One-time',
  cy_Mensual: 'Monthly',
  cy_Anual: 'Annual',
  'cy_Por hora': 'Hourly',
  'cy_Por consumo': 'Usage-based',
  ftype_Texto: 'Text',
  'ftype_Número': 'Number',
  ftype_Lista: 'List',
  ftype_Fecha: 'Date',
  ftype_Archivo: 'File',
  ftype_Casilla: 'Checkbox',
  comp_Servidor: 'Server',
  'comp_Sitio web': 'Website',
  comp_Correo: 'Email',
  comp_Dominio: 'Domain',
  comp_DNS: 'DNS',
  comp_CDN: 'CDN',
  'comp_Sistema a medida': 'Custom system',
  comp_Otro: 'Other',
  sees_Nombre: 'Name',
  sees_Precio: 'Price',
  sees_Estado: 'Status',
  'sees_Campos propios': 'Custom fields',
  'sees_Progreso de entrega': 'Delivery progress',
  'sees_Documentos y contrato': 'Documents and contract',
  wstep_Identidad: 'Identity',
  'wstep_Campos propios': 'Custom fields',
  wstep_Precio: 'Price',
  'wstep_Entrega y contrato': 'Delivery and contract',
  'wstep_Mapa y cliente': 'Map and customer',
  wstep_Venta: 'Sales',
  prov_Ninguno: 'None',
  'prov_Equipo interno': 'In-house team',
}, true, true);

interface Wiz {
  step: number;
  name: string;
  descHtml: string;
  catMode: 'existente' | 'nueva';
  cat: string;
  newCat: string;
  fields: (GenField & { opts: string })[];
  price: string;
  cur: Cur;
  cy: string;
  cost: string;
  prov: string;
  tasks: string[];
  contract: boolean;
  tpl: string;
  comp: string;
  compName: string;
  sees: string[];
  sale: 'online' | 'cotizacion';
}

export function WizardModal({ cat, onClose, onCreated }: { cat: string; onClose: () => void; onCreated: (p: GenProduct) => void }) {
  const { toast } = useApp();
  const { t } = useTranslation(NS);
  /* Etiqueta visible de un valor fijo del catálogo; el valor guardado no cambia. */
  const lbl = (prefix: string, v: string) => t(`${prefix}_${v}`, { defaultValue: v });
  const [w, setW] = useState<Wiz>(() => ({
    step: 0, name: '', descHtml: '', catMode: 'existente', cat: cat && !LEGACY.includes(cat) ? cat : 'personalizados', newCat: '',
    fields: [{ l: t('f_clientDomain'), t: 'Texto', req: true, opts: '' }], price: '', cur: 'PEN', cy: 'Único', cost: '', prov: '',
    tasks: [t('task_kickoff'), t('task_execution'), t('task_delivery')], contract: true, tpl: 'Contrato marco de servicios TI', comp: 'Otro', compName: '',
    sees: ['Nombre', 'Precio', 'Estado', 'Progreso de entrega'], sale: 'cotizacion',
  }));
  const [e, setE] = useState<Record<string, string>>({});
  const body = useRef<HTMLDivElement>(null);
  const focusLast = useRef<string | null>(null);
  const up = (p: Partial<Wiz>) => setW((x) => ({ ...x, ...p }));

  /* Al cambiar de paso, enfocar el primer control; tras agregar, el último */
  useEffect(() => {
    const b = body.current;
    if (!b) return;
    if (focusLast.current) {
      const l = b.querySelectorAll<HTMLElement>(focusLast.current);
      focusLast.current = null;
      l[l.length - 1]?.focus();
      return;
    }
    b.querySelector<HTMLElement>('input,select,textarea,[contenteditable="true"]')?.focus();
  }, [w.step, w.fields.length, w.tasks.length]);

  const valid = (): boolean => {
    const er: Record<string, string> = {};
    if (w.step === 0) {
      if (!w.name.trim()) er.name = t('errServiceName');
      else if (GENPROD.some((g) => norm(g.name) === norm(w.name.trim()))) er.name = t('errDupProduct');
      if (w.catMode === 'nueva' && !w.newCat.trim()) er.newCat = t('errCatName');
    }
    if (w.step === 1) {
      if (w.fields.some((f) => !f.l.trim())) er.fields = t('errFieldLabel');
      else if (w.fields.some((f) => f.t === 'Lista' && !f.opts.trim())) er.fields = t('errListOpts');
    }
    if (w.step === 2) {
      if (!(+w.price > 0)) er.price = t('errPrice');
      if (w.cost !== '' && !(+w.cost >= 0)) er.cost = t('errCost');
    }
    if (w.step === 3 && !w.tasks.filter((x) => x.trim()).length) {
      toast(t('errTask'), '', 'err');
      return false;
    }
    setE(er);
    if (Object.keys(er).length) {
      window.setTimeout(() => body.current?.querySelector<HTMLElement>('[aria-invalid="true"]')?.focus(), 0);
      return false;
    }
    return true;
  };
  const next = () => valid() && up({ step: w.step + 1 });
  const save = () => {
    let c = w.cat;
    if (w.catMode === 'nueva') {
      c = 'c-' + norm(w.newCat).replace(/[^a-z0-9]+/g, '-');
      if (!CUSTOMCATS.find((x) => x.id === c)) CUSTOMCATS.push({ id: c, n: w.newCat.trim(), custom: true });
    }
    const desc = html2txt(w.descHtml).split('\n')[0] || '';
    const n = G(c, w.name.trim(), desc.trim() || 'Servicio personalizado', +w.price, w.cy, +w.cost || 0, w.prov || 'Equipo interno', w.sale, 0, {
      custom: true, descHtml: w.descHtml, cur: w.cur, fields: w.fields.map((f) => ({ ...f })), tasks: w.tasks.filter((x) => x.trim()), contract: w.contract, tpl: w.tpl, comp: w.comp, compName: w.compName || w.name, sees: w.sees,
    });
    GENPROD.push(n);
    onCreated(n);
  };

  const p = +w.price || 0;
  const cst = (+w.cost || 0) * (w.cur === 'PEN' ? TC : 1);
  const mg = cst ? <MgChip m={mgPct(p, cst)} min={catCfg.minMg} /> : <span className="sub">{t('noDirectCost')}</span>;
  const setField = (k: number, patch: Partial<GenField & { opts: string }>) => up({ fields: w.fields.map((f, i) => (i === k ? { ...f, ...patch } : f)) });

  let content;
  if (w.step === 0)
    content = (
      <div className="form-grid">
        <label className="field full">
          {t('serviceName')}
          <input className="input" value={w.name} placeholder={t('phServiceName')} aria-invalid={!!e.name} onChange={(ev) => up({ name: ev.target.value })} />
          <span className="err">{e.name || ''}</span>
        </label>
        <div className="field full">
          {t('description')}
          <RichText initial={w.descHtml} label={t('serviceDesc')} min={100} mini onChange={(h) => setW((x) => ({ ...x, descHtml: h }))} />
        </div>
        <fieldset className="fset full">
          <legend>{t('category')}</legend>
          <label className="check">
            <input type="radio" name="wzcm" checked={w.catMode === 'existente'} onChange={() => up({ catMode: 'existente' })} />
            {t('existingCat')}
          </label>
          {w.catMode === 'existente' ? (
            <select className="select" aria-label={t('existingCat')} value={w.cat} onChange={(ev) => up({ cat: ev.target.value })}>
              {allCats()
                .filter((c) => !LEGACY.includes(c.id))
                .map((c) => (
                  <option key={c.id} value={c.id}>
                    {c.n}
                  </option>
                ))}
            </select>
          ) : null}
          <label className="check">
            <input type="radio" name="wzcm" checked={w.catMode === 'nueva'} onChange={() => up({ catMode: 'nueva' })} />
            {t('createCat')}
          </label>
          {w.catMode === 'nueva' ? (
            <input className="input" value={w.newCat} placeholder={t('phCatName')} aria-label={t('newCatName')} aria-invalid={!!e.newCat} onChange={(ev) => up({ newCat: ev.target.value })} />
          ) : null}
          <span className="err">{e.newCat || ''}</span>
        </fieldset>
      </div>
    );
  else if (w.step === 1)
    content = (
      <>
        <p style={{ margin: 0, fontSize: 13, color: 'var(--muted)' }}>{t('fieldsIntro')}</p>
        <div className="wz-fields">
          {w.fields.length ? (
            w.fields.map((f, k) => (
              <div className="wz-f" key={k}>
                <input className="input wz-l" value={f.l} placeholder={t('phLabel')} aria-label={t('fieldLabel', { n: k + 1 })} aria-invalid={!!e.fields && !f.l.trim()} onChange={(ev) => setField(k, { l: ev.target.value })} />
                <select className="select" aria-label={t('fieldType', { n: k + 1 })} value={f.t} onChange={(ev) => setField(k, { t: ev.target.value })}>
                  {FTYPES.map((x) => (
                    <option key={x} value={x}>{lbl('ftype', x)}</option>
                  ))}
                </select>
                <label className="check">
                  <input type="checkbox" checked={f.req} onChange={(ev) => setField(k, { req: ev.target.checked })} />
                  {t('required')}
                </label>
                <button type="button" className="btn sm icon" aria-label={t('removeField', { n: k + 1 })} onClick={() => up({ fields: w.fields.filter((_, i) => i !== k) })}>
                  <Icon name="trash" size="sm" />
                </button>
                {f.t === 'Lista' ? (
                  <input className="input wz-opts" value={f.opts} placeholder={t('phOptions')} aria-label={t('fieldOptions', { n: k + 1 })} aria-invalid={!!e.fields && !f.opts.trim()} onChange={(ev) => setField(k, { opts: ev.target.value })} />
                ) : null}
              </div>
            ))
          ) : (
            <p className="sub">{t('noFields')}</p>
          )}
        </div>
        <button
          type="button"
          className="btn sm"
          onClick={() => {
            focusLast.current = '.wz-l';
            up({ fields: [...w.fields, { l: '', t: 'Texto', req: false, opts: '' }] });
          }}
        >
          <Icon name="plus" size="sm" />
          {t('addField')}
        </button>
        <span className="err">{e.fields || ''}</span>
      </>
    );
  else if (w.step === 2)
    content = (
      <div className="form-grid">
        <label className="field">
          {t('priceReq')}
          <input className="input" type="number" min={0} step="0.1" value={w.price} aria-invalid={!!e.price} onChange={(ev) => up({ price: ev.target.value })} />
          <span className="err">{e.price || ''}</span>
        </label>
        <label className="field">
          {t('currency')}
          <select className="select" value={w.cur} onChange={(ev) => up({ cur: ev.target.value as Cur })}>
            <option value="PEN">S/</option>
            <option value="USD">US$</option>
          </select>
        </label>
        <label className="field">
          {t('cycle')}
          <select className="select" value={w.cy} onChange={(ev) => up({ cy: ev.target.value })}>
            {CYC.map((x) => (
              <option key={x} value={x}>{lbl('cy', x)}</option>
            ))}
          </select>
        </label>
        <label className="field">
          {t('costOpt')}
          <input className="input" type="number" min={0} step="0.01" value={w.cost} aria-invalid={!!e.cost} onChange={(ev) => up({ cost: ev.target.value })} />
          <span className="err">{e.cost || ''}</span>
        </label>
        <label className="field full">
          {t('providerOpt')}
          <select className="select" value={w.prov} onChange={(ev) => up({ prov: ev.target.value })}>
            {WPROV.map((o) => {
              const [v, l] = Array.isArray(o) ? o : [o, o];
              return (
                <option key={v} value={v}>
                  {lbl('prov', l)}
                </option>
              );
            })}
          </select>
        </label>
        <div className="field full">
          {t('margin')}
          <div className="mg-live" aria-live="polite">
            {mg}
          </div>
        </div>
      </div>
    );
  else if (w.step === 3)
    content = (
      <>
        <h3 className="fs">{t('deliveryTasks')}</h3>
        <ol className="blk-list">
          {w.tasks.map((task, k) => (
            <li key={k}>
              <span className="blk-n">{k + 1}</span>
              <div className="grow">
                <input className="input sm wz-t" value={task} aria-label={t('taskN', { n: k + 1 })} onChange={(ev) => up({ tasks: w.tasks.map((x, i) => (i === k ? ev.target.value : x)) })} />
              </div>
              <button type="button" className="btn sm icon" aria-label={t('removeTask', { n: k + 1 })} onClick={() => up({ tasks: w.tasks.filter((_, i) => i !== k) })}>
                <Icon name="trash" size="sm" />
              </button>
            </li>
          ))}
        </ol>
        <button
          type="button"
          className="btn sm"
          onClick={() => {
            focusLast.current = '.wz-t';
            up({ tasks: [...w.tasks, ''] });
          }}
        >
          <Icon name="plus" size="sm" />
          {t('addTask')}
        </button>
        <div className="note">
          <Icon name="info" size="sm" />
          <span>{t('tasksNote')}</span>
        </div>
        <label className="check">
          <input type="checkbox" checked={w.contract} onChange={(ev) => up({ contract: ev.target.checked })} />
          {t('needsContract')}
        </label>
        {w.contract ? (
          <label className="field">
            {t('contractTpl')}
            <select className="select" value={w.tpl} onChange={(ev) => up({ tpl: ev.target.value })}>
              {CTPL.map((c) => (
                <option key={c.id}>{c.n}</option>
              ))}
            </select>
          </label>
        ) : null}
      </>
    );
  else if (w.step === 4)
    content = (
      <div className="form-grid">
        <label className="field">
          {t('mapComponent')}
          <select className="select" value={w.comp} onChange={(ev) => up({ comp: ev.target.value })}>
            {COMPS.map((x) => (
              <option key={x} value={x}>{lbl('comp', x)}</option>
            ))}
          </select>
        </label>
        <label className="field">
          {t('componentName')}
          <input className="input" value={w.compName} placeholder={w.name || t('phComponent')} onChange={(ev) => up({ compName: ev.target.value })} />
        </label>
        <fieldset className="fset full">
          <legend>{t('clientSees')}</legend>
          {SEES.map((x) => (
            <label className="check" key={x}>
              <input type="checkbox" checked={w.sees.includes(x)} onChange={(ev) => up({ sees: ev.target.checked ? [...w.sees, x] : w.sees.filter((y) => y !== x) })} />
              {lbl('sees', x)}
            </label>
          ))}
        </fieldset>
      </div>
    );
  else
    content = (
      <>
        <fieldset className="fset">
          <legend>{t('saleMode')}</legend>
          <label className="check">
            <input type="radio" name="wzs" checked={w.sale === 'online'} onChange={() => up({ sale: 'online' })} />
            {t('saleOnline')}
          </label>
          <label className="check">
            <input type="radio" name="wzs" checked={w.sale === 'cotizacion'} onChange={() => up({ sale: 'cotizacion' })} />
            {t('saleQuote')}
          </label>
        </fieldset>
        <div className="note">
          <div>
            <b>{w.name}</b> · {w.catMode === 'nueva' ? w.newCat + t('newSuffix') : catName(w.cat)}
            <br />
            {w.price ? moneyRaw(+w.price, w.cur) : '—'} · {lbl('cy', w.cy)} · {t('summaryCounts', { fields: w.fields.length, tasks: w.tasks.length })} · {w.contract ? t('withContract') : t('withoutContract')} · {t('summaryComponent', { name: w.compName || lbl('comp', w.comp) })}
          </div>
        </div>
      </>
    );

  const lastStep = w.step === WSTEPS.length - 1;
  return (
    <Modal
      open
      wide
      onClose={onClose}
      title={t('title')}
      sub={t('stepOf', { n: w.step + 1, total: WSTEPS.length, name: lbl('wstep', WSTEPS[w.step]) })}
      bare
      footer={
        <>
          <button type="button" className="btn" onClick={onClose}>
            {t('cancel')}
          </button>
          {w.step ? (
            <button type="button" className="btn" onClick={() => up({ step: w.step - 1 })}>
              <Icon name="cl" size="sm" />
              {t('prev')}
            </button>
          ) : null}
          {!lastStep ? (
            <button type="button" className="btn primary" onClick={next}>
              {t('next')}
              <Icon name="cr" size="sm" />
            </button>
          ) : (
            <button type="button" className="btn success" onClick={save}>
              <Icon name="check" size="sm" />
              {t('saveService')}
            </button>
          )}
        </>
      }
    >
      <ol className="stepper" aria-label={t('steps')}>
        {WSTEPS.map((n, k) => (
          <li key={n} className={k < w.step ? 'done' : k === w.step ? 'cur' : ''} aria-current={k === w.step ? 'step' : undefined}>
            <span>{k < w.step ? '✓' : k + 1}</span>
            {lbl('wstep', n)}
          </li>
        ))}
      </ol>
      <div className="modal-b" ref={body}>
        {content}
      </div>
    </Modal>
  );
}
