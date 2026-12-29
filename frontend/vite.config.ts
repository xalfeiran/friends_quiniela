import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import { defineConfig } from 'vite';

// El proxy deja frontend y API en el mismo origen, igual que en producción:
// la cookie de sesión funciona sin configurar CORS.
const backend = 'http://127.0.0.1:8000';

export default defineConfig({
  plugins: [react(), tailwindcss()],
  server: { port: 5173, strictPort: true, proxy: { '/api': backend, '/sanctum': backend } },
});
