/**
 * This is a page specific seperate vue instance initializer
 */

// include vue common libraries, plugins and components
import "../vue_common.js";

//CUSTOM
import "../bootstrap.js";

//CUSTOM

/**
 * Below are the page specific plugins and components
 */

// for using time
import moment from "moment-timezone";

window.moment = moment;

// add Vue-router with SEO friendly configurations
import VueRouter from "vue-router";
Vue.use(VueRouter);

// import component for vue routes
import MySubOrganizers from "./components//MySubOrganizers.vue";

// add Veevalidate for auto validation
import VeeValidate from "vee-validate";

Vue.use(VeeValidate);

// vue routes
const routes = new VueRouter({
    mode: "history",
    base: "/",
    linkExactActiveClass: "there",
    routes: [
        {
            path: path
                ? "/" + path + "/dashboard/sub_organizers"
                : "/dashboard/sub_organizers",
            // Inject  props based on route.query values for pagination
            props: route => ({
                page: route.query.page
                // category: route.query.category,
                // search: route.query.search,
                // search: route.query.price,
                // start_date: route.query.start_date,
                // end_date: route.query.end_date,
            }),
            name: "sub_organizers",
            component: MySubOrganizers
        }
    ]
});

/**
 * This is where we finally create a page specific
 * vue instance with required configs
 * element=app will remain common for all vue instances
 *
 * make sure to use window.app to make new Vue instance
 * so that we can access vue instance from anywhere
 * e.g interceptors
 */
window.app = new Vue({
    el: "#eventmie_app",
    router: routes
});
