import type { Product } from './types'

export function maintenanceLabel(product: Product) {
  return product.maintenance_person?.name ?? (product.movement_status === 'DA_BAO_DUONG' ? 'Đã bảo dưỡng · chưa ghi người' : 'Chưa')
}

export function caseLabel(product: Product) {
  return product.body_status === 'DA_SPA' ? 'Đã Spa' : 'Chưa Spa'
}
