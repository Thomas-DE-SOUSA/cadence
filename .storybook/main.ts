import type { StorybookConfig } from '@storybook/react-vite';

const config: StorybookConfig = {
    stories: ['../resources/js/**/*.stories.@(ts|tsx)'],
    framework: {
        name: '@storybook/react-vite',
        // A dedicated Vite config: the app one loads laravel-vite-plugin, which
        // expects a Laravel dev server and breaks Storybook's own server.
        options: { builder: { viteConfigPath: '.storybook/vite.config.ts' } },
    },
};

export default config;
