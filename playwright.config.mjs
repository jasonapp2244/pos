import { defineConfig } from '@playwright/test';

// Runs against the local dev server (start-dev.bat → http://127.0.0.1:8110).
export default defineConfig({
  testDir: 'tests/e2e',
  timeout: 120_000,
  workers: 1,
  reporter: [['list']],
  use: {
    baseURL: process.env.E2E_BASE_URL || 'http://127.0.0.1:8110',
    locale: 'en-US',
    timezoneId: 'Asia/Karachi',
  },
  projects: [
    { name: 'chromium', use: { browserName: 'chromium' } },
    { name: 'firefox', use: { browserName: 'firefox' } },
  ],
});
