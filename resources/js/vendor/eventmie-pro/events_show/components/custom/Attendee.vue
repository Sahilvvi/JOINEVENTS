<template>
    <div>
        <label class="form-label h6 mt-1 mb-0">#{{ quantity_index+1 }} {{trans('em.attendee')}}</label>
        <div class="row g-2">
            <div class="col">
                <input type="text" class="form-control form-control-sm border-1 border-dark" style="height: auto !important;" :name="'name_'+ticket_index+'_'+quantity_index" v-model="$parent.name[ticket_index][quantity_index]" v-validate="'required'" :placeholder="trans('em.name')+'*'">
            </div>

            <div class="col">
                <input type="text" class="form-control form-control-sm border-1 border-dark" style="height: auto !important;" :name="'phone_'+ticket_index+'_'+quantity_index" v-model="$parent.phone[ticket_index][quantity_index]" v-validate="'required'" :placeholder="trans('em.phone')+'*'">
            </div>

            <div class="col">
                <textarea class="form-control form-control-sm border-1 border-dark" rows="1" style="height: auto !important;" :name="'address_'+ticket_index+'_'+quantity_index" v-model="$parent.address[ticket_index][quantity_index]" v-validate="'required'" :placeholder="trans('em.email')+'*'"></textarea>
            </div>
        </div>
        <div class="row">
            <div class="col-md-12">
                <span 
                    v-show="errors.has('name_'+ticket_index+'_'+quantity_index) || errors.has('phone_'+ticket_index+'_'+quantity_index) || errors.has('address_'+ticket_index+'_'+quantity_index)" 
                    class="help text-danger"
                >{{ trans('em.attendee') }} {{ trans('em.required') }}</span>
            </div>
        </div>
    </div>
</template>

<script>
export default {
    inject: ['$validator'],
    
    props:['quantity_index', 'ticket_index'],
    
    methods:{
        
    },
    beforeDestroy() {
        // remove value from array on addendees dropdown decrement
        this.$parent.name[this.ticket_index].splice(-1,1);
        this.$parent.phone[this.ticket_index].splice(-1,1);
        this.$parent.address[this.ticket_index].splice(-1,1);
    },
    mounted(){
        // Auto-fill attendee information from logged-in user (works with guest checkout too)
        if(typeof login_user !== 'undefined' && login_user != null && !this.$parent.is_fill) {
            let _this = this;
            
            // Check if there are any tickets with quantity > 0 (same logic as other project)
            this.$parent.quantity.every(function(value, key){
                if(Number(value) <= 0 || value == '' || value == 'undefined'  || value == null  ){
                    return true;
                } else {
                    // Auto-fill name, phone, and email (address field) from logged-in user
                    if(login_user.name) {
                        _this.$parent.name[_this.ticket_index][_this.quantity_index] = login_user.name;
                    }
                    if(login_user.phone) {
                        _this.$parent.phone[_this.ticket_index][_this.quantity_index] = login_user.phone;
                    }
                    if(login_user.email) {
                        _this.$parent.address[_this.ticket_index][_this.quantity_index] = login_user.email;
                    }
                    _this.$parent.is_fill = true;
                    return false;
                }
            });
        }
    }

}
</script>