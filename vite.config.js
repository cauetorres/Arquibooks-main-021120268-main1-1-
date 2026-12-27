import { fileURLToPath, URL } from 'node:url'

import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'

// A API agora é em PHP (pasta /server). Em produção o próprio PHP entrega o site compilado (dist/).
// Só no modo de desenvolvimento (`npm run dev`) o Vite encaminha /api para o servidor PHP (php -S localhost:8000).
// https://vite.dev/config/
export default defineConfig({
  plugins: [vue()],
  resolve: {
    alias: {
      '@': fileURLToPath(new URL('./src', import.meta.url)),
    },
  },
  server: {
    proxy: {
      '/api': { target: 'http://localhost:8000', changeOrigin: true },
      '/capas': { target: 'http://localhost:8000', changeOrigin: true }, // imagens das capas dos livros
    },
  },
})
