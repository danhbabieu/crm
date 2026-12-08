import { useEffect, useState } from 'react'
import {EntryDialog} from './EntryDialog'
import { apiFetch } from '../http'

type Lot = {id:number;display_name:string;arrived_on:string|null;products_count:number}
const label=(l:Lot)=>`#${l.id} · ${l.arrived_on?.slice(0,10).split('-').reverse().join('/') || 'Chưa rõ ngày'} · ${l.display_name}`
async function loadLots(signal?:AbortSignal):Promise<Lot[]> {
  const r=await apiFetch('/api/lots',{signal,cache:'no-store'})
  if(!r.ok) throw new Error('Chưa tải được danh sách lô.')
  return (await r.json()).data
}

export function LotSelect({current}:{current?:number|null}) {
  const [lots,setLots]=useState<Lot[]>([])
  const [error,setError]=useState('')
  useEffect(()=>{
    const c=new AbortController()
    loadLots(c.signal).then(setLots).catch(()=>{if(!c.signal.aborted)setError('Chưa tải được danh sách lô.')})
    return ()=>c.abort()
  },[])
  return <label>Lô hàng<select name="lot_id" defaultValue={current??''} key={lots.length} disabled={!lots.length}>
    <option value="" disabled>Chọn lô</option>{lots.map(l=><option value={l.id} key={l.id}>{label(l)}</option>)}</select>{error}</label>
}

export function LotManager() {
  const [lots,setLots]=useState<Lot[]>([])
  const [busy,setBusy]=useState(false)
  const [message,setMessage]=useState('')
  const [open,setOpen]=useState(false)
  return <><button type="button" className="secondary-button" onClick={()=>{setOpen(true);void loadLots().then(setLots).catch(()=>setMessage('Chưa tải được lô.'))}}>Lô hàng</button>
    {open && <EntryDialog title="Lô hàng" busy={busy} close={()=>setOpen(false)}>
    <form className="product-edit-form" onSubmit={async e=>{
      e.preventDefault();if(busy)return
      const form=e.currentTarget
      setBusy(true);setMessage('')
      try {
        const r=await apiFetch('/api/lots',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(Object.fromEntries(new FormData(form)))})
        if(!r.ok)throw new Error('Không lưu được lô. Kiểm tra ngày nhập và chủ hàng.')
        const l:Lot=(await r.json()).data
        setLots(old=>[l,...old.filter(other=>other.id!==l.id)]);form.reset();setMessage('Đã thêm lô #'+l.id)
      } catch(err){setMessage(err instanceof Error?err.message:'Lỗi tải dữ liệu.')} finally{setBusy(false)}
    }}>
      <label>Ngày nhập<input name="arrived_on" type="date" required/></label>
      <label>Chủ hàng<input name="owner_name" maxLength={120} required/></label>
      <button className="secondary-button" disabled={busy}>Thêm lô</button>
    </form>
    {message&&<p role="status">{message}</p>}
    {lots.map(l=><p key={l.id}>{label(l)} · {l.products_count} sản phẩm</p>)}
  </EntryDialog>}</>
}
