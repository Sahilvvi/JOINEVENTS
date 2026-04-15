<template>

    <div class="px-2 px-lg-3 py-2 w-100">
        <!-- listing block -->
        <div>
            <div class="position-relative">
                <div class="card-top d-flex justify-content-between align-items-center py-1 rounded-3 rounded-bs-0 rounded-be-0">
                    <!-- repetitive events who Upcoming top-left -->
                    <span class="badge text-white" v-if="event.coming_soon == 0">
                        {{ changeDateFormat(userTimezone(event.start_date+' '+event.start_time, 'YYYY-MM-DD HH:mm:ss').format('YYYY-MM-DD'), "YYYY-MM-DD") }}
                    </span>

                    <!-- event ended -->
                    
                    <span class="d-inline-flex badge bg-warning rounded-be-1 rounded-bs-0 text-dark" 
                        v-if="event.coming_soon == 1">
                        <i class="fas fa-hourglass-half"></i> &nbsp;{{ trans('em.coming_soon') }}
                    </span>
                    <span class="d-inline-flex badge bg-danger rounded-be-0" 
                        v-else-if="event.e_soldout > 0" >
                        <i class="fas fa-ban"></i> &nbsp;{{ trans('em.t_soldout') }}
                    </span>
                    <span class="d-inline-flex badge bg-danger rounded-be-0" 
                        v-else-if="!event.repetitive && moment().format('YYYY-MM-DD') > userTimezone(event.end_date+' '+event.end_time, 'YYYY-MM-DD HH:mm:ss').format('YYYY-MM-DD')">
                        <i class="fas fa-ban"></i> &nbsp;{{ trans('em.ended') }}
                    </span>
                    <span class="d-inline-flex badge bg-danger rounded-be-0" 
                        v-else-if="event.repetitive && moment().format('YYYY-MM-DD') > userTimezone(event.end_date+' '+event.end_time, 'YYYY-MM-DD HH:mm:ss').format('YYYY-MM-DD')" >
                        <i class="fas fa-ban"></i> &nbsp;{{ trans('em.ended') }}
                    </span>
                    <!-- Repetitive info bottom left -->
                    <span v-else-if="event.repetitive" class="d-inline-flex badge"><i class="fas fa-repeat"></i> &nbsp;
                        <span v-if="event.repetitive_type == 1">{{ trans('em.daily') }}</span>
                        <span v-else-if="event.repetitive_type == 2">{{ trans('em.weekly') }}</span>
                        <span v-else-if="event.repetitive_type == 3">{{ trans('em.monthly') }}</span>
                    </span>
                    
                </div>

                <a  :href="eventSlug(event.slug)" class="text-inherit">
                    <div class="thumb-img-bg rounded-3 prevent_draggable rounded-ts-0 rounded-te-0" :style="{ 'background-image': `url(${getImageUrl(event.thumbnail)})` }" >
                        <img class="thumb-img prevent_draggable" :src="getImageUrl(event.thumbnail)" :alt="event.title" />
                    </div>
                </a>

                <!-- Organizer block -->
                <div class="organizer-overlay position-absolute bottom-0 start-0 p-2 d-flex align-items-center" v-if="!(!event.user || event.user.organisation === undefined)">
                    <a :href="event.user.organisation_url ? route('organiser_show', [event.user.organisation_url] ) : '#' ">
                        <img :src="getImageUrl(event.user.avatar)" :alt="event.user.organisation" class="organizer-avatar me-2">
                        <span class="text-white small">{{ event.user.organisation }}</span>
                    </a>
                </div>
                
                <!-- Seasonal info bottom right -->
                <span v-if="event.tickets.some(ticket => ticket.is_donation == 1)" class="badge-expandable font-size-p7 bg-warning fw-bold text-white rounded-4 position-absolute bottom-0 mb-8 end-0 rounded-be-0 rounded-te-0 "><i class="fas fa-hand-holding-dollar"></i> <span class="badge-text">{{ trans('em.fundraiser_event') }}</span></span>
                <span v-if="event.merge_schedule" class="badge-expandable font-size-p7 bg-secondary fw-bold text-white rounded-4 position-absolute bottom-0 mb-5 end-0 rounded-be-0 rounded-te-0 "><i class="fas fa-stopwatch-20"></i> <span class="badge-text">{{ trans('em.seasonal_tickets') }}</span></span>
                <span v-if="event.featured > 0" class="badge-expandable bg-success font-size-p7 fw-bold text-white rounded-4 rounded-be-0 rounded-te-0 position-absolute bottom-0 mb-2 end-0"><i class="fas fa-medal"></i> <span class="badge-text">{{ trans('em.featured') }}</span></span>
                <span v-if="event.rating > 0" class="badge-expandable bg-success font-size-p7 fw-bold text-white rounded-4 rounded-be-0 rounded-te-0 position-absolute top-0 mt-6 end-0">
                    <i v-if="event.rating <= 2" class="fas fa-star-half-stroke"></i> 
                    <i v-else-if="event.rating > 2 && event.rating <= 4" class="fas fa-star"></i> 
                    <i v-else class="fas fa-fire fs-6"></i> 
                    
                    <span class="badge-text" v-if="event.rating == 1">{{ trans('em.rating_1') }}</span>
                    <span class="badge-text" v-if="event.rating == 2">{{ trans('em.rating_2') }}</span>
                    <span class="badge-text" v-if="event.rating == 3">{{ trans('em.rating_3') }}</span>
                    <span class="badge-text" v-if="event.rating == 4">{{ trans('em.rating_4') }}</span>
                    <span class="badge-text" v-if="event.rating == 5">{{ trans('em.rating_5') }}</span>
                </span>

            </div>
            <div class="rounded-bottom border-0 mb-lg-0">
                
                <div class="d-flex justify-content-between">
                    <div class="card-category text-gray-700">
                        <small>{{ event.category_name }}</small>
                    </div>  
                </div>
                
                <div>
                    <a  :href="eventSlug(event.slug)">
                        <h2 class="h6 text-left p-0 m-0 fw-bold lh-p2 text-dark">{{ event.title.substring(0, 76) }}</h2>
                    </a>
                </div>
                
                <div class="card-venue">
                    <span v-if="event.venues.length > 0"><i class="fas fa-map-marker-alt"></i>&nbsp;{{event.venues[0].title}},&nbsp;{{event.venues[0].city}}</span>
                    &nbsp;<span v-if="event.online_location" class="text-success"><i class="fas fa-circle-play"></i> &nbsp;{{ trans('em.online_event') }}</span>
                </div>
                
                <hr class="card-hr">
                <div class="d-flex justify-content-between" v-if="event.tickets.length > 0">
                    <p class="h6 lh-p2 fw-semibold mb-0">
                        {{ trans('em.starts') }} 
                        <span class="h6 lh-p2 fw-semibold" v-if="event.sale_tickets.length > 0">
                            {{ event.sale_tickets.find(obj => { return obj.sale_start_date != null; }).sale_price }}
                        </span>
                        <span :class="{'text-decoration-line-through text-gray-600': event.sale_tickets.length > 0}">{{ event.tickets[0].price }}</span> 
                        {{ event.currency != null ? event.currency : currency }}
                    </p>
                </div>    

                <!-- CUSTOM on-sale-timer-->
                <div v-if="event.sale_tickets.length > 0">
                    <div v-if="event.sale_tickets[0].sale_start_date != null">
                        <div class="text-sm d-flex align-items-center" v-if="
                            userTimezone(event.sale_tickets[0].sale_start_date, 'YYYY-MM-DD HH:mm:ss').format('YYYY-MM-DD HH:mm:ss') <= moment().tz(Intl.DateTimeFormat().resolvedOptions().timeZone).format('YYYY-MM-DD HH:mm:ss') &&
                            userTimezone(event.sale_tickets[0].sale_end_date, 'YYYY-MM-DD HH:mm:ss').format('YYYY-MM-DD HH:mm:ss') > moment().tz(Intl.DateTimeFormat().resolvedOptions().timeZone).format('YYYY-MM-DD HH:mm:ss')">
                            <small class="font-weight-semi-bold">{{ trans('em.on_sale') }}</small>
                            <div>
                                <i class='fas fa-clock fa-spin text-danger font-size-p7  ms-2'></i>
                                <small class="font-weight-semi-bold fw-light">
                                    <vue-countdown :time="timerOnSale(event.sale_tickets[0].sale_start_date, event.sale_tickets[0].sale_end_date)" v-slot="{ days, hours, minutes, seconds }">
                                    {{ days }} {{ trans('em.days') }}, {{ hours }}:{{ minutes }}:{{ seconds }}
                                    </vue-countdown>
                                </small>
                            </div>

                        </div>
                    </div>
                </div>
                <!-- CUSTOM on-sale-timer-->
                
            </div>
        </div>
        <!-- listing block -->
    </div>
           
   
</template>

<script>

import mixinsFilters from '../../../mixins.js';

//  CUSTOM
import VueCountdown from '@chenfengyuan/vue-countdown';
//  CUSTOM

export default {

    //  CUSTOM
    components: {
        VueCountdown,
    },
    //  CUSTOM
    props: ['event', 'currency', 'date_format'],


    mixins:[
        mixinsFilters
    ],

    data() {
        return {
            route : route
        }
    },

    methods:{
        
        // check free tickets of events
        checkFreeTickets(event_tickets = []){
            let free = false;
            event_tickets.forEach(function(value, key) {
                if(parseFloat(value.price) <= parseFloat(0))
                {
                    free = true;
                }
            });    
            return free;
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

  
    },

    mounted(){      
        
    }

}
</script>