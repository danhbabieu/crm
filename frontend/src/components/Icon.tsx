import type { SVGProps } from 'react'

const paths: Record<string, string> = {
  stock: 'm3 8 9-5 9 5v12H3ZM3 8l9 5 9-5M12 13v7',
  order: 'M6 3h12v18l-3-2-3 2-3-2-3 2ZM9 8h6m-6 4h6',
  wallet: 'M3 7h18v13H3zM3 7l14-4v4m4 4h-6v5h6',
  profile: 'M16 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0ZM4 21v-2a8 8 0 0 1 16 0v2',
  clock: 'M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9-5v5l3 2',
  close: 'M18 6 6 18M6 6l12 12',
  camera: 'M14 5h-4l-1.5 2H5a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3.5L14 5ZM12 16a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z',
  edit: 'M12 20h9M16.5 3.5a2.12 2.12 0 0 1 3 3L8 18l-4 1 1-4Z',
  download: 'M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5M12 15V3',
  search: 'm20 20-4.2-4.2M18 10.5a7.5 7.5 0 1 1-15 0 7.5 7.5 0 0 1 15 0Z',
  refresh: 'M20 7v5h-5M4 17v-5h5m-4.2-3A7.5 7.5 0 0 1 18 6l2 2M4 16l2 2a7.5 7.5 0 0 0 13.2-3',
  save: 'M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2ZM17 21v-8H7v8M7 3v5h8',
  cancel: 'M18 6 6 18M6 6l12 12',
  check: 'm5 12 4 4L19 6',
  logout: 'M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4m7 14 5-5-5-5m5 5H9',
  plus: 'M12 5v14M5 12h14',
  arrow: 'M5 12h14m-7-7 7 7-7 7',
  lock: 'M5 11h14v10H5zM8 11V7a4 4 0 0 1 8 0v4',
  unlock: 'M5 11h14v10H5zM8 11V7a4 4 0 0 1 7-2',
  bell: 'M18 9a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4',
  money: 'M12 2v20m5-16H9a3 3 0 0 0 0 6h6a3 3 0 0 1 0 6H6',
  tag: 'M20 13 11 22 2 13V4h9zM7 8h.01',
  ruler: 'M21 3 3 21M6 18l3 3m1-7 2 2m2-6 2 2m2-6 2 2',
  hammer: 'm14 6 4 4m-2-6 4 4m-9 1 5 5m-8-6 7 7m0 0L5 21m10-6 4-4',
  category: 'M3 3h8v8H3zM13 3h8v5h-8zM13 10h8v11h-8zM3 13h8v8H3z',
  settings: 'M12 8a4 4 0 1 0 0 8 4 4 0 0 0 0-8ZM4.9 4.9l2.2 1.3m9.8 11.6 2.2 1.3m-14.2 0 2.2-1.3m9.8-11.6 2.2-1.3M3 12h2m14 0h2M12 3v2m0 14v2',
}

export function Icon({ name, ...props }: SVGProps<SVGSVGElement> & { name: keyof typeof paths }) {
  return <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" {...props}><path d={paths[name]} /></svg>
}
