
import "../../../../eventmie-pro/resources/js/vue_common.js";

import "../../bootstrap.js";


import SeatsComponent from "./Seats.vue"; 

window.seat = new Vue({
  el: '#eventmie_app',
  components: {
    SeatsComponent,
  },
  
});