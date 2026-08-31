export type Product = {
  id: number
  code: string
  name: string
  group: 'WALL_CLOCK' | 'BULLHORN_CLOCK' | 'OTHER'
  type: string | null
  brand: string | null
  hammer_count: number | null
  rod_count: number | null
  status: 'AVAILABLE' | 'RESERVED' | 'CONFIRMED' | 'SOLD' | 'STOPPED' | 'RETURNED'
  body_status: string
  movement_status: string
  cover_media_id: string | null
  seller_id: number | null
  reserved_by: { id: number; name: string } | null
  collection_price?: number | null
  description: string | null
}
