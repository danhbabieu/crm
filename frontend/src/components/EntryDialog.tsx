import {useEffect,useRef,type ReactNode} from 'react'

export function EntryDialog({title,busy,close,children}:{title:string;busy:boolean;close:()=>void;children:ReactNode}) {
  const ref=useRef<HTMLDialogElement>(null)
  useEffect(()=>{
    const dialog=ref.current
    dialog?.showModal()
    return ()=>dialog?.close()
  },[])
  return <dialog ref={ref} className="entry-dialog" aria-label={title} onCancel={e=>{e.preventDefault();if(!busy)close()}}>
    <header><strong>{title}</strong><button type="button" aria-label="Đóng" disabled={busy} onClick={close}>×</button></header>{children}
  </dialog>
}
