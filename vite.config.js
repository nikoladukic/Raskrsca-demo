import { defineConfig } from 'vite';

const proxy = { '/api': 'http://127.0.0.1:8787' };

export default defineConfig(({ mode }) => ({
  publicDir: mode === 'netlify' ? 'netlify-public' : 'public',
  server: {
    proxy,
    fs: { deny: ['.env', '.env.*', '*.{crt,pem}', '**/.git/**', '**/.raskrsca-blog/**'] },
  },
  preview: { proxy },
}));
