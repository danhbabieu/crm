import {photoLabelName} from '../photoLabelText'
import { useEffect, useState } from 'react'
import { apiFetch } from '../http'
import type { Product } from '../types'
import { Icon } from './Icon'
import { MediaUpload } from './MediaUpload'

type Props = {
  product: Product | null
  deviceId: string | null
  canEdit: boolean
  onReplace: (media: { id: string }) => void | Promise<void>
  onClose: () => void
}

export function ProductImageViewer({ product, deviceId, canEdit, onReplace, onClose }: Props) {

  useEffect(() => {
    if (!product) return
    const onKeyDown = (event: KeyboardEvent) => { if (event.key === 'Escape') onClose() }
    window.addEventListener('keydown', onKeyDown)
    return () => window.removeEventListener('keydown', onKeyDown)
  }, [onClose, product])

  if (!product?.cover_media_id) return null
  return <LoadedImage key={JSON.stringify([product.cover_media_id, deviceId])} {...{ product, deviceId, canEdit, onReplace, onClose }} />
}

async function labelPhoto(blob:Blob, product:Product, phone:string, position:'bottom-right'|'top-right'):Promise<Blob> {
  const source=URL.createObjectURL(blob)
  try {
    const image=new Image()
    image.src=source
    await image.decode()
    const canvas=document.createElement('canvas')
    canvas.width=image.naturalWidth;canvas.height=image.naturalHeight
    const ctx=canvas.getContext('2d')
    if(!ctx)throw new Error('Không tạo được ảnh.')
    ctx.drawImage(image,0,0)
    const dimensions=product.dimensions
    const size=dimensions?.raw ?? (dimensions?Object.values(dimensions).filter(v=>typeof v==='string'||typeof v==='number').join(' × '):'')
    const counts=[product.rod_count!=null?product.rod_count+' CÔN':'',product.hammer_count!=null?product.hammer_count+' BÚA':''].filter(Boolean).join(' · ')
    const lines=[
      [product.code?'#'+product.code:'',photoLabelName(product.name?.trim()??'')].filter(Boolean).join(' · '),
      [size?'KT: '+String(size).replace(/\s*cm$/i,'')+' CM':'',counts].filter(Boolean).join(' · '),
      phone?'☎ '+phone:'',
    ].filter(Boolean)
    const font=Math.max(12,Math.round(Math.min(canvas.width,canvas.height)*0.04224))
    const margin=Math.max(4,Math.round(canvas.width*.015))
    const padding=Math.min(Math.max(5,font*.6),canvas.width*.04)
    const scaleFor=(index:number)=>index===0?1:lines[index].startsWith('☎') ? .72 : .82
    const maxWidth=canvas.width*.5-padding*2
    const rows=lines.flatMap((text,index)=>{
      const size=font*scaleFor(index)
      ctx.font=(index===0?'600 ':'500 ')+size+'px Arial'
      const wrapped:string[]=[]
      let current=''
      for(const word of text.split(/\s+/)){
        const candidate=current?current+' '+word:word
        if(ctx.measureText(candidate).width<=maxWidth){current=candidate;continue}
        if(current){wrapped.push(current);current=''}
        for(const character of Array.from(word)){
          if(current&&ctx.measureText(current+character).width>maxWidth){wrapped.push(current);current=''}
          current+=character
        }
      }
      if(current)wrapped.push(current)
      return wrapped.map((line,part)=>({line,size,width:ctx.measureText(line).width,
        height:size*1.55,section:index,first:part===0,last:part===wrapped.length-1}))
    })
    const width=Math.max(...rows.map(row=>row.width))+padding*2
    const height=rows.reduce((sum,row)=>sum+row.height,0)+padding*2
    const x=canvas.width-width-margin,y=position==='top-right'?margin:canvas.height-height-margin
    ctx.fillStyle='rgba(10,16,19,0.65)'
    ctx.fillRect(x,y,width,height)
    ctx.strokeStyle='rgba(255,255,255,.3)'
    ctx.lineWidth=1
    ctx.strokeRect(x+.5,y+.5,width-1,height-1)
    ctx.textBaseline='middle'
    let top=y+padding
    rows.forEach(({line,size,height,section,first,last},index)=>{
      ctx.font=(section===0?'600 ':'500 ')+size+'px Arial'
      const isPhone=lines[section].startsWith('☎')
      ctx.fillStyle=isPhone?'#d0d5d7':'#fff'
      const textX=x+(width-ctx.measureText(line).width)/2
      const textY=top+height/2
      ctx.fillText(line,textX,textY)
      if(section===0 && first && product.code){
        ctx.fillStyle='#ff777b'
        ctx.fillText('#'+product.code,textX,textY)
      }
      top+=height
      if(last && index<rows.length-1){
        const dividerWidth=(width-padding*2)*.38
        const dividerX=x+(width-dividerWidth)/2
        const dividerY=top
        ctx.beginPath()
        ctx.strokeStyle='rgba(255,255,255,.42)'
        ctx.lineWidth=Math.max(.7,font*.025)
        ctx.moveTo(dividerX,dividerY)
        ctx.lineTo(dividerX+dividerWidth,dividerY)
        ctx.stroke()
      }
    })
    return await new Promise<Blob>((resolve,reject)=>canvas.toBlob(value=>value?resolve(value):reject(new Error('Không xuất được ảnh.')),'image/jpeg',.9))
  } finally {URL.revokeObjectURL(source)}
}

function LoadedImage({product, deviceId, canEdit, onReplace, onClose}: Omit<Props, 'product'> & { product: Product }) {
  const [photo, setPhoto] = useState<{url:string; file:File} | null>(null)
  const [position,setPosition]=useState<'bottom-right'|'top-right'>('bottom-right')
  const [hideText,setHideText]=useState(false)
  const [error, setError] = useState('')
  const [attempt, setAttempt] = useState(0)
  const [sharing, setSharing] = useState(false)
  useEffect(() => {
    const controller = new AbortController()
    let url: string | undefined
    async function load() {
      const response = await apiFetch(`/api/media/${product.cover_media_id}?variant=detail`, {
        credentials: 'include', signal: controller.signal,
        headers: deviceId ? { 'X-Device-Id': deviceId } : {},
      })
      if (!response.ok) throw new Error()
      const original = await response.blob()
      let phone=''
      if(!hideText){
        const account=await apiFetch('/api/me',{signal:controller.signal,headers:deviceId?{'X-Device-Id':deviceId}:{}})
        if(!account.ok)throw new Error('Không tải được tài khoản.')
        const member=await account.json()
        phone=typeof member.phone==='string'?member.phone:''
      }
      const blob = hideText ? original : await labelPhoto(original,product,phone,position)
      if (controller.signal.aborted) return
      if (!blob.type.startsWith('image/')) throw new Error()
      const extension = blob.type === 'image/jpeg' ? 'jpg' : blob.type.split('/')[1]
      const file = new File([blob], `${product.code}.${extension}`, { type: blob.type })
      url = URL.createObjectURL(file)
      setPhoto({ url, file })
    }
    void load().catch(() => { if (!controller.signal.aborted) setError('Chưa tải được ảnh.') })
    return () => { controller.abort(); if (url) URL.revokeObjectURL(url) }
  }, [deviceId, product, hideText, position, attempt])

  async function save() {
    if (!photo || sharing) return
    setError('')
    const data = {files: [photo.file]}
    if (!navigator.canShare?.(data)) {
      setError('Nhấn giữ ảnh rồi chọn Lưu vào Ảnh.')
      return
    }
    setSharing(true)
    try { await navigator.share(data) }
    catch (cause) {
      if (!(cause instanceof DOMException && cause.name === 'AbortError')) setError('Nhấn giữ ảnh rồi chọn Lưu vào Ảnh.')
    } finally { setSharing(false) }
  }

  return <div className="image-viewer-backdrop" role="presentation" onClick={onClose}>
    <section className="image-viewer" role="dialog" aria-modal="true" aria-label={`Ảnh sản phẩm ${product.code}`} onClick={(event) => event.stopPropagation()}>
      <div className="image-viewer-toolbar">
        <strong>{product.code} · {product.name}</strong>
        <div className="image-viewer-actions">
          {canEdit && <MediaUpload entityType="product" entityId={String(product.id)} deviceId={deviceId} onUploaded={onReplace} />}
      <label className="photo-label-toggle"><input type="checkbox" checked={hideText} onChange={e=>{setPhoto(null);setHideText(e.target.checked)}}/> Bỏ chữ</label>
          {!hideText&&<button type="button" className="icon-button" aria-label={position==='bottom-right'?'Chuyển chữ lên góc trên phải':'Chuyển chữ xuống góc dưới phải'} title="Đổi góc chữ" onClick={()=>{setPhoto(null);setPosition(position==='bottom-right'?'top-right':'bottom-right')}}><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="3"/>{position==='top-right'?<path d="M12 7h5v4"/>:<path d="M12 17h5v-4"/>}</svg></button>}
          <button className="icon-button" type="button" onClick={() => void save()} disabled={!photo || sharing} aria-label="Lưu ảnh" title="Lưu ảnh"><Icon name="download" /></button>
          <button className="icon-button" type="button" onClick={onClose} aria-label="Đóng ảnh" title="Đóng"><Icon name="close" /></button>
        </div>
      </div>

      {photo ? <img src={photo.url} alt={product.name} className="media-thumbnail image-viewer-image" /> : error ? <button className="secondary-button" onClick={() => {setError(''); setAttempt(n => n + 1)}}>Thử tải lại ảnh</button> : <p role="status">Đang tải ảnh…</p>}
      {error && <p className="error-text">{error}</p>}
    </section>
  </div>
}
