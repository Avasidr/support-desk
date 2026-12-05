import vue from '@vitejs/plugin-vue'
import tailwind from '@tailwindcss/vite'
import { defineConfig } from 'vite'

export default defineConfig({
  plugins: [vue(), tailwind()],
  server: { host: '127.0.0.1', port: 5173, strictPort: true },
})
