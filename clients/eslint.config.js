import js from '@eslint/js';
import jsxA11y from 'eslint-plugin-jsx-a11y';
import reactHooks from 'eslint-plugin-react-hooks';
import tseslint from 'typescript-eslint';

/**
 * Reskin boundary. Visual values may only be defined in packages/tokens.
 * Everywhere else, use semantic token classes (bg-surface, text-fg, rounded-md).
 */
const visualValueRules = [
  { selector: 'Literal[value=/#[0-9a-fA-F]{3,8}\\b/]', message: 'Raw hex colours are only allowed in packages/tokens. Use a semantic token class.' },
  { selector: 'TemplateElement[value.raw=/#[0-9a-fA-F]{3,8}\\b/]', message: 'Raw hex colours are only allowed in packages/tokens.' },
  { selector: 'Literal[value=/\\b(rgb|rgba|hsl|hsla|oklch)\\(/]', message: 'Raw colour functions are only allowed in packages/tokens.' },
  {
    selector: 'Literal[value=/-\\[[^\\]]*(#|[0-9]|var\\(|calc\\(|url\\()/]',
    message: 'No arbitrary Tailwind values. Add a token or a named utility in packages/ui/src/styles.css instead.',
  },
];

export default tseslint.config(
  { ignores: ['**/dist/**', '**/node_modules/**', '**/.browsers/**', '**/test-results/**', '**/playwright-report/**', 'packages/api/src/schema.d.ts', '**/__screenshots__/**'] },
  js.configs.recommended,
  ...tseslint.configs.recommended,
  {
    files: ['**/*.{ts,tsx}'],
    plugins: { 'react-hooks': reactHooks, 'jsx-a11y': jsxA11y },
    rules: {
      ...reactHooks.configs.recommended.rules,
      ...jsxA11y.flatConfigs.recommended.rules,
      '@typescript-eslint/consistent-type-imports': 'error',
    },
  },
  {
    files: ['packages/ui/**/*.{ts,tsx}', 'packages/features/**/*.{ts,tsx}', 'apps/**/*.{ts,tsx}'],
    ignores: ['**/*.test.*', 'apps/**/e2e/**'],
    rules: { 'no-restricted-syntax': ['error', ...visualValueRules] },
  },
  {
    // Features and apps never reach below the UI kit for visuals.
    files: ['packages/features/**/*.{ts,tsx}', 'apps/**/*.{ts,tsx}'],
    ignores: ['apps/**/e2e/**'],
    rules: {
      'no-restricted-imports': ['error', { patterns: [{ group: ['@collabhub/tokens/*'], message: 'Features use UI kit components, not raw tokens.' }] }],
    },
  },
);
