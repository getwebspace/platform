import { defineConfig, devices } from '@playwright/test';

// One worker: the dev database is SQLite, which allows a single writer.
export default defineConfig({
    testDir: './specs',
    workers: 1,
    fullyParallel: false,
    timeout: 30_000,
    expect: { timeout: 7_000 },
    reporter: [['list'], ['html', { open: 'never', outputFolder: 'report' }]],
    outputDir: 'results',
    globalSetup: './support/global-setup.ts',
    use: {
        baseURL: process.env.BASE_URL || 'http://localhost:9000',
        storageState: 'support/.auth.json',
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
    },
    projects: [
        { name: 'desktop', use: { ...devices['Desktop Chrome'] }, grepInvert: /@mobile/ },
        { name: 'mobile', use: { ...devices['Pixel 7'] }, grep: /@mobile/ },
    ],
});
