import tseslint from 'typescript-eslint';

export default [
  { ignores: ['public/build/**', 'vendor/**', 'var/**', 'playwright-report/**', 'test-results/**'] },
  ...tseslint.configs.recommended.map((config) => ({
    ...config,
    files: ['**/*.ts', '**/*.tsx'],
  })),
];
