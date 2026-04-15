<template>
    <div>
        <div class="table-responsive">
            <vue-good-table 
                :columns="columns" 
                :rows="rows" 
                max-height="400px"
                :fixed-header="true"
                :pagination-options="{
                    enabled: true,
                    mode: 'pages',
                }"
                :search-options="{
                    enabled: true,
                }"
            >
                <template slot="table-row" slot-scope="props">
                    <span :class="[props.row.tickets.startsWith('Distributor') ? 'fw-bold text-primary' : 'small text-muted']">
                        {{props.formattedRow[props.column.field]}}
                    </span>
                </template>
            </vue-good-table>
        </div>
    </div>
</template>

<script>
import mixinsFilters from '../../mixins.js';
import 'vue-good-table/dist/vue-good-table.css'
import { VueGoodTable } from 'vue-good-table';

export default {
    mixins:[
        mixinsFilters
    ],
    
    props:[
        'orders',
        'event_bulk_total_route',
    ],
    components: {
        VueGoodTable,
    },
    name: 'event-bulk-total',
    data(){
        return {
            columns:[
                {label: trans('em.events'), field: 'title',},
                {label: trans('em.tickets'), field: 'tickets',},
                {label: trans('em.quantity'), field: 'tickets_quantity',},
                {label: trans('em.checked_in'), field: 'tickets_checked_in',},
            ],
            rows: [],
        }
    },

    methods:{
        eventBulkTotal: function() {
            let url = this.event_bulk_total_route+'?event_id='+null;
            axios.get(url).then(function(response){
                response.data.rows.forEach((item,index)=>{
                    this.rows.push({
                        title: item.title,
                        tickets: item.tickets,
                        tickets_quantity: item.tickets_quantity,
                        tickets_checked_in: item.tickets_checked_in,
                    });
                });    
            }.bind(this));
        },

        updateParams(newProps) {
            this.serverParams = Object.assign({}, this.serverParams, newProps);
        },
        
        onPageChange(params) {
            this.updateParams({page: params.currentPage});
            this.loadItems();
        },

        onPerPageChange(params) {
            this.updateParams({perPage: params.currentPerPage});
            this.loadItems();
        },

        onSortChange(params) {
            this.updateParams({
                sort: [{
                type: params.sortType,
                field: this.columns[params.columnIndex].field,
                }],
            });
            this.loadItems();
        },
        
        onColumnFilter(params) {
            this.updateParams(params);
            this.loadItems();
        },

        loadItems() {
            this.eventBulkTotal();
        }
    },
    created: function(){
        this.eventBulkTotal();
    }
}
</script> 

<style scoped>
.table-responsive {
    min-height: fit-content !important ;
}
</style>