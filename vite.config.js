import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/backend.css',
                'resources/css/admin/admin-ui-kit.css',
                'resources/js/admin-ui-kit-dialog.js',
                'resources/js/admin-ui-kit-controls.js',
                'resources/js/admin-ui-kit-dialog-form.js',
                'resources/js/admin-ui-kit-row-actions.js',
                'resources/js/admin-ui-kit-cleanup.js',
                'resources/js/admin-ui-kit-multiselect.js',
                'resources/js/course-template-activity-status.js',
                'resources/js/assessment-markup.js',
                'resources/js/assessment-grading.js',
                'resources/js/assessment-capture.js',
                'resources/css/auth.css',
                'resources/css/tenant-site.css',
                'resources/js/app.js',
                'resources/css/liveclass-whiteboard.css',
                'resources/js/liveclass-whiteboard/index.js',
            ],
            refresh: true,
        }),
    ],
});
