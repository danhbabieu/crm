import { apiFetch } from '../http'
import { useRef, useState } from 'react'
import type { ChangeEvent } from 'react'

type UploadedMedia = {
  id: string
  mime_type: string
  width: number
  height: number
  thumbnail_width: number
  thumbnail_height: number
}

type MediaUploadProps = {
  entityType: string
  entityId: string
  deviceId: string | null
  onUploaded?: (media: UploadedMedia) => void
}

export function MediaUpload({ entityType, entityId, deviceId, onUploaded }: MediaUploadProps) {
  const inputRef = useRef<HTMLInputElement>(null)
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')

  async function upload(event: ChangeEvent<HTMLInputElement>): Promise<void> {
    const image = event.target.files?.[0]
    if (!image) return

    setBusy(true)
    setError('')
    const formData = new FormData()
    formData.append('entity_type', entityType)
    formData.append('entity_id', entityId)
    formData.append('image', image)

    try {
      const response = await apiFetch('/api/media', {
        method: 'POST',
        credentials: 'include',
        headers: deviceId ? { 'X-Device-Id': deviceId } : {},
        body: formData,
      })
      if (!response.ok) {
        const body = await response.json().catch(() => ({})) as { message?: string }
        throw new Error(body.message ?? 'Không thể tải ảnh lên.')
      }
      const body = await response.json() as { data: UploadedMedia }
      onUploaded?.(body.data)
    } catch (uploadError) {
      setError(uploadError instanceof Error ? uploadError.message : 'Không thể tải ảnh lên.')
    } finally {
      setBusy(false)
      if (inputRef.current) inputRef.current.value = ''
    }
  }

  return <div className="media-upload">
    <input ref={inputRef} className="sr-only" type="file" accept="image/jpeg,image/png,image/heic,image/heif" capture="environment" onChange={upload} />
    <button className="secondary-button" type="button" onClick={() => inputRef.current?.click()} disabled={busy}>
      {busy ? 'Đang xử lý ảnh…' : 'Chụp / tải ảnh'}
    </button>
    {error && <p className="error-text">{error}</p>}
  </div>
}
