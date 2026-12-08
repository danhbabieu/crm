import {EntryDialog} from './EntryDialog'
import { useEffect, useRef, useState } from 'react'
import type { FormEvent, ReactNode } from 'react'
import { apiFetch } from '../http'

const money = (n:number) => new Intl.NumberFormat('vi-VN').format(n)+' ₫'
const accounts:Record<string,string> = {CASH:'Tiền mặt',BANK:'Tài khoản kinh doanh'}
const stages:Record<string,string> = {ACTIVE:'Đang theo dõi',CANCELLED:'Đã hủy trước giao',WAITING:'Đã chốt · chờ giao',TRANSIT:'Đang giao',PENDING_MONEY:'Báo nộp chờ nhận',DELIVERED:'Đã giao · chờ đối soát tiền',COMPLETE:'Hoàn tất',FAILED:'Giao thất bại',RETURNED:'Hàng hoàn',REVIEW:'Đối soát đơn cũ'}
const kinds:Record<string,string> = {MAINT_PAYOUT:'Chi công thợ',OWNER_PAYMENT:'Bàn giao Người làm thuê',DEPOSIT:'Khách trả trước',OPENING:'Số dư đầu kỳ',INCOME:'Thu',EXPENSE:'Chi',TRANSFER:'Chuyển quỹ',REVERSAL:'Điều chỉnh',RECEIPT:'Thu tiền đơn',REFUND:'Hoàn tiền'}
type Person = {id:number;name:string}
type Report = {actual:number|null;giver:string|null;receiver:string|null;receiver_id:number|null;parent_report_id:number|null;id:number;amount:number;account:string;status:string;author:string}
type Row = {collection_total?:number|null;products?:{id:number;code:string;name:string;cover_media_id:string|null;rod_count:number|null;hammer_count:number|null;dimensions:unknown}[];collection?:string;driver_id?:number;method?:string;net_due?:number|null;lines?:{id:number;label:string;accessories:string[];returned:boolean;modern:boolean;credit:number|null;refund:number}[];can_cancel:boolean;agreed_total?:number|null;deposits?:number;activity?:{delegated?:boolean;id:number;at:string;body:string;name:string;amount:number|null}[];id:number;stage:string|null;seller:string;driver:string|null;items:string[];can_act:boolean;can_ship:boolean;name?:string;address?:string;phone?:string;cod?:number|null;received?:number;reports?:Report[];zero_verified?:boolean;confirmed_at:string;sold_at:string|null}
type Page<T> = {data:T[];next_page_url:string|null}
type Board = {statistics:{id:number;name:string;confirmed:number;cancelled:number}[];overdue_count:number;bus_driver_id:number|null;viewer_id:number;givers:Person[];receivers:Person[];orders:Page<Row>;drivers:{id:number;name:string}[]}
type Entry = {created_at:string;balance_after:number;recipient:string|null;id:number;account:string;other_account:string|null;kind:string;amount:number;author:string;memo:string;booked_on:string;order_id:number|null;reversed_by:number|null}
type Book = {people:Person[];counts:{id:number;booked_on:string;account:string;actual:number;difference:number}[];batches:{id:number;account:string;total_amount:number}[];accounts:{code:string;opened_at:string|null;balance:number}[];entries:Page<Entry>}

function usePage<T>(url:string) {
  const [result,setResult] = useState<{url:string;version:number;body:T}|null>(null)
  const [error,setError] = useState('')
  const [version,setVersion] = useState(0)
  useEffect(()=>{
    const controller = new AbortController()

    void apiFetch(url,{signal:controller.signal,cache:'no-store'}).then(async response=>{
      if (!response.ok) throw new Error()
      const body=await response.json()
      if (!controller.signal.aborted) {setResult({url,version,body});setError('')}
    }).catch(()=>{if(!controller.signal.aborted)setError('Chưa tải được dữ liệu. Bấm tải lại để thử lại.')})
    return ()=>controller.abort()
  },[url,version])
  return {data:result?.url===url && result.version===version ? result.body : null,error,reload:()=>setVersion(v=>v+1)}
}
function Command({url,values,label,children,done}:{url:string;values:Record<string,unknown>;label:string;children?:ReactNode;done:()=>void}) {
  const key=useRef('')
  const [busy,setBusy]=useState(false)
  const [error,setError]=useState('')
  async function submit(e:FormEvent<HTMLFormElement>) {
    e.preventDefault()
    if(busy)return
    const fields:Record<string,unknown>=Object.fromEntries(new FormData(e.currentTarget))
    if(typeof fields.order_list==='string') {fields.order_ids=fields.order_list.split(',').map(v=>Number(v.trim()));delete fields.order_list}
    const payouts=Object.entries(fields).filter(([key])=>key.startsWith('pay:'))
    if(payouts.length) {
      fields.lines=payouts.filter(([,amount])=>Number(amount)>0).map(([key,amount])=>({event_id:key.slice(4),amount:Number(amount)}))
      payouts.forEach(([key])=>delete fields[key])
      if(!(fields.lines as unknown[]).length){setError('Nhập tiền công cho ít nhất một chiếc.');return}
    }
    if(values.action==='settle'){
      fields.costs=Object.keys(fields).filter(key=>key.startsWith('cost-amount:')).map(key=>{
        const index=key.split(':')[1]
        return {amount:Number(fields[key]),reason:fields['cost-reason:'+index],note:fields['cost-note:'+index]}
      })
      Object.keys(fields).filter(key=>key.startsWith('cost-')).forEach(key=>delete fields[key])
    }
    if (!window.confirm(label+'?')) return
    setBusy(true);setError('')
    key.current ||= crypto.randomUUID()
    try {
      const response=await apiFetch(url,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({...values,...fields,request_key:key.current})})
      if(!response.ok){const detail=await response.json();throw new Error(Object.values<string[]>(detail.errors??{}).flat()[0]??detail.message??'Không thể lưu.')}
      done()
    }catch(err){setError(err instanceof Error?err.message:'Kiểm tra lại kết quả trước khi thử lại.')}
    finally{setBusy(false)}
  }
  return <form className="settlement-command" onSubmit={submit}><fieldset disabled={busy}>{children}<button className="secondary-button" type="submit">{busy?'Đang lưu…':label}</button></fieldset>{error&&<small role="alert">{error}</small>}</form>
}
function Amount({initial,min=1}:{initial?:number;min?:number}) {
  return <label>Số tiền (đ)<input name="amount" type="number" inputMode="numeric" required min={min} max={9999999999999} step="1" defaultValue={initial}/></label>
}
function Account({initial='CASH'}:{initial?:string}) {
  return <label>Quỹ<select name="account" defaultValue={initial}>{Object.entries(accounts).map(([v,t])=><option key={v} value={v}>{t}</option>)}</select></label>
}
function SettlementCosts({remaining}:{remaining:number}) {
  const [lines,setLines]=useState<{id:number;amount:string;reason:string;note:string}[]>([])
  const next=useRef(0)
  const total=lines.reduce((sum,line)=>sum+Number(line.amount||0),0)
  const update=(id:number,field:'amount'|'reason'|'note',value:string)=>setLines(old=>old.map(line=>line.id===id?{...line,[field]:value}:line))
  return <><p>Giá thu còn nhận <strong>{money(remaining)}</strong></p>
    {lines.map((line,index)=><section className="cost-line" key={line.id}>
      <label>Số tiền (₫)<input name={'cost-amount:'+index} type="number" inputMode="numeric" min="1" max={remaining} required value={line.amount} onChange={e=>update(line.id,'amount',e.target.value)}/></label>
      <label>Lý do<select name={'cost-reason:'+index} value={line.reason} onChange={e=>update(line.id,'reason',e.target.value)}><option value="SHIPPING">Vận chuyển</option><option value="OTHER">Khác</option></select></label>
      <label>Ghi chú<input name={'cost-note:'+index} maxLength={200} value={line.note} onChange={e=>update(line.id,'note',e.target.value)}/></label>
      <button type="button" aria-label={'Xóa chi phí '+(index+1)} onClick={()=>setLines(old=>old.filter(item=>item.id!==line.id))}>×</button>
    </section>)}
    <button type="button" disabled={lines.length>=30} onClick={()=>setLines(old=>[...old,{id:++next.current,amount:'',reason:'SHIPPING',note:''}])}>＋ Thêm chi phí</button>
    <p>Tổng chi phí {money(total)} · Thực nhập quỹ <strong>{money(remaining-total)}</strong></p><Account/>
  </>
}
function PersonSelect({name,label,people}:{name:string;label:string;people:Person[]}) {
  return <label>{label}<select required name={name} defaultValue=""><option disabled value="">Chọn người</option>{people.map(p=><option key={p.id} value={p.id}>{p.name}</option>)}</select></label>
}
function ShippingFields({row,people,bus}:{row:Row;people:Person[];bus:number|null}) {
  const [method,setMethod]=useState(row.method??'SHIP')
  const [driver,setDriver]=useState(String(row.driver_id??''))
  const [collection,setCollection]=useState(row.collection??'CASH')
  return <><label>Hình thức giao<select name="method" value={method} onChange={e=>{
    const value=e.target.value;setMethod(value)
    if(value==='BUS')setDriver(String(bus??''))
    setCollection(value==='POST'?'BANK':'CASH')
  }}><option value="SHIP">Nhân viên giao tận nhà</option><option value="PICKUP">Khách lấy tại cửa hàng</option><option value="BUS">Gửi xe</option><option value="POST">Gửi bưu điện</option></select></label>
  <label>Người phụ trách thu tiền<select name="driver_id" required value={driver} onChange={e=>setDriver(e.target.value)}><option value="">Chọn người</option>{people.map(p=><option key={p.id} value={p.id}>{p.name}</option>)}</select></label>
  <label>Cách thu tiền<select name="collection" value={collection} onChange={e=>setCollection(e.target.value)}><option value="CASH">Tiền mặt</option><option value="BANK">Chuyển khoản</option>{method==='POST'&&<option value="POST_COD">Bưu điện thu hộ</option>}</select></label>
  <label>Tên khách<input name="name" defaultValue={row.name}/></label><label>Điện thoại<input name="phone" type="tel" defaultValue={row.phone}/></label>{method!=='PICKUP'&&<label>Địa chỉ<input name="address" defaultValue={row.address}/></label>}</>
}
function Pager({page,next,set}:{page:number;next:boolean;set:(p:number)=>void}) {
  return page>1||next?<div className="settlement-pages"><button disabled={page===1} onClick={()=>set(page-1)}>Trước</button> Trang {page} <button disabled={!next} onClick={()=>set(page+1)}>Sau</button></div>:null
}
export function OrderBoard({manager,role}:{manager:boolean;role:string}) {
  const [focus,setFocus]=useState(()=>{
    const query=new URLSearchParams(location.search)
    for(const type of ['order','delivery']) {
      const id=query.get(type)
      if(id && /^\d+$/.test(id)) return type+'_id='+id
    }
    return ''
  })
  const [overdue,setOverdue]=useState(false)
  const [selected,setSelected]=useState<number|null>(null)
  const [mine,setMine]=useState(false)
  const compact=role==='SELLER'
  const groups:Record<string,string>={waiting:'Chờ giao',shipping:'Đang giao',money:'Chờ tiền',closed:'Đã xong'}
  const [group,setGroup]=useState('waiting')
  const [stage,setStage]=useState('ACTIVE')
  const [sort,setSort]=useState('confirmed_at:desc')
  const [page,setPage]=useState(1)
  const [field,direction]=sort.split(':')
  const {data,error,reload}=usePage<Board>(`/api/order-board?overdue=${overdue?1:0}&stage=${stage}&group=${compact?group:''}&sort=${field}&direction=${direction}&page=${page}&mine=${mine&&!focus&&!overdue?1:0}&${focus}`)
  return <section className="settlement">{focus&&<button className="small-button" onClick={()=>{setFocus('');history.replaceState(null,'',location.pathname)}}>Xem danh sách đơn</button>}{!compact&&<Custody/>}<div className="settlement-controls">{!manager&&<label><input type="checkbox" checked={mine} onChange={e=>{setMine(e.target.checked);setPage(1)}}/>{role==='DELIVERY'?'Chuyến của tôi':'Đơn tôi chốt'}</label>}{!compact&&<label>Danh sách<select value={stage} onChange={e=>{setStage(e.target.value);setFocus('');setPage(1)}}>{Object.entries(stages).filter(([s])=>manager||s!=='REVIEW').map(([s,label])=><option key={s} value={s}>{label}</option>)}</select></label>}
    <label>Sắp xếp<select value={sort} onChange={e=>{setSort(e.target.value);setPage(1)}}>{['confirmed_at','sold_at'].flatMap(f=>['desc','asc'].map(d=><option key={f+d} value={f+':'+d}>{f==='sold_at'?'Ngày bán':'Ngày chốt'} {d==='asc'?'↑':'↓'}</option>))}</select></label></div>
    {!!data?.overdue_count&&<aside className="overdue-orders" role="status"><strong>{data.overdue_count} đơn quá 20 ngày chưa hoàn tất</strong><p>{manager?'Các đơn của toàn bộ thành viên cần được xử lý.':'Đơn của anh cần cập nhật và hoàn tất.'}</p><button type="button" aria-pressed={overdue} onClick={()=>{setOverdue(true);setFocus('');setPage(1)}}>Xem đơn cần xử lý</button>{overdue&&<button type="button" onClick={()=>{setOverdue(false);setPage(1)}}>Về danh sách</button>}</aside>}
    <div className={'order-tabs'+(compact?' order-tabs-compact':'')} role="group" aria-label="Trạng thái đơn hàng">{(compact?Object.entries(groups):Object.entries(stages).filter(([key])=>key!=='REVIEW'||manager)).map(([key,label])=><button type="button" key={key} aria-pressed={(compact?group:stage)===key} onClick={()=>{setOverdue(false);if(compact)setGroup(key);else setStage(key);setFocus('');setPage(1)}}>{label}</button>)}</div>
    {error||(!data?'Đang tải…':!data.orders.data.length?'Chưa có đơn trong mục này.':'')}
    {data?.orders.data.map(row=>{
      const stage=row.stage??'REVIEW'
      const active=!['COMPLETE','RETURNED','CANCELLED','REVIEW','ARCHIVE'].includes(stage)
      const due=row.net_due??row.agreed_total??row.cod
      const remaining=due==null?null:due-(row.received??0)
      const unreported = remaining === null ? 0 : Math.max(0,remaining-(row.reports??[]).filter(r=>r.status==='PENDING').reduce((n,r)=>n+Number(r.amount),0))
      const command=(action:string,label:string,fields?:ReactNode,extra?:Record<string,unknown>)=>!row.can_ship && !(manager && action==='report') && ['assign','deliver','return','fail','report'].includes(action)?null:<Command url={'/api/order-board/'+row.id} values={{action,...extra}} label={label} done={reload}>{fields}</Command>
      const statusLabel=stage==='DELIVERED'&&row.reports?.some(r=>r.status==='PENDING')?'Chờ xác nhận bàn giao':stages[stage]??'Đã lưu'
      const photo=row.products?.find(p=>p.cover_media_id)
      return <article className="settlement-card order-row" key={row.id}>
        <button className="order-preview" type="button" onClick={()=>setSelected(row.id)}>
          {photo?<img src={'/api/media/'+photo.cover_media_id+'?variant=thumbnail'} alt={photo.name} loading="lazy"/>:<span className="order-photo-empty">Chưa có ảnh</span>}
          <span className="order-preview-copy"><span className="order-ident">Đơn #{row.id}</span><strong>{row.items.join(', ')}</strong><span className="order-stage" data-stage={stage}>{statusLabel}</span><small>{row.seller} · {new Date(row.confirmed_at).toLocaleDateString('vi-VN')}</small></span>
        </button>
        {(selected===row.id || (!!focus&&selected!==-1))&&<EntryDialog title={'Đơn #'+row.id} busy={false} close={()=>{setSelected(-1);if(focus){setFocus('');history.replaceState(null,'',location.pathname)}}}><div className="order-detail-screen"><p className="order-detail-status">{statusLabel}</p>
        {row.products?.map(product=><div key={product.id} className="order-product">{product.cover_media_id&&<img src={'/api/media/'+product.cover_media_id+'?variant=thumbnail'} alt={product.name} loading="lazy"/>}<span>{product.code} · {product.name}{product.rod_count!=null&&' · '+product.rod_count+' côn'}{product.hammer_count!=null&&' · '+product.hammer_count+' búa'}</span></div>)}
        {['WAITING','TRANSIT','DELIVERED','COMPLETE'].includes(stage)&&<ol className="order-progress">{['Đã chốt','Đang giao','Đã giao khách','Hoàn tất'].map((label,i)=>{
          const current=['WAITING','TRANSIT','DELIVERED','COMPLETE'].indexOf(stage)
          return <li key={label} aria-current={i===current?'step':undefined} className={i===current?'current':''}>{label}{i===2&&stage==='DELIVERED'&&<small>{row.reports?.some(r=>r.status==='PENDING')?'Đã báo nộp · chờ xác nhận':remaining==null?'Chờ xác định tiền thu':remaining>0?'Còn phải nhận '+money(remaining):'Chờ đối soát'}</small>}</li>
        })}</ol>}
        <p>Chốt {new Date(row.confirmed_at).toLocaleString('vi-VN')}{row.sold_at && ' · Giao '+new Date(row.sold_at).toLocaleString('vi-VN')}</p>
        {manager&&<p>Giá thu: <strong>{row.collection_total==null?'Chưa đủ dữ liệu':money(row.collection_total)}</strong></p>}
        {manager&&active&&row.collection_total!=null&&<section><h3>Nhận tiền Giá thu</h3>{command('settle','Xác nhận đã nhận tiền · Hoàn tất',<SettlementCosts remaining={Math.max(0,row.collection_total-(row.received??0))}/>)}</section>}
        {row.can_act && <><p>{[row.name,row.phone,row.address].filter(Boolean).join(' · ')}</p><p>{remaining===null?'Chưa xác định số phải thu':`Phải thu ${money(due!)} · Đã nhận ${money(row.received??0)} · Còn ${money(remaining)}`}</p>
        {row.agreed_total!=null&&<p>Trả trước {money(row.deposits??0)} · COD khi giao {money(row.cod??0)}</p>}
        {['WAITING','FAILED'].includes(stage)&&(manager||row.can_cancel)&&<section><h3>Thông tin giao hàng</h3>{command('shipping','Lưu thông tin giao',<ShippingFields row={row} people={data.drivers} bus={data.bus_driver_id}/> )}</section>}
        {['WAITING','TRANSIT'].includes(stage)&&command('deliver','Đã giao khách')}
        {row.driver_id&&['WAITING','FAILED'].includes(stage)&&command('assign','Bắt đầu giao',undefined,{driver_id:row.driver_id})}
        {!manager&&active&&unreported>0&&<section><h3>Đã giao khách · bàn giao tiền</h3>{command('report','Xác nhận đã giao khách và bàn giao tiền',<><input type="hidden" name="giver_id" value={row.driver_id??data.viewer_id}/><PersonSelect name="receiver_id" label="Người nhận tiền" people={data.receivers.filter(p=>manager||p.id!==data.viewer_id)}/><Amount initial={unreported}/><Account initial={row.collection==='BANK'||row.collection==='POST_COD'?'BANK':'CASH'}/></>)}</section>}
        {row.reports?.map(r=><div key={r.id}><p>{r.parent_report_id?'Chờ đối soát · ':''}{r.giver??r.author} → {r.receiver??'Kế toán'} · {money(r.actual??r.amount)} · {accounts[r.account]} · {r.status==='PENDING'?'Chờ nhận':r.status==='RECEIVED'?'Đã nhận':r.status==='REVERSED'?'Đã đảo phiếu':'Trả lại'}</p></div>)}
        <section className="order-extra"><h3>Lịch sử và xử lý khác</h3>
        {row.activity && row.activity.length>0 && <section><h3>Lịch sử đơn</h3><div className="activity-stream">{row.activity.map(event=><div key={event.id}>{!event.delegated && <strong>{event.name}</strong>} <time>{new Date(event.at).toLocaleString('vi-VN')}</time><p>{event.body} {event.amount!=null&&money(event.amount)}</p>{event.delegated && <small>({event.name} cập nhật)</small>}</div>)}</div></section>}
        {row.lines?.map(line=><section key={line.id}><h3>{line.label}{line.returned?' · Đã về kho':''}</h3><p>Phụ kiện · {line.accessories?.join(', ')||'Chưa ghi'}</p>
          {command('note','Lưu ghi chú chuyến',<input aria-label="Ghi chú" name="memo" required maxLength={240}/>,{item_id:line.id})}
          {!line.returned&&['TRANSIT','FAILED','DELIVERED','COMPLETE'].includes(stage)&&command('return','Nhận lại chiếc này',<><label>Lý do<input name="memo" required/></label><label>Phụ kiện thực nhận hoặc còn thiếu<input name="checklist" required/></label>{manager&&<PersonSelect label="Người nhận lại" name="performed_by_id" people={data.givers}/>}</>,{item_id:line.id})}
          {manager&&line.modern&&line.credit===null&&command('credit','Chốt giá trị hàng hoàn',<><Amount min={0}/><label>Diễn giải<input name="memo" required/></label></>,{item_id:line.id})}
          {manager&&line.refund>0&&command('refund','Ghi hoàn tiền chiếc này',<><Amount initial={line.refund}/><Account/><label>Lý do<input name="memo" required/></label></>,{item_id:line.id})}
        </section>)}
        {stage==='REVIEW'&&manager&&command('adopt','Đưa vào đối soát')}
        {row.can_ship&&['WAITING','TRANSIT','FAILED','DELIVERED','COMPLETE'].includes(stage)&&<section className="delivery-exceptions"><h3>Sự cố và hoàn hàng</h3>
          {['WAITING','TRANSIT'].includes(stage)&&command('fail','Báo giao thất bại')}
        </section>}
        {manager&&row.agreed_total!=null&&['WAITING','TRANSIT','FAILED'].includes(stage)&&Number(remaining)>0&&<section><h3>Khách trả trước</h3>{command('deposit','Ghi tiền trả trước',<><Amount/><Account initial="BANK"/></>)}</section>}
        {stage==='WAITING'&&(manager||row.can_cancel)&&<section><h3>Hủy trước giao</h3>{command('cancel','Hủy chốt và trả về kho',<label>Lý do<input name="memo" required maxLength={240}/></label>)}</section>}
        {manager&&!row.lines?.some(l=>l.modern)&&['RETURNED','CANCELLED'].includes(stage)&&Number(row.received)>0&&command('refund','Ghi hoàn tiền',<><Amount initial={row.received}/><Account/><label>Lý do<input name="memo" required maxLength={240}/></label></>)}</section></>}
      </div></EntryDialog>}
      </article>
    })}
    {data&&<Pager page={page} next={!!data.orders.next_page_url} set={setPage}/>}
    <section className="settlement-card order-stats-fixed" aria-label="Thống kê đơn 28 ngày"><h2>Thống kê 28 ngày</h2>
      {!data?'Đang tải…':!data.statistics?.length?<p>Chưa có đơn trong 28 ngày qua.</p>:<div className="order-statistics">
        <p>Đã chốt: <strong>{data.statistics.reduce((sum,row)=>sum+row.confirmed,0)}</strong> · Đã hủy: <strong>{data.statistics.reduce((sum,row)=>sum+row.cancelled,0)}</strong></p>
        <p className="product-meta">Theo người chốt, tính từ thời điểm chốt trong 28 ngày qua. Số đã hủy nằm trong tổng số đã chốt.</p>
        {data.statistics.map(row=>{
          const max=Math.max(1,...data.statistics.map(person=>person.confirmed))
          return <section key={row.id} aria-label={row.name+': chốt '+row.confirmed+', hủy '+row.cancelled}><strong>{row.name}</strong>
            <div className="stats-bar-row"><span>Chốt</span><div className="stats-track"><div className="stats-confirmed" style={{width:row.confirmed/max*100+'%'}}/></div><b>{row.confirmed}</b></div>
            <div className="stats-bar-row"><span>Hủy</span><div className="stats-track"><div className="stats-cancelled" style={{width:row.cancelled/max*100+'%'}}/></div><b>{row.cancelled}</b></div>
          </section>
        })}

      </div>}
    </section>
  </section>
}
function Custody() {
  const {data,error}=usePage<{data:{user_id:number;name:string;amount:number}[]}>('/api/cash-custody')
  return <details className="settlement-card"><summary>Tiền đã báo nộp chờ nhận</summary>{error||data?.data.map(r=><p key={r.user_id}>{r.name} · {money(r.amount)}</p>)}{data&&!data.data.length&&'Chưa có khoản chờ nhận.'}</details>
}
export function CashBook({owner}:{owner:boolean}) {
  const [page,setPage]=useState(1)
  const [filter,setFilter]=useState('')
  const [entryKind,setEntryKind]=useState<string|null>(null)
  const kind=entryKind??'INCOME'
  const {data,error,reload}=usePage<Book>('/api/cash-book?page='+page+'&account='+filter)
  const query=new URLSearchParams(location.search)
  const focusedBatch=query.get('handover')??query.get('owner_handover')
  useEffect(()=>{
    if(focusedBatch && data) document.getElementById('handover-'+focusedBatch)?.scrollIntoView({block:'center'})
  },[focusedBatch,data])
  const date=new Intl.DateTimeFormat('sv-SE',{timeZone:'Asia/Ho_Chi_Minh'}).format(new Date())
  return <section className="settlement">{error||(!data?'Đang tải…':'')}
    {data?.accounts.map(a=><div className="settlement-card" key={a.code}><strong>{accounts[a.code]}</strong>{a.opened_at?<p>{money(a.balance)}</p>:<Command url="/api/cash-book" values={{kind:'OPENING',account:a.code,memo:'Số dư đầu kỳ',booked_on:date}} label="Ghi số dư đầu kỳ" done={reload}><Amount min={0}/></Command>}</div>)}
    {data&&<><details className="settlement-card"><summary>Đối chiếu quỹ</summary><Command url="/api/cash-counts" values={{}} label="Lưu kiểm đếm" done={reload}><Account/><label>Ngày đối chiếu<input name="booked_on" type="date" defaultValue={date} max={date} required/></label><label>Số thực tế<input name="actual" type="number" min="0" required/></label><label>Lý do chênh lệch<input name="memo"/></label></Command>{data.counts.map(c=><p key={c.id}>{c.booked_on} · {accounts[c.account]} · Thực tế {money(c.actual)} · Chênh {money(c.difference)}</p>)}</details>
      <details className="settlement-card" open={owner && data.batches.length>0 || undefined}><summary>Bàn giao tiền cho Người làm thuê{data.batches.length>0 && " · "+data.batches.length+" chờ nhận"}</summary><Command url="/api/cash-book" values={{kind:'OWNER_WITHDRAWAL',memo:'Bàn giao tiền cho Người làm thuê',booked_on:date}} label="Gửi Người làm thuê xác nhận" done={reload}><Amount/><Account/></Command>{data.batches.map(b=><div key={b.id} id={'handover-'+b.id}>Chờ Người làm thuê nhận · Phiếu #{b.id} · {accounts[b.account]} · {money(b.total_amount)}<Command url={'/api/cash-handovers/'+b.id+'/cancel'} values={{}} label="Hủy đợt chờ nhận" done={reload}><label>Lý do<input name="memo" required/></label></Command>{owner&&<Command url={'/api/handovers/'+b.id+'/receive'} values={{}} label="Người làm thuê xác nhận đã nhận" done={reload}/>}</div>)}</details>
      <div className="cash-quick-actions" aria-label="Ghi giao dịch">{['INCOME','EXPENSE','TRANSFER'].map(kind=><button key={kind} type="button" className="secondary-button" onClick={()=>setEntryKind(kind)}>{kind==='TRANSFER'?'Chuyển quỹ':'Ghi '+kinds[kind].toLowerCase()}</button>)}</div>
      {entryKind&&<EntryDialog title={kind==='TRANSFER'?'Chuyển quỹ':'Ghi '+kinds[kind].toLowerCase()} busy={false} close={()=>setEntryKind(null)}>
    <Command url="/api/cash-book" values={{kind}} label="Ghi sổ" done={()=>{setEntryKind(null);reload()}}><Account/>{kind==='EXPENSE'&&<PersonSelect name="recipient_id" label="Người nhận tiền" people={data.people}/>}{kind==='INCOME'&&<><label>Nguồn thu<select name="income_source" required><option value="DEBT">Thu nợ</option><option value="SERVICE">Thu bảo dưỡng</option><option value="PARTS">Bán linh kiện</option><option value="EXTERNAL_SALE">Bán hàng chưa có trong kho</option><option value="OTHER">Thu khác</option></select></label><label>Người nộp tiền<input name="payer" maxLength={100} placeholder="Tên khách hoặc thành viên"/></label></>}{kind==='TRANSFER'&&<small>Chuyển từ quỹ đã chọn sang quỹ còn lại.</small>}<Amount/><label>Ngày giao dịch<input type="date" name="booked_on" defaultValue={date} max={date} required/></label><label>Nội dung<input name="memo" required maxLength={240}/></label></Command></EntryDialog>}
      <WorkCosts done={reload}/>
    <label>Lịch sử<select value={filter} onChange={e=>{setFilter(e.target.value);setPage(1)}}><option value="">Cả hai quỹ</option>{Object.entries(accounts).map(([v,t])=><option key={v} value={v}>{t}</option>)}</select></label>
    {data.entries.data.map(e=><details className="settlement-card" key={e.id}><summary className="cash-entry-summary"><span className="cash-entry-heading">{new Date(e.created_at).toLocaleString('vi-VN')} · {e.memo}</span><span className="cash-entry-amount">{e.amount<0?'Chi '+money(-e.amount):kinds[e.kind]+' '+money(e.amount)}<span className="cash-entry-balance"> · Còn {money(e.balance_after)}</span></span>{e.recipient&&<span className="cash-entry-recipient">Người nhận: {e.recipient}</span>}</summary><p>Phiếu #{e.id} · {e.author} · {accounts[e.account]}{e.other_account&&' → '+accounts[e.other_account]}{e.order_id&&' · Đơn #'+e.order_id}</p>{e.order_id&&<a className="cash-order-link" href={'/?order='+e.order_id}>Xem đơn #{e.order_id} ↗</a>}
    {!['REVERSAL','OPENING','MAINT_PAYOUT','OWNER_PAYMENT'].includes(e.kind)&&!e.reversed_by&&<Command url="/api/cash-book" values={{kind:'REVERSAL',reverses_id:e.id,amount:0,account:e.account,booked_on:date}} label="Ghi phiếu đảo" done={reload}><label>Lý do<input name="memo" required maxLength={240}/></label></Command>}</details>)}
    <Pager page={page} next={!!data.entries.next_page_url} set={setPage}/></>}
  </section>
}

function WorkCosts({done}:{done:()=>void}) {
  const work=usePage<{data:{code:string;event_id:string;technician_id:number;technician:string;paid:boolean}[]}>('/api/inventory/maintenance-payouts')
  const lots=usePage<{data:{name:string;total:number;sold:number;gross_margin:number|null}[]}>('/api/inventory/lot-results')
  const people=[...new Set(work.data?.data.map(w=>w.technician_id))]
  return <><details className="settlement-card"><summary>Công thợ</summary>{work.error||people.map(id=>{
    const entries=work.data!.data.filter(w=>w.technician_id===id)
    return <details key={id}><summary>{entries[0].technician} · {entries.filter(w=>!w.paid).length} chiếc chưa trả</summary>
      {entries.filter(w=>w.paid).map(w=><p key={w.event_id}>{w.code} · Đã trả</p>)}
      {entries.some(w=>!w.paid)&&<Command url="/api/inventory/maintenance-payouts" values={{}} label="Ghi phiếu chi cho thợ" done={()=>{work.reload();done()}}>
      {entries.filter(w=>!w.paid).map(w=><label key={w.event_id}>Mã {w.code} · Tiền công (đ)<input name={'pay:'+w.event_id} type="number" inputMode="numeric" min={1} placeholder="Để trống nếu trả sau"/></label>)}<Account/></Command>}</details>
  })}{work.data&&!work.data.data.length&&'Chưa ghi nhận công thợ.'}</details>
  <details className="settlement-card"><summary>Kết quả theo lô</summary>{lots.error||lots.data?.data.map((l,i)=><p key={i}>{l.name} · Hoàn tất {l.sold}/{l.total} · {l.gross_margin===null?'Chưa đủ dữ liệu tính lãi gộp':'Lãi gộp trước chi phí '+money(l.gross_margin)}</p>)}</details></>
}
