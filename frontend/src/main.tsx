import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import './index.css'
import App from './App.tsx'
import { FirstOwnerSetup } from './FirstOwnerSetup'

import { ScreenBoundary } from './components/ScreenBoundary'

const fragment = new URLSearchParams(location.hash.slice(1))
const recovery = /^\/restore-owner\/[a-f0-9]{32}\/?$/.test(location.pathname)
const invite = fragment.get(recovery ? 'restore-owner' : 'first-owner')
if (invite) history.replaceState(null, '', location.pathname)

createRoot(document.getElementById('root')!).render(
  <StrictMode>
    <ScreenBoundary>{invite ? <FirstOwnerSetup invite={invite} recovery={recovery} /> : <App />}</ScreenBoundary>
  </StrictMode>,
)

if ('serviceWorker' in navigator) {
  window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js'))
}
