import vue from '@vitejs/plugin-vue';
import { defineConfig } from 'vite';

export default defineConfig({
  plugins: [vue()],
  server: {
    fs: {
      allow: [
        new URL('.', import.meta.url).pathname,
        new URL('../../template/assets', import.meta.url).pathname,
      ],
    },
    proxy: {
      '/api': 'http://127.0.0.1:8800',
      '/socket.io': { target: 'http://127.0.0.1:8800', ws: true },
    },
  },
});
