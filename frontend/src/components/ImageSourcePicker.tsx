import { useRef } from 'react'
import type { ChangeEvent } from 'react'
import { Icon } from './Icon'

type ImageSourcePickerProps = {
  onSelected: (file: File) => void
  disabled?: boolean
  className?: string
}

export function ImageSourcePicker({ onSelected, disabled = false, className = '' }: ImageSourcePickerProps) {
  const fileInput = useRef<HTMLInputElement>(null)
  const acceptedImageTypes = 'image/jpeg,image/png,image/heic,image/heif'

  function select(event: ChangeEvent<HTMLInputElement>): void {
    const file = event.target.files?.[0]
    if (file) onSelected(file)
    event.target.value = ''
  }

  return <div className={`image-source-picker ${className}`.trim()}>
    <input ref={fileInput} className="sr-only" type="file" accept={acceptedImageTypes} onChange={select} disabled={disabled} aria-label="Chọn hoặc chụp ảnh" />
    <button className="icon-button image-source-button" type="button" onClick={() => fileInput.current?.click()} disabled={disabled} aria-label="Chọn hoặc chụp ảnh" title="Chọn hoặc chụp ảnh"><Icon name="camera" /></button>
  </div>
}
