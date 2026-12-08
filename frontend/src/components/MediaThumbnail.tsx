import { apiFetch } from '../http'
import { useEffect, useRef, useState } from 'react'

type MediaThumbnailProps = {
  mediaId: string
  deviceId: string | null
  alt: string
  variant?: 'thumbnail' | 'detail'
  className?: string
}

export function MediaThumbnail({ mediaId, deviceId, alt, variant = 'thumbnail', className }: MediaThumbnailProps) {
  const placeholder = useRef<HTMLDivElement>(null)
  const key = JSON.stringify([mediaId, deviceId, variant])
  const [image, setImage] = useState<{key:string; url:string} | null>(null)

  useEffect(() => {
    const controller = new AbortController()
    let objectUrl: string | undefined
    async function load() {
      const response = await apiFetch(`/api/media/${mediaId}?variant=${variant}`, {
        credentials: 'include', signal:controller.signal,
        headers: deviceId ? { 'X-Device-Id': deviceId } : {},
      })
      if (!response.ok) return
      const blob = await response.blob()
      if (controller.signal.aborted) return
      objectUrl = URL.createObjectURL(blob)
      setImage({key, url:objectUrl})
    }
    const fetchImage = () => { void load().catch(() => undefined) }
    let observer: IntersectionObserver | undefined
    if (variant === 'thumbnail' && placeholder.current && 'IntersectionObserver' in window) {
      observer = new IntersectionObserver(entries => {
        if (entries.some(entry => entry.isIntersecting)) {
          observer?.disconnect()
          fetchImage()
        }
      }, {rootMargin:'240px 0px'})
      observer.observe(placeholder.current)
    } else fetchImage()
    return () => {
      controller.abort()
      observer?.disconnect()
      if (objectUrl) URL.revokeObjectURL(objectUrl)
    }
  }, [deviceId, mediaId, variant, key])

  return image?.key === key
    ? <img className={`media-thumbnail ${className ?? ''}`.trim()} src={image.url} alt={alt} />
    : <div ref={placeholder} className={`media-thumbnail media-thumbnail-placeholder ${className ?? ''}`.trim()} aria-label="Đang tải ảnh" />
}
