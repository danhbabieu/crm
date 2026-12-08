import { apiFetch } from '../http'
import { useState } from 'react'
import { ImageSourcePicker } from './ImageSourcePicker'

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
  onUploaded?: (media: UploadedMedia) => void | Promise<void>
}

export function MediaUpload({ entityType, entityId, deviceId, onUploaded }: MediaUploadProps) {
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState('')

  async function upload(image: File): Promise<void> {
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
      await onUploaded?.(body.data)
    } catch (uploadError) {
      setError(uploadError instanceof Error ? uploadError.message : 'Không thể tải ảnh lên.')
    } finally {
      setBusy(false)
    }
  }

  return <div className="media-upload">
    {busy ? <p className="media-upload-progress" role="status">Đang xử lý ảnh…</p> : <ImageSourcePicker onSelected={(image) => { void upload(image) }} />}
    {error && <p className="error-text">{error}</p>}
  </div>
}
