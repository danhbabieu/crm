import {EntryDialog} from './EntryDialog'
import {LocationFields} from './StockLocation'
import { useState } from 'react'
import { apiFetch } from '../http'
import type { Product } from '../types'

export function CountSelect({ name, value }: { name: string; value?: number | null }) {
  return <select name={name} defaultValue={value ?? ''}><option value="">—</option>{value != null && (value < 1 || value > 20) && <option>{value}</option>}{Array.from({length:20}, (_,i) => <option key={i}>{i+1}</option>)}</select>
}

export function ProductEntry({ saved }: { saved: (product: Product) => void }) {
  const [fields,setFields]=useState<string[]>([])
  const [group,setGroup]=useState('WALL_CLOCK')
  const [code, setCode] = useState('')
  const [message, setMessage] = useState('')
  const [busy, setBusy] = useState(false)
  type Lot = {id:number;display_name:string;arrived_on:string|null;products_count:number}
  const [lots,setLots] = useState<Lot[]>([])
  const [lot,setLot] = useState('')
  const [owner,setOwner] = useState('')
  const [date,setDate] = useState('')
  async function addLot() {
    setBusy(true);setMessage('')
    try {
      const r = await apiFetch('/api/lots',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({owner_name:owner,arrived_on:date})})
      if (!r.ok) throw new Error()
      const {data} = await r.json()
      setLots(items=>[data,...items]);setLot(String(data.id));setOwner('');setDate('')
    } catch {setMessage('Không lưu được lô. Kiểm tra ngày nhập và tên chủ hàng.')} finally {setBusy(false)}
  }
  async function open() {
    setMessage('')
    const r = await apiFetch('/api/lots',{cache:'no-store'})
    if (!r.ok) throw new Error()
    setLots((await r.json()).data);await preview()
  }
  async function preview() {
    const response = await apiFetch('/api/inventory/next-code', {cache:'no-store'})
    if (!response.ok) throw new Error('Không tải được mã.')
    const result=await response.json();setCode(result.code);setFields(result.editable_fields)
  }
  return <section className="product-entry">{!code ? <button className="add-stock" aria-label="Tạo sản phẩm" title="Tạo sản phẩm" onClick={() => { void open().catch(() => setMessage('Không tải được mã sản phẩm.')) }}>＋</button> :
    <EntryDialog title="Tạo sản phẩm" busy={busy} close={()=>setCode('')}>
    <form className="product-edit-form" onSubmit={async e => {
      e.preventDefault()
      if (busy) return
      const data = new FormData(e.currentTarget)
      setBusy(true)
      setMessage('')
      try {
        String(data.get('parts')??'').split(',').map(s=>s.trim()).filter(Boolean).forEach(v=>data.append('accessories[]',v))
        data.delete('parts')
        data.set('expected_code',code)
        const dimensions = String(data.get('dimensions') ?? '').trim()
        data.delete('dimensions')
        if (dimensions) data.set('dimensions[raw]',dimensions)
        if (!(data.get('image') as File)?.size) data.delete('image')
        const response = await apiFetch('/api/products', {method:'POST',body:data})
        if (response.status === 409) await preview()
        const json = await response.json()
        if (!response.ok) throw new Error(json.message)
        saved(json.data); setCode('')
      } catch (err) {setMessage(err instanceof Error ? err.message : 'Không lưu được sản phẩm.')} finally {setBusy(false)}
    }}>
      <strong>Mã sản phẩm {code}</strong>
      <label>Tên sản phẩm<input name="name" required maxLength={200}/></label>
      <label>Nhóm<select name="group" value={group} onChange={e=>setGroup(e.target.value)}><option value="WALL_CLOCK">Đồng hồ treo tường</option><option value="BULLHORN_CLOCK">Đồng hồ vai bò</option><option value="OTHER">Khác</option></select></label>
      <label>Lô hàng<select name="lot_id" required value={lot} onChange={e=>setLot(e.target.value)}>
        <option value="">Chọn lô</option>{lots.map(l=><option key={l.id} value={l.id}>#{l.id} · {l.arrived_on?.slice(0,10)} · {l.display_name} ({l.products_count} sản phẩm)</option>)}<option value="new">＋ Nhập lô mới</option></select></label>
      {lot === 'new' && <fieldset><legend>Lô mới</legend><label>Ngày nhập<input type="date" value={date} onChange={e=>setDate(e.target.value)}/></label><label>Chủ hàng<input maxLength={120} value={owner} onChange={e=>setOwner(e.target.value)}/></label><button type="button" disabled={busy || !date || !owner.trim()} onClick={addLot}>Lưu lô</button></fieldset>}
      <label>Ảnh sản phẩm<input name="image" type="file" accept="image/jpeg,image/png,image/heic,image/heif"/></label>
      <label>Mô tả<textarea name="description"/></label>
      <label>Giá thu (₫)<input type="number" step="1" min="0" inputMode="numeric" name="collection_price"/></label>
      <label>Phụ kiện (cách nhau bằng dấu phẩy)<input name="parts"/></label><LocationFields/>
      <label>Kích thước<input name="dimensions"/></label>{fields.includes('rod_count')&&<label>Số côn<CountSelect name="rod_count"/></label>}{fields.includes('hammer_count')&&<label>Số búa<CountSelect name="hammer_count"/></label>}
      <button disabled={busy || !lot || lot === 'new'}>Lưu sản phẩm</button><button type="button" disabled={busy} onClick={() => setCode('')}>Hủy</button>
    </form>{message && <p role="alert">{message}</p>}</EntryDialog>}{!code && message && <p role="alert">{message}</p>}</section>
}
