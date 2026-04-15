
<template>
    <div>
       <VueSlickCarousel 
            :autoplay="true"
            :autoplaySpeed="3000"
            :arrows="false"
            :dots="false"
            :infinite="true"
            :rtl="dir"
            :slidesToShow="local_item_count"
            :slidesToScroll="local_item_count"
            v-bind="settings"
        >
            <div 
                v-for="(item, index) in banners"
                :key="index"
                class="position-relative text-white"
                v-match-heights="{
                    el: ['div.match-height-container'],  // Array of selectors to fix
                }"
            >
                <!-- Blurred background -->
                <div
                    class="blurred-bg position-absolute top-0 start-0 w-100 h-100"
                    :style="{ backgroundImage: `url(${getImageUrl(item.thumbnail)})` }"
                ></div>

                <!-- Dark overlay -->
                <div class="overlay-dark position-absolute top-0 start-0 w-100 h-100"></div>

                <!-- Content -->
                <div class="container match-height-container position-relative z-1">
                    <div class="row align-items-lg-center justify-content-start py-5 ps-2 ps-lg-0" :class="{'col-md-8 col-12': local_item_count == 1}">
                        <div class="col-2 d-none d-lg-block" v-if="local_item_count == 2"></div>
                        
                        <!-- Poster -->
                        <div class="col-4 col-md-3 text-start mb-4 mt-1 mb-md-0 ms-lg-3">
                            <div class="badge bg-success d-lg-none d-inline d-md-none d-lg-block text-start"><i class="fas fa-medal"></i> {{ trans('em.featured') }}</div>
                            <a :href="eventSlug(item.slug)">
                                <img :src="getImageUrl(item.thumbnail)" :alt="item.title" class="img-fluid rounded-4 shadow mt-2 mt-lg-0" />
                            </a>
                        </div>

                        <!-- Info -->
                        <div class="col-8 col-md-6 text-start text-md-start align-self-center">
                            
                            <!-- Organizer Info -->
                            <div class="d-flex align-items-center mb-3" v-if="!(!item.user || item.user.organisation === undefined)">
                                <a class="d-flex align-items-center"  :href="item.user.organisation_url ? route('organiser_show', [item.user.organisation_url] ) : '#' ">
                                    <img :src="getImageUrl(item.user.avatar)" :alt="item.user.organisation" class="rounded-circle me-2 border border-white featured-user-avatar">
                                    <span class="fw-semibold small text-white">{{ item.user.organisation }}</span>
                                </a>
                            </div>

                            <!-- Title & Meta -->
                            <a :href="eventSlug(item.slug)" class="text-light">
                                <div class="card-category text-gray-400">
                                    <small>{{ item.category_name }}</small>
                                </div>  
                                <h2 class="fw-bold text-uppercase mb-1 lh-p2 h5">{{ item.title.substring(0, 100) }} </h2>
                            </a>
                            
                            <p class="mb-1 fw-light small">
                                <span v-if="item.venues.length > 0"><i class="fas fa-map-marker-alt"></i>&nbsp;{{item.venues[0].title}},&nbsp;{{item.venues[0].city}}</span>
                                &nbsp;<span v-if="item.online_location" class="text-success"><i class="fas fa-circle-play"></i> &nbsp;{{ trans('em.online_event') }}</span>
                            </p>

                            <div class="d-flex justify-content-between my-2" v-if="item.tickets.length > 0">
                                <p class="h6 lh-p2 fw-semibold mb-0">
                                    {{ trans('em.starts') }} 
                                    <span class="" v-if="item.sale_tickets.length > 0">
                                        {{ item.sale_tickets.find(obj => { return obj.sale_start_date != null; }).sale_price }}
                                    </span>
                                    <span :class="{'text-decoration-line-through text-gray-600': item.sale_tickets.length > 0}">{{ item.tickets[0].price }}</span> 
                                    {{ item.currency != null ? item.currency : currency }}
                                </p>
                            </div>    

                            
                            <div class="badge bg-success mt-2 d-none d-sm-inline d-sm-none d-md-inline"><i class="fas fa-medal"></i> {{ trans('em.featured') }}</div>

                            
                        </div>

                    </div>
                </div>
            </div>
        </VueSlickCarousel>

    </div>
</template>

<script>
import mixinsFilters from '../../../mixins.js';
import VueSlickCarousel from 'vue-slick-carousel';
import 'vue-slick-carousel/dist/vue-slick-carousel.css';
import 'vue-slick-carousel/dist/vue-slick-carousel-theme.css';



Vue.prototype.base_url = window.base_url;

export default {

    components: {
       VueSlickCarousel,
    },
    props: [
        'banners',
        'date_format'
    ],
    mixins:[
        mixinsFilters
    ],
    
    data() {
        return {
            route : route,
            check       : 0,
            dir         : false,
            local_item_count  : this.local_item_count ? this.local_item_count : 2,
            settings: {
                "dots": true,
                "infinite": false,
                "speed": 500,
                "slidesToShow": this.local_item_count ? this.local_item_count : 2,
                "slidesToScroll": this.local_item_count ? this.local_item_count : 2,
                "initialSlide": 0,
                "autoplay": true,
                "autoplaySpeed": 3000,
                "arrows": true,
                "responsive": [
                    {
                        "breakpoint": 1300,
                        "settings": {
                            "slidesToShow": this.local_item_count ? this.local_item_count : 2,
                            "slidesToScroll": this.local_item_count ? this.local_item_count : 2,
                            "infinite": true,
                            "dots": false
                        }
                    },
                    {
                        "breakpoint": 1024,
                        "settings": {
                            "slidesToShow": this.local_item_count ? this.local_item_count : 1,
                            "slidesToScroll": this.local_item_count ? this.local_item_count : 1,
                            "infinite": true,
                            "dots": false
                        }
                    },
                ]
            }
        }
    },    

    methods: {
        // return route with event slug
        getRoute(name){
            return route(name);
        },

        // return route with event slug
        eventSlug: function eventSlug(slug) {
            return route('eventmie.events_show', [slug]);
        },

        /* CUSTOM */
        timerOnSale(sale_start_date = null, sale_end_date = null){
            if(sale_start_date == null || sale_end_date == null)
                return true;

            var local_tz = Intl.DateTimeFormat().resolvedOptions().timeZone;

            var a    = this.userTimezone(sale_end_date, 'YYYY-MM-DD HH:mm:ss').format('DD/MM/YYYY HH:mm:ss');
            var b    = moment().tz(local_tz).format('DD/MM/YYYY HH:mm:ss');
            var ms   = 0; // milliseconds

            if(moment(a,"DD/MM/YYYY HH:mm:ss") > moment(b,"DD/MM/YYYY HH:mm:ss")){
                ms = moment(a,"DD/MM/YYYY HH:mm:ss").tz(local_tz).diff(moment(b,"DD/MM/YYYY HH:mm:ss").tz(local_tz)); //milliseconds

            }
            
            return ms;
        },
        /* CUSTOM */

        getDirection(){
            document.documentElement.dir == 'rtl' ? this.dir = true : this.dir = false;
        },

        mobileView(){
            var androidMobile = window.matchMedia("(max-width: 768px)");
            if (androidMobile.matches)
                this.local_item_count = 1;
        }
        
    },

    mounted() {
        this.getDirection();
        this.mobileView();
        
        console.log('banners', this.banners);

        // If there is only a single banner, force single slide view
        if (Array.isArray(this.banners) && this.banners.length === 1) {
            this.local_item_count = 1;
            this.settings.dots = false;
            this.settings.arrows = false;
            this.settings.infinite = false;
            this.settings.slidesToShow = 1;
            this.settings.slidesToScroll = 1;
        }
    }
}
</script>