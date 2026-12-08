import { useEffect, useState } from 'react'
import { apiFetch } from '../http'
import type { Product } from '../types'

export function ProductComments({product, onChange, detail=false,priceHistory}: {priceHistory?:Product['price_history'];product:Product;onChange:(product:Product)=>void;detail?:boolean}) {
  const [busy,setBusy] = useState(false)
  const [error,setError] = useState('')
  const [history, setHistory] = useState<NonNullable<Product['comments']>>([])
  useEffect(() => {
    if (!detail) return
    const controller = new AbortController()
    async function refresh() {
      try {
        const response = await apiFetch('/api/products/' + product.id, {cache:'no-store',signal:controller.signal})
        if (!response.ok) throw new Error()
        const {data} = await response.json()
        if (!controller.signal.aborted) setHistory(data.comments ?? [])
      } catch {
        if (!controller.signal.aborted) setError('Không tải được ghi chú mới nhất.')
      }
    }
    void refresh()
    window.addEventListener('focus',refresh)
    return () => {controller.abort();window.removeEventListener('focus',refresh)}
  }, [detail,product.id,product.status])
  const comments = [...new Map([...history,...(product.comments ?? [])].map(c=>[c.id,c])).values()].sort((a,b)=>Date.parse(b.created_at)-Date.parse(a.created_at) || b.id-a.id)
  const money=(value:number|null)=>value==null?'Chưa có':new Intl.NumberFormat('vi-VN').format(value)+' ₫'
  const timeline=[
    ...comments.map(comment=>({...comment,key:'comment-'+comment.id})),
    ...(priceHistory??[]).map(entry=>({
      id:entry.id,key:'price-'+entry.id,author:{name:entry.actor??'Hệ thống'},
      created_at:entry.occurred_at,
      body:entry.label+': '+money(entry.before)+' → '+money(entry.after)+(entry.note?' · '+entry.note:''),
    })),
  ].sort((a,b)=>Date.parse(b.created_at)-Date.parse(a.created_at)||b.id-a.id)
  return <div className="product-comments">
      <form onSubmit={async e => {
        e.preventDefault(); if (busy) return
        const form=e.currentTarget
        setBusy(true);setError('')
        try {
          const response=await apiFetch('/api/products/'+product.id+'/comments',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({body:new FormData(form).get('body')})})
          if (!response.ok) throw new Error()
          const {data}=await response.json();onChange({...product,comments:[...comments,data]});form.reset()
        } catch {setError('Không gửi được ghi chú.')} finally {setBusy(false)}
      }}><input name="body" aria-label="Viết ghi chú" placeholder="Viết ghi chú" required maxLength={2000}/><button disabled={busy}>Gửi</button></form>{error && <span role="alert">{error}</span>}
      {timeline.length > 0 && <div className="comment-history" role="region" aria-label="Lịch sử ghi chú" tabIndex={0}>{timeline.map(c => <div key={c.key}>{!c.body.endsWith('\n('+c.author.name+' cập nhật)') && <strong>{c.author.name} </strong>}<time dateTime={c.created_at}>{new Date(c.created_at).toLocaleString('vi-VN',{dateStyle:'short',timeStyle:'short'})}</time> · {c.body.endsWith('\n('+c.author.name+' cập nhật)') ? <>{c.body.slice(0,c.body.lastIndexOf('\n'))}<small style={{display:'block'}}>({c.author.name} cập nhật)</small></> : c.body}</div>)}</div>}
    </div>
}
