import { defineConfig } from '@playwright/test';

export default defineConfig({
  testDir: 'tests/browser',
  use: {
    baseURL: 'http://127.0.0.1:4173',
    launchOptions: { executablePath: process.env.CHROMIUM_PATH },
  },
  webServer: {
    command: 'php -S 127.0.0.1:4173 -t public',
    url: 'http://127.0.0.1:4173/build/admin/index.html',
  },
});
