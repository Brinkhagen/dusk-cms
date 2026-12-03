import { defineConfig } from 'vitest/config';
import react from '@vitejs/plugin-react';
import tailwind from '@tailwindcss/vite';

export default defineConfig({
  root: 'assets/admin',
  base: './',
  plugins: [react(), tailwind()],
  build: { outDir: '../../public/build/admin', emptyOutDir: true },
});
