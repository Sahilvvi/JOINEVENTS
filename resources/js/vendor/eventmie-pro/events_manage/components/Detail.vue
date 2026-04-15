<template>
    <div>
        <AISuggetion :event_id="event_id" v-if="openai_api_key != null && openai_api_key != ''"></AISuggetion>
        <form ref="form" @submit.prevent="validateForm" method="POST" enctype="multipart/form-data" class="lgx-contactform">
            <input type="hidden" name="event_id" v-model="event_id">
            
            <input type="hidden" name="organiser_id" v-model="organiser_ids" v-validate="(is_admin ? 'required' : '')" >

            <input type="hidden" name="meta_title" v-model="meta_title" >
            <input type="hidden" name="meta_description" v-model="meta_description" >
            <input type="hidden" name="meta_keywords" v-model="meta_keywords" >


            <!-- it is display in create case and when organiser_id is null -->
            <div class="mb-3" v-if="organisers.length > 0">
                <label class="form-label">  {{ trans('em.organiser') }}</label>
                <div v-if="!organiser_id">
                    <v-select 
                        label="name" 
                        class="style-chooser" 
                        :placeholder="trans('em.search_organiser')+' '+trans('em.email')+'/'+trans('em.name')"
                        v-model="organizer" 
                        :required="!organizer" 
                        :filterable="false" 
                        :options="options" 
                        @search="onSearch" 
                        @change="isDirty()"
                    ><div slot="no-options">{{ trans('em.organiser_not_found') }} </div></v-select>
                </div>

                    <!-- it is display in edit case and when organiser_id is   -->
                <input v-if="organiser_id" readonly type="text"  class="form-control" :value="organizer.name+'  ( '+organizer.email+' )'">
                    
                <span v-show="errors.has('organiser_id')" class="help text-danger">{{ errors.first('organiser_id') }}</span>
                
            </div>
            
            <!-- Only show this to admin -->
            <div v-if="organisers.length <= 0 && Object.keys(event).length <= 0 && is_admin">
                <div class="alert alert-danger">{{ trans('em.add_organiser') }} </div>
            </div>

            <div class="mb-3">
                <label class="form-label">{{ trans('em.select_category') }}</label>
                <select name="category_id" class="form-control" v-model="category_id" v-validate="'required|decimal|is_not:0'" @change="isDirty()">
                    <option value="0">-- {{ trans('em.category') }} --</option>
                    <option v-for="(category, index) in categories" :key = "index" :value="category.id">{{category.name}}</option>
                </select>
                <span v-show="errors.has('category_id')" class="help text-danger">{{ errors.first('category_id') }}</span>    
            </div>
            
            <div class="mb-3">
                <label class="form-label">{{ trans('em.event_name') }}</label>
                <input type="text" class="form-control"  name="title" v-model="title" v-validate="'required'" @change="isDirty()">
                <span v-show="errors.has('title')" class="help text-danger">{{ errors.first('title') }}</span>
            </div>

            <div class="mb-3">
                <label class="form-label">{{ trans('em.event_url') }}</label>
                <div class="input-group">
                    <span class="input-group-text text-wrap text-left" id="basic-addon3">{{ slug_url }}</span>
                    <input type="text" name="slug" class="form-control" v-model="slug" v-validate="'required'" @change="isDirty()">
                    <span v-show="errors.has('slug')" class="help text-danger w-100">{{ errors.first('slug') }}</span>
                </div>
                <p><a target="_blank" :href="slugUrlShow()">{{ slugUrlShow() }}</a></p>
            </div>

            <!-- CUSTOM -->
            <div class="mb-3">
                <label class="form-label">{{ trans('em.short_url') }}</label>
                <div class="input-group">
                    <span class="input-group-text text-wrap text-left" id="basic-addon3">{{ short_url_prefix }}</span>
                    <input type="text" class="form-control" name="short_url" v-model="short" @change="isDirty()">
                    <span v-show="errors.has('short_url')" class="help text-danger">{{ errors.first('short_url') }}</span>
                </div>
                <p><a target="_blank" :href="short_url_prefix+short">{{ short_url_prefix+short }}</a></p>
            </div>
            <!-- CUSTOM -->

            <div class="mb-3">
                <label class="form-label">{{ trans('em.excerpt') }} ({{ trans('em.short_info') }})</label>
                <input type="text" class="form-control"  name="excerpt" v-model="excerpt" v-validate="'required'" @change="isDirty()">
                <span v-show="errors.has('excerpt')" class="help text-danger">{{ errors.first('excerpt') }}</span>
            </div>

            <div class="mb-3 text-wrap">
                <label class="form-label">{{ trans('em.description') }}</label>
                <textarea class="form-control"  rows="3" name="description" :value="description" v-validate="'required'" style="display:none;"></textarea>
                <vue-editor
                    v-model="description"
                    useCustomImageHandler
                    @image-added="(file, Editor, cursorLocation, resetUploader) => handleImageAdded(file, Editor, cursorLocation, resetUploader, 'description')"
                ></vue-editor>
                <span v-show="errors.has('description')" class="help text-danger">{{ errors.first('description') }}</span>
            </div>

            <div class="mb-3 text-wrap">
                <label class="form-label">{{ trans('em.more_event_info') }} </label>
                <textarea class="form-control" rows="3" name="faq" :value="faq" style="display:none;"></textarea>
                <vue-editor
                    v-model="faq"
                    useCustomImageHandler
                    @image-added="(file, Editor, cursorLocation, resetUploader) => handleImageAdded(file, Editor, cursorLocation, resetUploader, 'faq')"
                ></vue-editor>
                <span v-show="errors.has('faq')" class="help text-danger">{{ errors.first('faq') }}</span>
            </div>

            <div class="mb-3">
                <label class="form-label">{{ trans('em.offline_payment_info') }} </label>
                <textarea class="form-control"  rows="3" name="offline_payment_info" v-model="offline_payment_info" ></textarea>
                <p>{{ trans('em.offline_payment_info_ie') }}</p>
            </div>

            <!-- CUSTOM -->
            <div class="mb-3">
                <input type="hidden" class="form-control" name="currency" v-model="currency" @change="isDirty()"   placeholder="e.g USD">
                <input type="hidden" class="form-control" name="currency_id" v-model="currency_id" @change="isDirty()"  placeholder="e.g USD">
                <currencies-component ref="currency"></currencies-component>
                <span v-show="errors.has('currency')" class="help text-danger">{{ errors.first('currency') }}</span>    
            </div>                                    


            <div class="mb-3" v-if="is_admin">
                <label class="form-label">{{ trans('em.e_admin_commission') }}</label>
                <input type="text" class="form-control"  name="e_admin_commission" v-model="e_admin_commission" @change="isDirty()">
            </div>

            <ul class="list-group list-group-flush mb-4">
                <li class="list-group-item d-flex justify-content-between px-0" v-if="is_admin">
                    <div>
                        <h5 class="mb-0">{{ trans('em.event_featured') }}</h5>
                        <span class="small text-muted text-wrap">{{ trans('em.event_featured_ie') }}</span>
                    </div>
                    <div>
                        <div class="form-check form-switch">
                            <input type="checkbox" class="form-check-input form-check-input-lg" id="featured" name="featured" v-model="featured" :value="1" @change="isDirty()">
                            <label class="form-check-label" for="featured"></label>
                        </div>
                    </div>
                </li>
                <li class="list-group-item d-flex justify-content-between px-0" v-if="is_admin">
                    <div>
                        <h5 class="mb-0">{{ trans('em.event_status') }}</h5>
                        <span class="small text-muted text-wrap">{{ trans('em.event_status_ie') }}</span>
                    </div>
                    <div>
                        <div class="form-check form-switch">
                            <input type="checkbox" class="form-check-input form-check-input-lg" id="status" name="status" v-model="status" :value="1" @change="isDirty()">
                            <label class="form-check-label" for="status"></label>
                        </div>
                    </div>
                </li>

                <li class="list-group-item d-flex justify-content-between px-0">
                    <div>
                        <h5 class="mb-0">{{ trans('em.e_soldout') }}</h5>
                        <span class="small text-muted text-wrap">{{ trans('em.e_soldout_ie') }}</span>
                    </div>
                    <div>
                        <div class="form-check form-switch">
                            <input type="checkbox" class="form-check-input form-check-input-lg" id="e_soldout" name="e_soldout" v-model="e_soldout" :value="1" @change="isDirty()">
                            <label class="form-check-label" for="e_soldout"></label>
                        </div>
                    </div>
                </li>

                <li class="list-group-item d-flex justify-content-between px-0">
                    <div>
                        <h5 class="mb-0">{{ trans('em.coming_soon') }}</h5>
                        <span class="small text-muted text-wrap">{{ trans('em.coming_soon_ie') }}</span>
                    </div>
                    <div>
                        <div class="form-check form-switch">
                            <input type="checkbox" class="form-check-input form-check-input-lg" id="coming_soon" name="coming_soon" v-model="coming_soon" :value="1" @change="isDirty()">
                            <label class="form-check-label" for="coming_soon"></label>
                        </div>
                    </div>
                </li>

                <li class="list-group-item d-flex justify-content-between px-0">
                    <div>
                        <h5 class="mb-0">{{ trans('em.show_reviews') }}</h5>
                        <span class="small text-muted text-wrap">{{ trans('em.show_reviews_ie') }}</span>
                    </div>
                    <div>
                        <div class="form-check form-switch">
                            <input type="checkbox" class="form-check-input form-check-input-lg" id="show_reviews" name="show_reviews" v-model="show_reviews" :value="1" @change="isDirty()">
                            <label class="form-check-label" for="show_reviews"></label>
                        </div>
                    </div>
                </li>

                <li class="list-group-item d-flex justify-content-between px-0">
                    <div>
                        <h5 class="mb-0">{{ trans('em.scan_on_event_day_only') }}</h5>
                        <span class="small text-muted text-wrap">{{ trans('em.scan_on_event_day_only_ie') }}</span>
                    </div>
                    <div>
                        <div class="form-check form-switch">
                            <input type="checkbox" class="form-check-input form-check-input-lg" id="scan_on_event_day_only" name="scan_on_event_day_only" v-model="scan_on_event_day_only" :value="1" @change="isDirty()">
                            <label class="form-check-label" for="scan_on_event_day_only"></label>
                        </div>
                    </div>
                </li>
            </ul>
            
            <button type="submit" class="btn btn-primary btn-lg mt-2"><i class="fas fa-sd-card"></i> {{ trans('em.save') }}</button>
        </form>                
        
    </div>
</template>

<script>

import _ from 'lodash';
import { mapState, mapMutations} from 'vuex';
import mixinsFilters from '../../../../../../eventmie-pro/resources/js/mixins.js';
import CurrenciesComponent from './custom/Currencies.vue'
import AISuggetion from "./AISuggetion.vue";

export default {
    props: [
        'organisers', 'is_admin', 'event_ck', 'selected_organiser',
    ],

    components : {
        CurrenciesComponent,
        AISuggetion
    },
    
    mixins:[
        mixinsFilters
    ],

    data() {
        return {

            title           : null,
            excerpt         : null,
            organiser_ids   : null,
            categories      : [],
            description     : this.event_ck.description,
            faq             : this.event_ck.faq,
            category_id     : 0,
            featured        : 0,
            status          : 0,
            scan_on_event_day_only : 0,

            // organizers options
            options         : this.organisers,
            //selected organizer
            organizer       : this.selected_organiser,
            offline_payment_info :  null,

            //CUSTOM
            e_admin_commission :   null,
            
            short           : '',
            short_url       : route('eventmie.welcome')+'/',
            short_url_prefix       : route('eventmie.welcome')+'/e/',

            slug           : '',
            slug_url       : route('eventmie.events_index')+'/',

     
            
            currency        : '',
            currency_id     : null,
            e_soldout       : 0,

            show_reviews    : 0,

            meta_title       : null,
            meta_description : null,
            meta_keywords   : null,

            aiFields: [
                { value: 'name', label: 'Title', formField: 'title' },
                { value: 'slug', label: 'Slug Url', formField: 'slug' },
                { value: 'short', label: 'Short Url', formField: 'short' },
                { value: 'short_description', label: 'Excerpt', formField: 'excerpt' },
                { value: 'long_description', label: 'Description', formField: 'description' },
                { value: 'faq', label: 'Faq', formField: 'faq' },
                { value: 'meta_title', label: 'Meta Title', formField: 'meta_title' },
                { value: 'meta_description', label: 'Meta Description', formField: 'meta_description' },
                { value: 'meta_tags', label: 'Meta Keywords', formField: 'meta_keywords' },
            ],

            openai_api_key : is_openai_api_key,
            coming_soon    : 0,
            
            
            
            //CUSTOM
        }
    },

    computed: {
        // get global variables
        ...mapState( ['event_id', 'organiser_id', 'event', 'is_dirty']),
        
     
    },

    methods: {

        // update global variables
        ...mapMutations(['add', 'update']),

        editEvent( editor ) {
            
            if(Object.keys(this.event).length > 0)
            {
                this.title          = this.event.title;
                this.excerpt        = this.event.excerpt;
                this.category_id    = this.event.category_id;
                this.organiser_ids  = this.organiser_id ;
                this.featured       = this.event.featured > 0 ? 1 : 0; 
                this.status         = this.event.status > 0 ? 1 : 0;
                this.scan_on_event_day_only = this.event.scan_on_event_day_only > 0 ? 1 : 0;
                this.offline_payment_info = this.event.offline_payment_info;
                //CUSTOM
                this.e_admin_commission = this.event.e_admin_commission;
                this.short           = (this.event.short_url == '' || this.event.short_url == null ) ? '' : this.event.short_url;
                this.slug            = (this.event.slug == '' || this.event.slug == null ) ? '' : this.event.slug;
                this.currency        = this.event.currency;
                this.currency_id     = this.event.currency_id;
                this.e_soldout       = this.event.e_soldout > 0 ? 1 : 0;
                this.show_reviews    = this.event.show_reviews > 0 ? 1 : 0;
                this.coming_soon     = this.event.coming_soon > 0 ? 1 : 0;
                //CUSTOM
            }    
            
            
        },

        // validate data on form submit
        validateForm(event) {
            this.$validator.validateAll().then((result) => {
                if (result) {
                    this.formSubmit(event);            
                }
            });
        },

        // show server validation errors
        serverValidate(serrors) {
            this.$validator.validateAll().then((result) => {
                this.$validator.errors.add(serrors);
            });
        },

        // submit form
        formSubmit(event) {
            // prepare form data for post request
            let post_url = route('eventmie.myevents_store');
            let post_data = new FormData(this.$refs.form);
            
            localStorage.removeItem('aiEventResponses');
            // axios post request
            axios.post(post_url, post_data)
            .then(res => {
                // on success
                // use vuex to update global sponsors array
                if(res.data.status)
                {
                    // fill data to global sponsors array
                    this.add({  
                        event_id        : res.data.id,
                        organiser_id    : res.data.organiser_id , 
                    });

                    
                    this.showNotification('success', trans('em.event_save_success'));
                    
                    if(res.data.slug)
                    {   
                        //create case redirect with slug
                        setTimeout(function() {
                            window.location = route('eventmie.myevents_form',[res.data.slug]);
                        }, 1000);
                    }
                }    

            })
            .catch(error => {
                let serrors = Vue.helpers.axiosErrors(error);
                if (serrors.length) {
                    this.serverValidate(serrors);
                }
            });
        },

        getCategories(){
            let post_url = route('eventmie.myevents_categories');
            
            // axios post request
            axios.get(post_url)
            .then(res => {
                
                if(res.data.status)
                {
                    this.categories = res.data.categories;
                }
                
            })
            .catch(error => {
                let serrors = Vue.helpers.axiosErrors(error);
                if (serrors.length) {
                    this.serverValidate(serrors);
                }
            });
        },

        // slug route
        slugUrlShow(){
            if(this.slug != null)
                return route('eventmie.events_index')+'/'+this.slug;

            return '';
        },

        // get organizers

        getOrganizers(loading, search = null){
            var postUrl     = route('eventmie.get_organizers');
            var _this       = this;
            axios.post(postUrl,{
                'search' :search,
            }).then(res => {
                
                var promise = new Promise(function(resolve, reject) { 
                    _this.options = res.data.organizers;
                    resolve(true);
                }) 
                
                promise 
                    .then(function(successMessage) { 
                        loading(false);
                    }, function(errorMessage) { 
                    //error handler function is invoked 
                        console.log(errorMessage); 
                    }) 
            })
            .catch(error => {
                let serrors = Vue.helpers.axiosErrors(error);
                if (serrors.length) {
                    this.serverValidate(serrors);
                }
            });
        },
        
        // v-select methods
        onSearch(search, loading) {
            loading(true);
            this.search(loading, search, this);
        },

        // v-select methods
        search: _.debounce((loading, search, vm) => {
            
            if(search.length > 0)
                vm.getOrganizers(loading, search);
            else
                loading(false);    
            
        }, 350),


        isDirty() {
            this.add({is_dirty: true});
        },
        isDirtyReset() {
            this.add({is_dirty: false});
        },

        //CUSTOM
        // slug route
        shortUrl(){
            this.short_url     = '';
            
            if(this.short.length > 0)
                this.short_url     = route('eventmie.welcome')+'/'+this.sanitizeTitle(this.short);
            else{

                this.short_url     = route('eventmie.welcome')+'/';
                this.short         = '';
            }    
        },

        slugUrl(){
            this.slug_url     = '';
            
            if(this.slug.length > 0)
                this.slug_url     = route('eventmie.events_index')+'/'+this.sanitizeTitle(this.slug);
            else{

                this.slug_url     = route('eventmie.events_index')+'/';
                this.slug         = '';
            }    
        },

        handleImageAdded: function (file, Editor, cursorLocation, resetUploader, field) {
            if (!file || !file.type.startsWith("image/")) {
                this.showNotification("error", "Invalid file type. Please upload an image.");
                resetUploader();
                return;
            }

            let post_url = route('eventmie.myevents_detail_media'); // Same endpoint for all images
            let formData = new FormData();
            formData.append("image", file);
            formData.append("field", field); // Pass the field parameter

            axios.post(post_url, formData)
                .then(result => {
                    if (result.data && result.data.url) {
                        const url = result.data.url;
                        Editor.insertEmbed(cursorLocation, "image", url);

                    } else {
                        this.showNotification("error", "Image upload failed. Please try again.");
                    }
                    resetUploader();
                })
                .catch(err => {
                    console.error(err);
                    this.showNotification("error", "An error occurred during the upload.");
                });
        },

        applyAIField() {

            let events = this.aiResponses.events;
            console.log('events', events.length > 0 );
            if (events.length > 0) {
                const firstEvent = events[0];
                this.aiFields.forEach((field) => {
                    console.log('field', field);
                    if (firstEvent[field.value]) {
                        console.log('field.formField', field.formField);
                        this.$set(this, field.formField, firstEvent[field.value]);
                    }
                });
                
            }
        },

        loadAIResponses() {
            const stored = localStorage.getItem('aiEventResponses');
            
            this.aiResponses = stored ? JSON.parse(stored) : [];

            this.applyAIField()
        },


    },

    mounted(){
        
        this.isDirtyReset();
        if(this.categories.length == 0)
            this.getCategories();
        
        if(this.event_id) {
            var $this = this;
            
            this.getMyEvent().then(function (response){
                $this.editEvent();
                $this.$refs.currency.getSelectedCurrencies($this.event.currency_object);  
            });
            
        }else{

            this.loadAIResponses();
        }
        
    
    },

    watch: {
        // active when organizer search 
        organizer: function () {
            this.organiser_ids = this.organizer != null ?  this.organizer.id : null;
        },

        short : function(){
            this.shortUrl();
        },

        slug : function(){
            this.slugUrl();
        }
    }

    
}
</script>