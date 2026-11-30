import { apiFetch } from '../http'
import { useEffect, useState } from 'react'

type MediaThumbnailProps = {
  mediaId: string
  deviceId: string | null
  alt: string
}

export function MediaThumbnail({ mediaId, deviceId, alt }: MediaThumbnailProps) {
  const [src, setSrc] = useState<string | null>(null)

  useEffect(() => {
    let active = true
    let objectUrl: string | null = null

    apiFetch(`/api/media/${mediaId}?variant=thumbnail`, {
      credentials: 'include',
      headers: deviceId ? { 'X-Device-Id': deviceId } : {},
    }).then(async (response) => {
      if (!response.ok) return
      const blob = await response.blob()
      objectUrl = URL.createObjectURL(blob)
      if (active) setSrc(objectUrl)
    }).catch(() => undefined)

    return () => {
      active = false
      if (objectUrl) URL.revokeObjectURL(objectUrl)
    }
  }, [deviceId, mediaId])

  return src ? <img className="media-thumbnail" src={src} alt={alt} /> : <div className="media-thumbnail media-thumbnail-placeholder" aria-label="Đang tải ảnh" />
}
