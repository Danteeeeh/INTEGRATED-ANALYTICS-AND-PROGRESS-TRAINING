import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                // Consolidated layout stylesheets: one request per page instead
                // of twenty. The individual entries stay buildable because
                // auth/register and the virtual classroom load some directly.
                'resources/css/bundle.css',
                'resources/css/bundle-sms.css',
                'resources/css/app.css',
                'resources/js/app.js',
                // Built-in virtual classroom (LiveKit): bundled so the room does
                // not depend on a CDN and keeps working under a strict CSP.
                'resources/css/virtual-classroom.css',
                'resources/js/virtual-classroom.js',
                // Shared dashboard charts: bundled Chart.js + the design system
                // every graph on the instructor/student/admin dashboards uses.
                'resources/css/charts.css',
                'resources/js/charts.js',
                'resources/css/sms-template.css',
                'resources/css/admin-ui.css',
                'resources/css/compact-ui.css',
                'resources/css/dashboard-palette.css',
                'resources/css/dashboard-layout.css',
                'resources/css/sidebar-polish.css',
                'resources/css/user-list-ui.css',
                'resources/css/admin-consistency.css',
                'resources/css/filter-toolbar-ui.css',
                'resources/css/topbar-global-ui.css',
                'resources/css/profile-enhancements.css',
                'resources/css/course-form-ui.css',
                'resources/css/gradebook-ui.css',
                'resources/css/role-admin-parity.css',
                'resources/css/user-ui-system.css',
                'resources/css/student-progress-ui.css',
                'resources/css/lms-polish.css',
                'resources/css/sidebar-layout-fix.css',
                'resources/css/clean-ui.css',
                'resources/css/assessment-pro.css',
                'resources/css/school-design-system.css',
            ],
            refresh: true,
        }),
    ],
    build: {
        outDir: 'public/build',
        emptyOutDir: true,
    },
});
