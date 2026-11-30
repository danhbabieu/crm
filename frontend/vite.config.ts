import react from '@vitejs/plugin-react'
import { defineConfig } from 'vite'

// https://vite.dev/config/
export default defineConfig({
  plugins: [react()],
  server: {
    host: '0.0.0.0',
    proxy: {
      '/enrollment': 'http://127.0.0.1:8000',
      '/restore-owner': 'http://127.0.0.1:8000',
      '/api': 'http://127.0.0.1:8000',
      '/passkeys': 'http://127.0.0.1:8000',
      '/user': 'http://127.0.0.1:8000',
    },
  },
})
