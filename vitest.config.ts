import { defineConfig } from 'vite-plus';

// Kept apart from vite.config.ts: the Laravel plugin there refuses to start in CI.
export default defineConfig({
    test: {
        include: ['resources/js/**/*.test.ts'],
    },
});
