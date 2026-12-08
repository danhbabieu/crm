import {useState} from 'react'
import {apiFetch} from '../http'
import type {Product} from '../types'

const locationLabels:Record<string,string>={STORE:'Cửa hàng',CASE_WORK:'Kho làm vỏ',SERVICE_QUEUE:'Kho chờ bảo dưỡng',TRANSIT:'Trên đường vận chuyển',OTHER:'Khác'}

export function LocationLabel({product}:{product:Product}) {
  return <>{locationLabels[product.location_code??'']??'Chưa xác nhận'}{product.location_note&&' · '+product.location_note}</>
}

export function LocationFields({product}:{product?:Product}) {
  return <><label>Vị trí<select name="location_code" defaultValue={product?.location_code??''} required>
    <option value="" disabled>Chọn vị trí</option>{Object.entries(locationLabels).map(([k,v])=><option value={k} key={k}>{v}</option>)}
  </select></label><label>Ghi chú vị trí<input name="location_note" defaultValue={product?.location_note??''} maxLength={400} placeholder="Tủ, kệ, người đang giữ…"/></label></>
}

export function StockLocation({product,updated}:{product:Product;updated:(p:Product)=>void}) {
  const [busy,setBusy]=useState(false)
  const [error,setError]=useState('')
  return <section><p><strong>Vị trí:</strong> <LocationLabel product={product}/></p>
    {product.can_move&&<details key={product.location_revision}><summary>Cập nhật vị trí</summary><form className="product-edit-form" onSubmit={async e=>{
      e.preventDefault();if(busy)return
      const fields=Object.fromEntries(new FormData(e.currentTarget))
      setBusy(true);setError('')
      try {
        const r=await apiFetch('/api/products/'+product.id+'/location',{method:'PATCH',headers:{'Content-Type':'application/json'},body:JSON.stringify({...fields,revision:product.location_revision})})
        if(!r.ok)throw new Error((await r.json()).message||'Không lưu được vị trí.')
        updated((await r.json()).data)
      }catch(err){setError(err instanceof Error?err.message:'Không lưu được vị trí.')}finally{setBusy(false)}
    }}><LocationFields product={product}/><button disabled={busy}>Lưu vị trí</button>{error&&<p role="alert">{error}</p>}</form></details>}</section>
}
