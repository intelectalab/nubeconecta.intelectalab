import { useTranslation } from 'react-i18next';
import i18n from '../../i18n';
import { useEffect, useMemo, useState, type FormEvent } from 'react';
import { isProblem, type Task, type TaskInput, type TaskPriority, type TaskStatus } from '@hub/api';
import { useApp } from '../../app/context';
import { filterParam, parseFilterParam } from '../../app/filterParam';
import type { ViewProps } from '../../app/routes';
import { DataTable, type Column } from '../../components/DataTable';
import { Icon } from '../../components/Icon';
import { Modal } from '../../components/Modal';
import { Chip, EmptyState, Note, PageHead, SearchBox, Select, Skeleton, StatLine, Toolbar } from '../../components/ui';
import { errorText, fDate, useCan, useLoad, useLookups } from './clientes/shared';
import { CustomerSearch } from './clientes/CustomerSearch';
import { TASK_PRIORITY_CHIP, TASK_PRIORITY_LABEL, TASK_STATUS_CHIP, TASK_STATUS_LABEL, workApi } from './tareas/shared';

// Textos propios de la vista, co-ubicados en su espacio de nombres.
const NS = 'tareas-view';
i18n.addResourceBundle('es', NS, {
  st_todo: 'Por hacer',
  st_in_progress: 'En curso',
  st_blocked: 'Bloqueada',
  st_in_review: 'En revisión',
  st_done: 'Hecha',
  st_cancelled: 'Cancelada',
  pr_critical: 'Crítica',
  pr_high: 'Alta',
  pr_medium: 'Media',
  pr_low: 'Baja',
  reloaded: 'Tarea recargada',
  updateFailed: 'No se pudo actualizar',
  deleteTitle: 'Eliminar tarea',
  deleteAsk: '¿Eliminar {{name}}?',
  delete: 'Eliminar',
  deleted: 'Tarea eliminada',
  number: 'Número',
  task: 'Tarea',
  priority: 'Prioridad',
  status: 'Estado',
  assignee: 'Responsable',
  reassign: 'Reasignar {{number}}',
  assigned: 'Tarea asignada',
  unassignedDone: 'Tarea desasignada',
  unassigned: 'Sin asignar',
  due: 'Vencimiento',
  actions: 'Acciones',
  moveLabel: 'Mover {{number}} a otro estado',
  statusChanged: 'Tarea: {{status}}',
  moveTo: 'Mover a…',
  edit: 'Editar',
  approved: 'Tarea aprobada',
  approve: 'Aprobar',
  operation: 'Operación',
  title: 'Tareas',
  sub: 'Trabajo interno del equipo y su avance.',
  newTask: 'Nueva tarea',
  todo: 'Por hacer',
  inProgress: 'En progreso',
  blocked: 'Bloqueadas',
  inReview: 'En revisión',
  loading: 'Cargando…',
  onPage: '{{n}} en esta página',
  search: 'Buscar tareas',
  searchPh: 'Buscar…',
  allStatuses: 'Todos los estados',
  allPriorities: 'Todas las prioridades',
  allAssignees: 'Todos los responsables',
  loadError: 'No se pudo cargar:',
  retry: 'Reintentar',
  empty: 'Sin tareas',
  emptyText: 'No hay tareas que coincidan con los filtros.',
  prev: 'Anterior',
  next: 'Siguiente',
  updated: 'Tarea actualizada',
  created: 'Tarea creada',
  reload: '{{error}} Recargue la tarea.',
  editTitle: 'Editar {{number}}',
  titleReq: 'Título*',
  description: 'Descripción',
  deadline: 'Fecha límite',
  billable: 'Facturable',
  requiresApproval: 'Requiere aprobación',
  sensitive: 'Sensible',
  cancel: 'Cancelar',
  save: 'Guardar',
}, true, true);
i18n.addResourceBundle('en', NS, {
  st_todo: 'To do',
  st_in_progress: 'In progress',
  st_blocked: 'Blocked',
  st_in_review: 'In review',
  st_done: 'Done',
  st_cancelled: 'Cancelled',
  pr_critical: 'Critical',
  pr_high: 'High',
  pr_medium: 'Medium',
  pr_low: 'Low',
  reloaded: 'Task reloaded',
  updateFailed: 'Could not update',
  deleteTitle: 'Delete task',
  deleteAsk: 'Delete {{name}}?',
  delete: 'Delete',
  deleted: 'Task deleted',
  number: 'Number',
  task: 'Task',
  priority: 'Priority',
  status: 'Status',
  assignee: 'Assignee',
  reassign: 'Reassign {{number}}',
  assigned: 'Task assigned',
  unassignedDone: 'Task unassigned',
  unassigned: 'Unassigned',
  due: 'Due date',
  actions: 'Actions',
  moveLabel: 'Move {{number}} to another status',
  statusChanged: 'Task: {{status}}',
  moveTo: 'Move to…',
  edit: 'Edit',
  approved: 'Task approved',
  approve: 'Approve',
  operation: 'Operations',
  title: 'Tasks',
  sub: 'Internal team work and its progress.',
  newTask: 'New task',
  todo: 'To do',
  inProgress: 'In progress',
  blocked: 'Blocked',
  inReview: 'In review',
  loading: 'Loading…',
  onPage: '{{n}} on this page',
  search: 'Search tasks',
  searchPh: 'Search…',
  allStatuses: 'All statuses',
  allPriorities: 'All priorities',
  allAssignees: 'All assignees',
  loadError: 'Could not load:',
  retry: 'Retry',
  empty: 'No tasks',
  emptyText: 'No tasks match the filters.',
  prev: 'Previous',
  next: 'Next',
  updated: 'Task updated',
  created: 'Task created',
  reload: '{{error}} Reload the task.',
  editTitle: 'Edit {{number}}',
  titleReq: 'Title*',
  description: 'Description',
  deadline: 'Deadline',
  billable: 'Billable',
  requiresApproval: 'Requires approval',
  sensitive: 'Sensitive',
  cancel: 'Cancel',
  save: 'Save',
}, true, true);
const tr = (key: string, opts?: Record<string, unknown>): string => String(i18n.t(key, { ns: NS, ...opts }));

const statuses=Object.keys(TASK_STATUS_LABEL) as TaskStatus[];const priorities=Object.keys(TASK_PRIORITY_LABEL) as TaskPriority[];const transitions:Record<TaskStatus,TaskStatus[]>={todo:['in_progress','blocked','cancelled'],in_progress:['blocked','in_review','done','todo','cancelled'],blocked:['in_progress','cancelled'],in_review:['in_progress','done','cancelled'],done:['in_progress'],cancelled:[]};
export default function TareasView({param}:ViewProps){
 useTranslation(NS);
 const {toast,dialogs}=useApp();const can=useCan();const {staff}=useLookups();const [status,S]=useState('');const [priority,P]=useState('');const [assignee,A]=useState('');const [q,Q]=useState('');const [cursor,C]=useState<string|null>(null);const [reload,R]=useState(0);const [form,F]=useState<Task|null|'new'>(null);const filter=useMemo(()=>({status:status as TaskStatus|'',priority:priority as TaskPriority|'',assignee_id:assignee||undefined}),[status,priority,assignee]);const res=useLoad(()=>workApi.list({filter,q:q||undefined,cursor,size:25,sort:'-created_at'}),[filter,q,cursor,reload]);const summary=useLoad(()=>workApi.summary(),[reload]);const s=summary.data;const rows=res.data?.data??[];const meta=res.data?.meta;const refresh=()=>R(x=>x+1);
 // Un token f~ (de un tile) aplica el filtro de estado.
 useEffect(()=>{const f=parseFilterParam(param);if(!f)return;S(statuses.includes(f.status as TaskStatus)?f.status:'');C(null);},[param]);
 const action=async(t:Task,fn:()=>Promise<unknown>,label:string)=>{try{await fn();toast(label,t.number);refresh()}catch(e){if(isProblem(e)&&e.status===409){refresh();toast(tr('reloaded'),errorText(e),'warn')}else toast(tr('updateFailed'),errorText(e),'err')}};
 const remove=(t:Task)=>dialogs.confirm({title:tr('deleteTitle'),body:<p>{tr('deleteAsk',{name:`${t.number} · ${t.title}`})}</p>,okLabel:tr('delete'),onOk:()=>action(t,()=>workApi.remove(t.id,t.version),tr('deleted'))});
 const cols:Column<Task>[]=[{key:'number',header:tr('number'),className:'mono nw',render:t=>t.number},{key:'title',header:tr('task'),className:'strong',render:t=><><button type="button" className="rowlink" onClick={()=>F(t)}>{t.title}</button>{t.description?<div className="sub">{t.description}</div>:null}</>},{key:'priority',header:tr('priority'),render:t=><Chip kind={TASK_PRIORITY_CHIP[t.priority]}>{tr(`pr_${t.priority}`)}</Chip>},{key:'status',header:tr('status'),render:t=><Chip kind={TASK_STATUS_CHIP[t.status]}>{tr(`st_${t.status}`)}</Chip>},{key:'assignee',header:tr('assignee'),render:t=>can('work.task.update')?<Select label={tr('reassign',{number:t.number})} value={t.assignee_id??''} onChange={v=>void action(t,()=>workApi.assign(t.id,t.version,v||null),v?tr('assigned'):tr('unassignedDone'))} options={[['',tr('unassigned')],...staff.map(s=>[s.id,s.name] as [string,string])]} />:(t.assignee?.name??'—')},{key:'due',header:tr('due'),className:'nw',render:t=>fDate(t.due_at)},{key:'actions',header:tr('actions'),align:'r',render:t=><div style={{display:'flex',gap:5,justifyContent:'flex-end',alignItems:'center'}}>{can('work.task.update')?<><Select value="" label={tr('moveLabel',{number:t.number})} onChange={v=>void action(t,()=>workApi.changeStatus(t.id,t.version,v as TaskStatus),tr('statusChanged',{status:tr(`st_${v}`)}))} options={[['',tr('moveTo')],...transitions[t.status].map(s=>[s,tr(`st_${s}`)] as [string,string])]} /> <button className="btn sm" onClick={()=>F(t)}>{tr('edit')}</button></>:null}{t.requires_approval&&!t.approved_at&&can('work.task.approve')?<button className="btn sm success" onClick={()=>void action(t,()=>workApi.approve(t.id,t.version),tr('approved'))}>{tr('approve')}</button>:null}{can('work.task.delete')?<button className="btn sm danger" onClick={()=>remove(t)}>{tr('delete')}</button>:null}</div>}];
 return <><PageHead crumbs={[[ tr('operation'),'tareas' ],[tr('title')]]} title={tr('title')} sub={tr('sub')} actions={can('work.task.create')?<button className="btn primary" onClick={()=>F('new')}><Icon name="plus" size="sm"/> {tr('newTask')}</button>:null}/>{s?<StatLine items={[{label:tr('title'),value:s.total,to:'tareas',param:filterParam({})},{label:tr('todo'),value:s.todo,to:'tareas',param:filterParam({status:'todo'})},{label:tr('inProgress'),value:s.in_progress,tone:'info',to:'tareas',param:filterParam({status:'in_progress'})},{label:tr('blocked'),value:s.blocked,tone:'danger',to:'tareas',param:filterParam({status:'blocked'})},{label:tr('inReview'),value:s.in_review,tone:'warn',to:'tareas',param:filterParam({status:'in_review'})}]} />:null}<section className="card"><Toolbar count={res.loading?tr('loading'):tr('onPage',{n:`${rows.length}${meta?.has_more?'+':''}`})}><SearchBox label={tr('search')} placeholder={tr('searchPh')} value={q} onChange={v=>{Q(v);C(null)}}/><Select label={tr('status')} value={status} onChange={v=>{S(v);C(null)}} options={[['',tr('allStatuses')],...statuses.map(s=>[s,tr(`st_${s}`)] as [string,string])]} /><Select label={tr('priority')} value={priority} onChange={v=>{P(v);C(null)}} options={[['',tr('allPriorities')],...priorities.map(p=>[p,tr(`pr_${p}`)] as [string,string])]} /><Select label={tr('assignee')} value={assignee} onChange={v=>{A(v);C(null)}} options={[['',tr('allAssignees')],...staff.map(s=>[s.id,s.name] as [string,string])]} /></Toolbar>{res.error?<div className="card-b"><Note kind="warn">{tr('loadError')} {errorText(res.error)} <button className="btn sm" onClick={res.reload}>{tr('retry')}</button></Note></div>:res.loading&&!res.data?<Skeleton variant="table" rows={5}/>:!rows.length?<EmptyState title={tr('empty')} text={tr('emptyText')}/>:<><DataTable columns={cols} rows={rows} rowKey={t=>t.id} caption={tr('title')}/><div className="card-b" style={{display:'flex',justifyContent:'flex-end',gap:8}}><button className="btn sm" disabled={res.loading||!meta?.prev_cursor} onClick={()=>C(meta?.prev_cursor??null)}>{tr('prev')}</button><button className="btn sm" disabled={res.loading||!meta?.next_cursor} onClick={()=>C(meta?.next_cursor??null)}>{tr('next')}</button></div></>}</section>{form?<TaskForm task={form==='new'?undefined:form} onClose={()=>F(null)} onSaved={()=>{F(null);refresh()}}/>:null}</>;
}
function TaskForm({task,onClose,onSaved}:{task?:Task;onClose:()=>void;onSaved:()=>void}){useTranslation(NS);const {toast}=useApp();const {staff}=useLookups();const [title,T]=useState(task?.title??'');const [description,D]=useState(task?.description??'');const [priority,P]=useState<TaskPriority>(task?.priority??'medium');const [due,U]=useState(task?.due_at?.slice(0,10)??'');const [assignee,A]=useState(task?.assignee_id??'');const [customer,C]=useState(task?.customer_id??'');const [billable,B]=useState(task?.is_billable??false);const [approval,R]=useState(task?.requires_approval??false);const [sensitive,S]=useState(task?.is_sensitive??false);const [msg,M]=useState('');const [busy,G]=useState(false);
 const submit=async(e:FormEvent)=>{e.preventDefault();G(true);const input:TaskInput={title:title.trim(),description:description||null,priority,due_at:due||null,assignee_id:assignee||null,customer_id:customer||null,is_billable:billable,requires_approval:approval,is_sensitive:sensitive};try{if(task)await workApi.update(task.id,task.version,input);else await workApi.create(input);toast(task?tr('updated'):tr('created'),title);onSaved()}catch(err){if(isProblem(err)&&err.status===409)M(tr('reload',{error:errorText(err)}));else M(errorText(err))}finally{G(false)}};
 return <Modal open wide bare onClose={onClose} title={task?tr('editTitle',{number:task.number}):tr('newTask')}><form className="modal-b" onSubmit={e=>void submit(e)}><div className="form-grid"><label className="field full">{tr('titleReq')}<input required className="input" value={title} onChange={e=>T(e.target.value)}/></label><label className="field full">{tr('description')}<textarea className="input" value={description} onChange={e=>D(e.target.value)}/></label><label className="field">{tr('priority')}<select className="select" value={priority} onChange={e=>P(e.target.value as TaskPriority)}>{priorities.map(p=><option key={p} value={p}>{tr(`pr_${p}`)}</option>)}</select></label><label className="field">{tr('deadline')}<input className="input" type="date" value={due} onChange={e=>U(e.target.value)}/></label><label className="field">{tr('assignee')}<select className="select" value={assignee} onChange={e=>A(e.target.value)}><option value="">{tr('unassigned')}</option>{staff.map(s=><option key={s.id} value={s.id}>{s.name}</option>)}</select></label><CustomerSearch value={customer} onChange={v=>C(v??'')}/><label className="field"><span><input type="checkbox" checked={billable} onChange={e=>B(e.target.checked)}/> {tr('billable')}</span></label><label className="field"><span><input type="checkbox" checked={approval} onChange={e=>R(e.target.checked)}/> {tr('requiresApproval')}</span></label><label className="field"><span><input type="checkbox" checked={sensitive} onChange={e=>S(e.target.checked)}/> {tr('sensitive')}</span></label></div><div className="err" role="alert">{msg}</div><div className="modal-f"><button type="button" className="btn" onClick={onClose}>{tr('cancel')}</button><button className="btn primary" disabled={busy}>{tr('save')}</button></div></form></Modal>;
}
