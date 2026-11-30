import { defineConfig } from 'vite'
import react from '@vitejs/plugin-react'

export default defineConfig({
  plugins: [react()],
  build: {
    // "npm run build" puts the finished website into Laravel's public folder,
    // so Laravel (and Hostinger) serve it without Node.
    outDir: '../laravel/public',
    emptyOutDir: false, // never delete Laravel's own files there (index.php, .htaccess)
  },
  server: {
    // While developing, the website runs on http://localhost:5173 and passes
    // API calls and logo images on to Laravel (php artisan serve -> http://127.0.0.1:8000).
    proxy: {
      '/api': 'http://127.0.0.1:8000',
      '/uploads': 'http://127.0.0.1:8000',
    },
  },
})
