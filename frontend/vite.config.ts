import { defineConfig } from 'vitest/config'
import laravel from 'laravel-vite-plugin'
import vue from '@vitejs/plugin-vue'

export default defineConfig({
  plugins: [
    laravel({
      input: ['src/app.ts', 'src/cms/main.ts'],
      ssr: 'src/ssr.ts',
      publicDirectory: '../backend/public',
      ssrOutputDirectory: '../backend/bootstrap/ssr',
      hotFile: '../backend/public/hot',
      refresh: false,
    }),
    // The old templates have spaces and line breaks between inline elements, and those take up room on the page.
    vue({
      template: {
        compilerOptions: { whitespace: 'preserve' },
        // Images keep their address from the old site; Laravel serves them, not Vite.
        transformAssetUrls: false,
      },
    }),
  ],
  // Everything in one bundle, so the server that renders the pages needs no node_modules.
  ssr: { noExternal: true },
  build: { emptyOutDir: true },
  // Lightbox has CSS for old Internet Explorer that the minifier would stop at.
  css: { lightningcss: { errorRecovery: true } },
  environments: {
    ssr: { build: { rolldownOptions: { output: { entryFileNames: 'ssr.mjs' } } } },
  },
  test: { environment: 'jsdom', include: ['src/**/*.test.ts'] },
})
