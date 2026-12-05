import { defineConfig } from '@playwright/test'

if (!/^desk-drill-[a-f0-9]{16}$/.test(process.env.DESK_E2E_DRILL ?? '')
  || !/^http:\/\/127\.0\.0\.1:\d+$/.test(process.env.DESK_E2E_ORIGIN ?? '')
  || process.env.DESK_E2E_ORIGIN === 'http://127.0.0.1:5173'
  || !process.env.DESK_E2E_PASSWORD) {
  throw new Error('Start Playwright through the isolated delivery drill (--frontend).')
}

export default defineConfig({
  testDir: 'tests/e2e',
  workers: 1,
  timeout: 180000,
  expect: { timeout: 10000 },
  use: {
    baseURL: process.env.DESK_E2E_ORIGIN,
    channel: process.env.DESK_E2E_BROWSER || (process.platform === 'win32' ? 'msedge' : undefined),
    actionTimeout: 12000,
    navigationTimeout: 15000,
    trace: 'off',
  },
})
