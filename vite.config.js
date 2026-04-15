import { defineConfig } from "vite";
import vue2 from "@vitejs/plugin-vue2";
import laravel from "laravel-vite-plugin";
import path from "path";

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/theme.css',
                'resources/js/theme.js',
                // ✅ Add your package file
                "eventmie-pro/resources/js/events_manage/index.js",
                "eventmie-pro/resources/js/events_show/index.js",
                "eventmie-pro/resources/js/events_listing/index.js",
                "eventmie-pro/resources/js/myevents/index.js",
                "eventmie-pro/resources/js/bookings_customer/index.js",
                "eventmie-pro/resources/js/bookings_organiser/index.js",
                "eventmie-pro/resources/js/welcome/index.js",
                "eventmie-pro/resources/js/venues_manage/index.js",
                "eventmie-pro/resources/js/ticket_scanner/index.js",
                "eventmie-pro/resources/js/event_earning/index.js",
                "eventmie-pro/resources/js/venues_listing/index.js",
                "eventmie-pro/resources/js/profile/index.js",
                'eventmie-pro/resources/sass/theme.scss',
                'eventmie-pro/resources/sass/vendor.scss',

                // override package files
                "resources/js/vendor/eventmie-pro/events_show/index.js",
                "resources/js/vendor/eventmie-pro/bookings_organiser/index.js",
                "resources/js/vendor/eventmie-pro/bookings_customer/index.js",
                "resources/js/vendor/eventmie-pro/events_manage/index.js",
                "resources/js/vendor/eventmie-pro/myevents/index.js",
                "resources/js/vendor/eventmie-pro/tags_manage/index.js",
                "resources/js/organiser/index.js",
                "resources/js/vendor/eventmie-pro/events_listing/index.js",
                "resources/js/vendor/eventmie-pro/welcome/index.js",
                "resources/js/myguests/index.js",
                "resources/js/sub_organizers/index.js",
                "resources/js/vendor/eventmie-pro/ticket_scanner/index.js",
                "resources/js/manage_reviews/index.js",
                "resources/js/vendor/eventmie-pro/profile/index.js",
                "resources/js/event_dashboard/index.js",
                "resources/js/api/seats/index.js",
                "resources/js/vendor/eventmie-pro/event_earning/index.js",
                "resources/js/search.js",
                "resources/js/manage_promocode/index.js",
                "resources/js/o_complimentarybookings/index.js",

                
            ],
            refresh: true,
        }),
        vue2(),
    ],
    css: {
        preprocessorOptions: {
            scss: {
                sassOptions: {
                    quietDeps: true, // suppress @import deprecation warnings from node_modules
                }
            }
        },
        postcss: './postcss.config.js'

    },
    build: {
        rollupOptions: {
        // external: ['vue-confirm-dialog']
        }
    },
    resolve: {
        alias: {
            "@": path.resolve(__dirname, "resources/js"),
            "vuex$": "vuex/dist/vuex.esm.js", 
            'vue2-google-maps': 'vue2-google-maps/dist/vue-google-maps.js', // Alias for vue2-google-maps
            "MarkerClusterer": path.resolve(__dirname, "node_modules/@googlemaps/markerclusterer"),
            'vue': 'vue/dist/vue.esm.js', // ensures full build with template compiler
            "vue-confirm-dialog": path.resolve(__dirname, "node_modules/vue-confirm-dialog/src/index.js"),
            'vue-match-heights': path.resolve(__dirname, 'node_modules/vue-match-heights/dist/vue-match-heights.js'),
        },
    },
    optimizeDeps: {
        include: ["@googlemaps/markerclusterer", "vue", "vue-confirm-dialog"],
    },
     // If needed, adjust commonjsOptions
    commonjsOptions: {
        transformMixedEsModules: true,
    },
    publicDir: 'public',
});
