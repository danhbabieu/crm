export type Product = {
  location_code?:string|null
  location_revision?:number
  location_note?:string|null
  can_move?:boolean
  can_update_maintenance_payment?: boolean
  maintenance_paid?: boolean
  movement_event_id?: string | null
  maintenance_person?: {id:number;name:string} | null
  maintenance_updated_at?: string | null
  spa_media_id?: string | null
  can_update_spa?: boolean
  comments?: {id:number;author:{name:string};created_at:string;body:string}[]
  id: number
  code: string
  name: string
  group: 'WALL_CLOCK' | 'BULLHORN_CLOCK' | 'OTHER'
  type: string | null
  brand: string | null
  dimensions: Record<string, unknown> | null
  hammer_count: number | null
  rod_count: number | null
  status: 'AVAILABLE' | 'RESERVED' | 'CONFIRMED' | 'SOLD' | 'STOPPED' | 'RETURNED'
  body_status: string
  movement_status: string
  cover_media_id: string | null
  seller_id: number | null
  reservation_expires_at?:string|null
  reserved_by: { id: number; name: string } | null
  status_by?: { id: number; name: string } | null
  can_edit_prices?: boolean
  price_history?: { id: number; label: string; actor: string | null; before: number | null; after: number | null; note: string | null; occurred_at: string }[]
  purchase_price?: number | null
  collection_price?: number | null
  listing_price?: number | null
  attributes?: {warehouse?:string} | null
  accessories?:string[]|null
  lot_id?:number|null
  lot_label?: string | null
  description: string | null
  editable_fields: string[]
}
