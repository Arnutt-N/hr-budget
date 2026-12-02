import { defineConfig } from 'vitest/config'
import vue from '@vitejs/plugin-vue'
import { fileURLToPath, URL } from 'node:url'

export default defineConfig({
  plugins: [vue()],
  resolve: {
    alias: {
      '@': fileURLToPath(new URL('./src', import.meta.url)),
    },
  },
  test: {
    // Pure TS/API suites are the default; DOM suites opt in with a
    // `// @vitest-environment happy-dom` pragma. Booting happy-dom for every
    // worker dominated the previous 138s environment time.
    environment: 'node',
    // Vite module-graph transforms under parallel forks saturate Windows hosts;
    // cap workers so concurrent local runs do not time out.
    maxWorkers: 2,
    testTimeout: 20_000,
    include: ['src/**/__tests__/*.spec.ts'],
  },
})
