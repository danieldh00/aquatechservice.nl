import { globalIgnores } from 'eslint/config'
import { defineConfigWithVueTs, vueTsConfigs } from '@vue/eslint-config-typescript'
import pluginVue from 'eslint-plugin-vue'
import skipFormatting from 'eslint-config-prettier/flat'

export default defineConfigWithVueTs(
  { name: 'app/files-to-lint', files: ['**/*.{vue,ts}'] },
  globalIgnores(['compare-output/**']),
  ...pluginVue.configs['flat/recommended'],
  vueTsConfigs.strictTypeChecked,
  {
    name: 'app/old-markup',
    files: ['src/**/*.vue'],
    // Headings from the editor contain HTML; attributes keep the order of the old templates.
    rules: { 'vue/no-v-html': 'off', 'vue/attributes-order': 'off' },
  },
  skipFormatting,
)
