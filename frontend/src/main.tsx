import { StrictMode } from 'react'
import { createRoot } from 'react-dom/client'
import './index.css'
import App from './App.tsx'
import { FirstOwnerSetup } from './FirstOwnerSetup'

const invite = new URLSearchParams(location.hash.slice(1)).get('first-owner')
if (invite) history.replaceState(null, '', location.pathname)

createRoot(document.getElementById('root')!).render(
  <StrictMode>
    {invite ? <FirstOwnerSetup invite={invite} /> : <App />}
  </StrictMode>,
)

if ('serviceWorker' in navigator) {
  window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js'))
}
