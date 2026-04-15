<?php

namespace Classiebit\Eventmie\Http\Controllers;
use App\Http\Controllers\Controller; 
use Facades\Classiebit\Eventmie\Eventmie;


use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Intervention\Image\Facades\Image;
use Illuminate\Support\Carbon;
use Carbon\CarbonPeriod;
use Auth;
use Redirect;
use File;
use Classiebit\Eventmie\Models\Booking;
use Classiebit\Eventmie\Models\Event;
use Classiebit\Eventmie\Models\Ticket;
use Classiebit\Eventmie\Models\User;
use Classiebit\Eventmie\Models\Category;
use Classiebit\Eventmie\Models\Country;
use Classiebit\Eventmie\Models\Schedule;
use Classiebit\Eventmie\Models\Tag;

use Classiebit\Eventmie\Models\Tax;
use Classiebit\Eventmie\Notifications\MailNotification;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Throwable;
use DB;
use Classiebit\Eventmie\Models\Venue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Auth\Events\Registered;
use DateTime;

class MyEventsController extends Controller
{
        /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        // language change
        $this->middleware('common');

        // exclude routes
        $this->middleware('organiser')->except(['delete_event']);
        
        $this->event    = new Event;

        $this->ticket   = new Ticket;

        $this->category = new Category;

        $this->country  = new Country;

        $this->schedule = new Schedule;

        $this->tag      = new Tag;

        $this->tax      = new Tax;

        $this->booking  = new Booking;
        
        $this->organiser_id = null;   
    }

    /**
     *  my event for particular ogrganiser
     */

    // only organiser can see own events and admin or customer can't see organiser events 

    public function index($view = 'eventmie::myevents.index', $extra = [])
    {
        // get prifex from eventmie config
        $path = false;
        if(!empty(config('eventmie.route.prefix')))
            $path = config('eventmie.route.prefix');

        // admin can't see organiser bookings
        if(Auth::user()->hasRole('admin'))
        {
            return redirect()->route('voyager.events.index');   
        }
        
        return Eventmie::view($view, compact('path', 'extra'));
    }

    /**
     *  my  event for particular organiser
     */

    public function get_myevents(Request $request)
    {
        if(Auth::user()->hasRole('admin'))
        {
            return redirect()->route('voyager.events.index');   
        }

        $params   = [
            'organiser_id' => Auth::id(),
        ];

        $myevents    = $this->event->get_my_events($params);

        if(empty($myevents))
            return error(__('eventmie-pro::em.event').' '.__('eventmie-pro::em.not_found'), Response::HTTP_BAD_REQUEST );
        
        $myevents = $this->get_sub_organizers($myevents);

        return response([
            'myevents'=> $myevents->jsonSerialize(),
        ], Response::HTTP_OK);

    }

    /**
     *  my all  event for particular organiser
     */

    public function get_all_myevents()
    {
        if(Auth::user()->hasRole('admin'))
        {
            return redirect()->route('voyager.events.index');   
        }

        $params   = [
            'organiser_id' => Auth::id(),
        ];

        $myevents    = $this->event->get_all_myevents($params);

        if(empty($myevents))
            return error(__('eventmie-pro::em.event').' '.__('eventmie-pro::em.not_found'), Response::HTTP_BAD_REQUEST );
        
        return response([
            'myevents'=> $myevents,
        ], Response::HTTP_OK);

    }

   
    
    // check login user role
    protected function is_admin(Request $request)
    {
        // if login user is Organiser then 
        // organiser id = Auth::id();
        $this->organiser_id = Auth::id();

        // if admin is creating event
        // then user Auth::id() as $organiser_id
        // and organiser id will be the id selected from Vue dropdown
        if(Auth::user()->hasRole('admin'))
        {
            $request->validate([
                'organiser_id'       => 'required|numeric|min:1|regex:^[1-9][0-9]*$^',
            ], [
                'organiser_id.*' => __('eventmie-pro::em.organiser').' '.__('eventmie-pro::em.required'),
            ]);
            $this->organiser_id = $request->organiser_id;
        }

    }


    /**
     * Create-edit event
     *
     * @return array
     */
    public function form($slug = null, $view = 'eventmie::events.form', $extra = [])
    {
        
        $event  = [];
        
        // get event by event_slug
        if($slug)
        {
            $event  = $this->event->get_event($slug);
            $event  = $event->makeVisible('online_location');
            // user can't edit other user event but only admin can edit event's other users
            if(!Auth::user()->hasRole('admin') && Auth::id() != $event->user_id)
                return redirect()->route('eventmie.events_index');
        }
    
        $organisers = [];
        // fetch organisers dropdown
        // only if login user is admin
        if(Auth::user()->hasRole('admin'))
        {
            // fetch organisers
            $organisers    = $this->event->get_organizers(null);
            foreach($organisers as $key => $val)
                $organisers[$key]->name = $val->name.'  ( '.$val->email.' )';

            if($slug)
            {
                // in case of edit event, organiser_id won't change
                $this->organiser_id = $event->user_id;    
            }
        }
        
        $organiser_id             = $this->organiser_id ? $this->organiser_id : 0;
        $selected_organiser       = User::find($this->organiser_id);

        $is_openai_api_key = setting('ai.openai_api_key') ?: env('OPENAI_API_KEY', false);
        
        return Eventmie::view($view, compact('event', 'organisers', 'organiser_id', 'extra', 'selected_organiser', 'is_openai_api_key'));
    }

    // create event
    public function store(Request $request)
    {
        // if logged in user is admin
        $this->is_admin($request);
        
        // 1. validate data
        $request->validate([
            'title'             => 'required|max:256',
            'excerpt'           => 'required|max:512',
            'slug'              => 'required|max:512',
            'category_id'       => 'required|numeric|min:1|regex:^[1-9][0-9]*$^',
            'description'       => 'required',
            'faq'               => 'nullable',
            'offline_payment_info' => 'nullable|max:256',
            'scan_on_event_day_only' => 'nullable|boolean',
        ], [
            'category_id.*' => __('eventmie-pro::em.category').' '.__('eventmie-pro::em.required')
        ]);

        
        $result             = (object) [];
        $result->title      = null;
        $result->excerpt    = null;
        $result->slug       = null;
        
        // in case of edit
        if(!empty($request->event_id))
        {
            $request->validate([
                'event_id'       => 'required|numeric|min:1|regex:^[1-9][0-9]*$^',
            ]);

            // check this event id have login user relationship
            $result      = (object) $this->event->get_user_event($request->event_id, $this->organiser_id);
        
            if(empty($result))
                return error('access denied', Response::HTTP_BAD_REQUEST );
    
        }
        
        // title is not equal to before title then apply unique column rule    
        if($result->title != $request->title)
        {
            $request->validate([
                'title'             => 'unique:events,title',
            ]);
        }
        
        // slug is not equal to before slug then apply unique column rule    
        if($result->slug != $request->slug)
        {
            $request->validate([
                'slug'             => 'unique:events,slug',
            ]);
        }

        $params = [
            "title"         => $request->title,
            "excerpt"       => $request->excerpt,
            "slug"          => $this->slugify($request->slug),
            "description"   => $request->description,
            "faq"           => $request->faq,
            "category_id"   => $request->category_id,
            "featured"      => 0,
            "offline_payment_info" => $request->offline_payment_info,
            "scan_on_event_day_only" => $request->scan_on_event_day_only ? 1 : 0,
        ];

        //featured
        if(!empty($request->featured))
        {
            $request->validate([
                'featured'       => 'required|numeric|min:1|regex:^[1-9][0-9]*$^',
            ]);

            $params["featured"]       = $request->featured;
        }

        // Admin controls status via checkbox
        if(Auth::user()->hasRole('admin'))
        {
            $status             = (int) $request->status;
            $params["status"]   = $status ? 1 : 0;
        }
        else
        {
            // organizer event status will be controlled by admin
            // - when organizer login
            // - when creating event
            if(empty($request->event_id))
            {
                // - manual approval on
                if(setting('multi-vendor.verify_publish'))
                {
                    $params["status"] = 0;
                }
                else
                {
                    // - manual approval off
                    $params["status"] = 1;
                }
            }
        }
        
        // only at the time of event create
        if(!$request->event_id)
        {
            $params["user_id"]       = $this->organiser_id;
            $params["item_sku"]      = (string) time().rand(1,98);
        }
        
        $event    = $this->event->save_event($params, $request->event_id);
        
        if(empty($event))
            return error(__('eventmie-pro::em.event_not_created'), Response::HTTP_BAD_REQUEST );

        // ====================== Notification ====================== 
        //send notification after bookings
        $msg[]                  = __('eventmie-pro::em.event').' - '.$event->title;
        $extra_lines            = $msg;
        $mail['mail_subject']   = __('eventmie-pro::em.event_created');
        // in case of update
        if(!empty($request->event_id))
            $mail['mail_subject']   = __('eventmie-pro::em.event_updated');

        $mail['mail_message']   = __('eventmie-pro::em.event_info');
        $mail['action_title']   = __('eventmie-pro::em.manage_events');
        $mail['action_url']     = route('eventmie.myevents_index');
        $mail['n_type']         = "events";

        $notification_ids       = [1, $this->organiser_id];
        
        $users = User::whereIn('id', $notification_ids)->get();
        try {
            \Notification::locale(\App::getLocale())->send($users, new MailNotification($mail, $extra_lines));
        } catch (\Throwable $th) {}
        // ====================== Notification ======================     
        
        
        // in case of create
        if(empty($request->event_id))
        {
            // set step complete
            $this->complete_step($event->is_publishable, 'detail', $event->id);
            return response()->json(['status' => true, 'id' => $event->id, 'organiser_id' => $event->user_id , 'slug' => $event->slug ]);
        }    
        // update event in case of edit
        $event      = $this->event->get_user_event($request->event_id, $this->organiser_id);
        return response()->json(['status' => true, 'slug' => $event->slug]);    
    }

    // complete specific step
    protected function complete_step($is_publishable = [], $type = 'detail', $event_id = null)
    {
        if(!empty($is_publishable))
            $is_publishable             = json_decode($is_publishable, true);

        $is_publishable[$type]      = 1;
        
        // save is_publishable
        $params     = ['is_publishable' => json_encode($is_publishable)];
        $status     = $this->event->save_event($params, $event_id);

        return true;
    }

    // crate media of event
    public function store_media(Request $request)
    {
        // if logged in user is admin
        $this->is_admin($request);

        $images    = [];
        $thumbnail = null;

        // 1. validate data
        $request->validate([
            'event_id'      => 'required|numeric|min:1|regex:^[1-9][0-9]*$^',
            'thumbnail'     => 'required',
        ]);

        // vedio link optional so if have vedio ling then validation apply
        if(!empty($request->video_link))
        {
            $request->validate([
                'video_link'    => 'required',
            ]);
        }
        
        $result              = [];
        // check this event id have login user or not
        $result    = $this->event->get_user_event($request->event_id, $this->organiser_id);

        if(empty($result))
        {
            return error('access denied', Response::HTTP_BAD_REQUEST );
        }
    
        // for multiple image
        $path = 'events/'.Carbon::now()->format('FY').'/';
        $storageDisk = getDisk(); // Get current storage disk

        // for thumbnail
        if(!empty($_REQUEST['thumbnail'])) 
        { 
            $params  = [
                'image'  => $_REQUEST['thumbnail'],
                'path'   => 'events',
                'width'  => 512,
                'height' => 512,  
            ];
            $thumbnail   = $this->upload_base64_image($params, $storageDisk);
        }

        // for image
        if($request->hasfile('images')) 
        { 
            // if have  image and database have images no images this event then apply this rule 
            $request->validate([
                'images'        => 'required',
                'images.*'      => 'mimes:jpeg,png,jpg,gif,svg',
            ]); 
        
            $files = $request->file('images');
    
            foreach($files as  $key => $file)
            {
                $extension       = $file->getClientOriginalExtension(); // getting image extension
                $image[$key]     = time().rand(1,988).'.'.'webp';

                $image_resize    = Image::make($file)->encode('webp', 90)->resize(854, null, function ($constraint) {
                    $constraint->aspectRatio();
                });


                if ($storageDisk == 's3') {
                    
                    // Store directly in S3
                    Storage::disk('s3')->put($path.$image[$key], $image_resize);

                } else {
                    // if directory not exist then create directiory
                    if (! File::exists(storage_path('/app/public/').$path)) {
                        File::makeDirectory(storage_path('/app/public/').$path, 0775, true);
                    }
                
                    $image_resize->save(storage_path('/app/public/'.$path.$image[$key]));
                }
                $images[$key]    = $path.$image[$key];
            }
        }
        
        $params = [
            "thumbnail"     => !empty($thumbnail) ? $path.$thumbnail : null ,
            "video_link"    => $request->video_link,
            "user_id"       => $this->organiser_id,
        ];  

        // if images uploaded
        if(!empty($images))
        {
            if(!empty($result->images))
            {
                $exiting_images = json_decode($result->images, true);

                $images = array_merge($images, $exiting_images);
            }

            $params["images"] = json_encode(array_values($images));

        }    
        
        $status   = $this->event->save_event($params, $request->event_id);

        if(empty($status))
        {
            return error('Database failure!', Response::HTTP_BAD_REQUEST );
        }

        // get media  related event_id who have created now
        $images   = $this->event->get_user_event($request->event_id, $this->organiser_id);

        // set step complete
        $this->complete_step($images->is_publishable, 'media', $request->event_id);

        return response()->json(['images' => $images, 'status' => true]);
    }

    // crate location of event
    public function store_location(Request $request)
    {
        // if logged in user is admin
        $this->is_admin($request);

        // 1. validate data
        $request->validate([
            'event_id'          => 'required|numeric|min:1|regex:^[1-9][0-9]*$^',
            'country_id'        => 'numeric|min:0',
            // 'venue'             => 'required|max:256',
            'address'           => 'max:512',
            'city'              => 'max:256',
            'state'             => 'max:256',
            'zipcode'           => 'max:64',
            'latitude'          => ['nullable','regex:/^[-]?(([0-8]?[0-9])\.(\d+))|(90(\.0+)?)$/'],
            'longitude'         => ['nullable','regex:/^[-]?((((1[0-7][0-9])|([0-9]?[0-9]))\.(\d+))|180(\.0+)?)$/'],
            'online_location'   => 'nullable|string',
            
        ]);

        
        if(empty($request->online_event))
        {
            $request->validate([
                'venues_ids'        => 'required'
            ]);
        }

        $venue = Venue::whereId($request->venues_ids)->first();

        $params = [
            "country_id"    => !empty($venue) ? $venue->country_id : 0,
            "venue"         => !empty($venue) ? $venue->title : null,
            "address"       => !empty($venue) ? $venue->address : null,
            "city"          => !empty($venue) ? $venue->city : null,
            "zipcode"       => !empty($venue) ? $venue->zipcode : null,
            "state"         => !empty($venue) ? $venue->state : null,
            "latitude"      => !empty($venue) ? $venue->glat : null,
            "longitude"     => !empty($venue) ? $venue->glong : null,
            "online_location" => $request->online_location
        ];

        // only at the time of event create
        if(!$request->event_id)
        {
            $params["user_id"]       = $this->organiser_id;
        }

        // check this event id have login user or not
        $check_event    = $this->event->get_user_event($request->event_id, $this->organiser_id);
        if(empty($check_event))
        {
            return error('access denied', Response::HTTP_BAD_REQUEST );
        }

        $location   = $this->event->save_event($params, $request->event_id);
        if(empty($location))
        {
            return error('Database failure!', Response::HTTP_BAD_REQUEST );
        }

        // get update event
        $event    = $this->event->get_user_event($request->event_id, $this->organiser_id);

        $venues_ids = [];
        if(!empty($request->venues_ids))
            $venues_ids = explode(",",$request->venues_ids);

        $event->venues()->sync($venues_ids);
        
        // set step complete
        $this->complete_step($event->is_publishable, 'location', $request->event_id);
        
        return response()->json(['status' => true, 'event' => $event]);
    }    

    // crate timing of event
    public function store_timing(Request $request)
    {   
        // if logged in user is admin
        $this->is_admin($request);

        $request->validate([
            'event_id'          => 'required',
        ]); 
        
        $check_event    = $this->event->get_user_event($request->event_id, $this->organiser_id);

        if(empty($check_event))
        {
            return error('access denied!', Response::HTTP_BAD_REQUEST );
        }

        $data           = [];
        $schedules      = [];

        $repetitive     = (int) $request->repetitive;
        
        if($repetitive)
        {
            $repetitive_event   = $this->prepare_repetitive_event($request);
            
            //=======================Update schedule case=============================================
            
            // update schedule true then return response to vue 
            if(!empty($repetitive_event['update']))
            {
                if($repetitive_event['update_schedule'] == true) 
                    return response()->json(['status' => true]);

                
                if($repetitive_event['update_schedule'] == false) 
                {
                    $msg = __('eventmie-pro::em.schedules_not_updated');
                    return error($msg, Response::HTTP_BAD_REQUEST );
                }
            }        
            //=====================================End==============================================    

                
            if(!$repetitive_event['status'])
                return error($repetitive_event['error'], Response::HTTP_BAD_REQUEST );
            
            $data               = $repetitive_event['repetitive_event']['data'];
            $schedules          = $repetitive_event['repetitive_event']['schedules'];
        }
        else
        {
            $single_event       = $this->prepare_single_event($request);

            if(!$single_event['status'])
                return error($single_event['error'], Response::HTTP_BAD_REQUEST );

            // === Delete schedules if have any schedules in case of single repetitive event ===            
                
                // if changing event from repetitive to normal, then delete all schedules
                if($check_event->repetitive)
                {
                    $params  = [
                        'event_id'          => $request->event_id,
                        'user_id'           => $this->organiser_id,
                    ];
                    
                    // delete old schedule because changeid_date have true
                    $delete_schedule  = $this->schedule->delete_schedule($params); 
                    
                    if(empty($delete_schedule))
                    {
                        $msg = __('eventmie-pro::em.schedules_not_updated');
                        return error($msg, Response::HTTP_BAD_REQUEST );
                    }
                       
                }    
            // ==== End ====    

            $data               = $single_event['data'];
        }
        
        $event_timing           = $this->event->save_event($data, $request->event_id);

        if(empty($event_timing))
            return error('Database failure!', Response::HTTP_BAD_REQUEST);


        // in case of repetitive event
        if(!empty($schedules))
        {
            // create repetitive event  schedule 
            $schedule      =  $this->schedule->create_schedule($schedules, $request->event_id);
            
            if(empty($schedule))
            {
                $msg = __('eventmie-pro::em.schedules_not_updated');
                return error($msg, Response::HTTP_BAD_REQUEST );
            }
        }
        
        // get update event
        $event    = $this->event->get_user_event($request->event_id, $this->organiser_id);
        // set step complete
        $this->complete_step($event->is_publishable, 'timing', $request->event_id);

        return response()->json(['status' => true]);
    }

    // add tags to event
    public function store_event_tags(Request $request)
    {
        // if logged in user is admin
        $this->is_admin($request);

        $request->validate([
            'event_id'        => 'required',
        ]);
        
        // check event is valid or not
        $check_event    = $this->event->get_user_event($request->event_id, $this->organiser_id);

        if(empty($check_event))
        {
            return error('access denied!', Response::HTTP_BAD_REQUEST );
        }

        $event_tags     = [];
          
        // event_tags array optional  
        
        if(!empty($request->tags_ids))
        {
            // comma value to conver to array for tags
            $tags_ids       = explode(',', $request->tags_ids);
            
            // check tag and login user relationship 
            $tags           = Tag::whereIn('id', $tags_ids)
                                        ->where(['organizer_id' => $this->organiser_id])
                                        ->get();
            $tags           = to_array($tags);
            if(empty($tags))
            {
                $msg = __('eventmie-pro::em.tag').' '.__('eventmie-pro::em.not_found');
                return response()->json(['status' => false, 'message' => $msg ]);
            }

            foreach($tags as $key => $value)
                $event_tags[$key]['tag_id']      = $value['id'];
            
        }    
        
        $params = [
            'event_tags'     => $event_tags,
            "event_id"       => $request->event_id,
            "user_id"        => $this->organiser_id,
        ];
        
        $status = $this->event->event_tags($params);
        
        
        $msg = __('eventmie-pro::em.event_save_success');
        return response()->json(['status' => true, 'message' => $msg ]);

    }

    
    // store seo for event
    public function store_seo(Request $request)
    {
        // if logged in user is admin
        $this->is_admin($request);

        // 1. validate data
        $request->validate([
            'meta_title'             => 'max:256',
            'meta_keywords'          => 'max:256',
            'meta_description'       => 'max:512',
        ]);

        $params = [
            "meta_title"         => $request->meta_title,
            "meta_keywords"      => $request->meta_keywords,
            "meta_description"   => $request->meta_description,
          
        ];

        
        // check this event id have login user or not
        $check_event    = $this->event->get_user_event($request->event_id, $this->organiser_id);

        if(empty($check_event))
        {
            return error('access denied', Response::HTTP_BAD_REQUEST );
        }

        $seo   = $this->event->save_event($params, $request->event_id);
        
        if(empty($seo))
        {
            return error('Database failure!', Response::HTTP_BAD_REQUEST );
        }

        // get update event
        $event    = $this->event->get_user_event($request->event_id, $this->organiser_id);
        
        return response()->json(['status' => true, 'event' => $event]);
    }   

    // publish event
    public function event_publish(Request $request)
    {
        // if logged in user is admin
        $this->is_admin($request);

        $request->validate([
            'event_id'       => 'required|numeric|min:1|regex:^[1-9][0-9]*$^',
        ]);
        
        // check event is valid or not
        $event    = $this->event->get_user_event($request->event_id, $this->organiser_id);

        if(empty($event))
        {
            return error('access denied!', Response::HTTP_BAD_REQUEST );
        }

        // check all step is completed or not 
        $is_publishable     =  json_decode($event->is_publishable, true);
        
        if(count($is_publishable) < 5)
            return error(__('eventmie-pro::em.please_complete_steps'), Response::HTTP_BAD_REQUEST );

        // do not unpublish in demo mode
        if(config('voyager.demo_mode'))
        {
            if($event->publish)
                return error('Demo mode', Response::HTTP_BAD_REQUEST );
        }
        
        $params  = [
            'publish'      => $event->publish == 1 ? 0 : 1,
        ];

        $publish_event    = $this->event->save_event($params, $request->event_id);

        if(empty($publish_event))
        {
            return error('Database failure!', Response::HTTP_BAD_REQUEST );
        }

        return response()->json(['status' => true ]);

    }

    // get event
    public function get_user_event(Request $request)
    {
        // if logged in user is admin
        $this->is_admin($request);

        $request->validate([
            'event_id'        => 'required',
            
        ]);
        
        // check event is valid or not
        $event    = $this->event->get_user_event($request->event_id, $this->organiser_id);

        $event    = $event->makeVisible('online_location');
        // check event is online or not
        $event->online_event    = (!empty($event->online_location)) ? 1 : 0; 

        if(empty($event))
        {
            return error('access denied!', Response::HTTP_BAD_REQUEST );
        }

        return response()->json(['status' => true, 'event' => $event ]);

    }

    /**
     * The tags that belong to the event.
     */
    public function tags()
    {
        return $this->belongsToMany(Tag::class);
    }

      
    
    // get all countries
    public function countries()
    {
        $countries = $this->country->get_countries();

        if(empty($countries))
        {
            return response()->json(['status' => false]);    
        }
        return response()->json(['status' => true, 'countries' => $countries ]);
        
    }

    
    /**
     *   only admin can delete event
     */
    public function delete_event($slug = null)
    {   
        if(config('voyager.demo_mode'))
        {
            return redirect()
            ->route("voyager.events.index")
            ->with([
                'message'    => 'Demo mode',
                'alert-type' => 'info',
            ]);
        }
        
        // only admin can delete event
        
        if(Auth::check() && !Auth::user()->hasRole('admin'))
        {
            return redirect()->route('eventmie.events');
        }

        // get event by event_slug
        if(empty($slug))
            return error('Event Not Found!', Response::HTTP_BAD_REQUEST );
        

        $event = $this->event->get_event($slug);
        
        if(empty($event))
            return error('Event Not Found!', Response::HTTP_BAD_REQUEST );

        $params    = [
            'event_id'     => $event->id,
        ];

        $delete_event     = $this->event->delete_event($params);

        if(empty($delete_event))
        {
            return error('Event Could Not Deleted!', Response::HTTP_BAD_REQUEST );   
        }

        $msg = __('eventmie-pro::em.event_deleted');
        
        return redirect()
        ->route("voyager.events.index")
        ->with([
            'message'    => $msg,
            'alert-type' => 'success',
        ]); 
        
    }

    /**
     * export_attendees
     */

    public function export_attendees($slug)
    {
        // check event is valid or not
        $event    = $this->event->get_event($slug);
        if(empty($event))
        {
            return error('access denied!', Response::HTTP_BAD_REQUEST );
        }
        
        $params   = [
            'event_id' => $event->id,
        ];

        // get particular event's bookings
        $bookings = $this->booking->get_event_bookings($params);
        if(empty($bookings))
            return error_redirect('Booking Not Found!');

        // customize column values
        $bookings_csv = [];
        foreach($bookings as $key => $item)
        {
            $bookings[$key]['event_repetitive'] = $item['event_repetitive'] ? __('eventmie-pro::em.yes') : __('eventmie-pro::em.no');
            $bookings[$key]['is_paid']          = $item['is_paid'] ? __('eventmie-pro::em.yes') : __('eventmie-pro::em.no');
            
            
            if($item['booking_cancel'] == 1)
                $bookings[$key]['booking_cancel']       = __('eventmie-pro::em.pending');
            elseif($item['booking_cancel'] == 2)
                $bookings[$key]['booking_cancel']       = __('eventmie-pro::em.approved');
            elseif($item['booking_cancel'] == 3)
                $bookings[$key]['booking_cancel']       = __('eventmie-pro::em.refunded');
            else
                $bookings[$key]['booking_cancel']   = __('eventmie-pro::em.no_cancellation');

            $bookings[$key]['order_number']         = "'".$item['order_number']."'";

            
            if($item['status'])
                $bookings[$key]['status']           = __('eventmie-pro::em.enabled');
            else
                $bookings[$key]['status']           = __('eventmie-pro::em.disabled');

            
            $bookings[$key]['checked_in']           = $item['actual_checked_in'].' / '.$item['quantity'];
        }    

        // convert array to collection for csv
        $bookings = collect($bookings);

        // create object of laracsv
        $csvExporter = new \Laracsv\Export();
    
        // create csv 
        $csvExporter->build($bookings, [
            
            //events fields which will be include
            'id',
            
            'itm_sku',
            'event_category',
            'event_title',
            'event_start_date',
            'event_end_date',
            'event_start_time',
            'event_end_time',
            'event_repetitive',

            'customer_name', 
            'customer_email', 

            'order_number',
            'ticket_title',
            'ticket_price',
            'price',
            'quantity', 
            'tax',
            'net_price',
            'currency',
            'transaction_id',
            'is_paid',
            'payment_type',
            
            'booking_cancel',
            'status',
            'checked_in',

            'created_at', 
            'updated_at'
        ]);
        
        // download csv
        $csvExporter->download($event->slug.'-attendies.csv');
    } 
    

    /* ==================== Private fucntions ==================== */
    
    /**
     *  Upload base64 image 
     */
    protected function upload_base64_image($params = [], $storageDisk)
    {
        if(!empty($params['image'])) 
        { 
            // Extract base64 data from data URL if present
            $image = $params['image'];
            
            // Check if it's a data URL (starts with data:image)
            if (preg_match('/^data:image\/(\w+);base64,/', $image, $matches)) {
                // Extract the base64 part after the comma
                $image = preg_replace('/^data:image\/\w+;base64,/', '', $image);
            }
            
            // Clean up the base64 string
            $image = str_replace(' ', '+', $image);
            
            // Decode the base64 image
            $imageData = base64_decode($image);
            
            if ($imageData === false) {
                return null;
            }

            // Generate base filename (without extension)
            if(class_exists('\Str'))
                $baseFilename = time().\Str::random(10);
            else
                $baseFilename = time().str_random(10);
            
            // Resized thumbnail filename (webp)
            $filename = $baseFilename.'.webp';
            
            // Original big image filename
            $bigFilename = $baseFilename.'_big.webp';
            
            $path = '/storage/'.$params['path'].'/'.Carbon::now()->format('FY').'/';

            // Create image instance for resized version
            $image_resize = Image::make($imageData);
            
            // Maintain aspect ratio while resizing
            $image_resize->resize($params['width'], $params['height'], function ($constraint) {
                $constraint->aspectRatio();
                $constraint->upsize(); // Prevent upsizing if image is smaller
            });
            
            // Encode to webp with high quality (90-100 is recommended for webp)
            $image_resize->encode('webp', 100);

            // Create original image instance (no resizing, no compression)
            $image_original = Image::make($imageData);

            // Maintain aspect ratio while resizing
            $image_original->resize($params['width']*2, $params['height']*2, function ($constraint) {
                $constraint->aspectRatio();
                $constraint->upsize(); // Prevent upsizing if image is smaller
            });

            // Encode to jpeg with maximum quality (100) for original
            $image_original->encode('webp', 100);

            if ($storageDisk == 's3') {

                $path = $params['path'].'/'.Carbon::now()->format('FY').'/';

                // Store resized thumbnail in S3
                Storage::disk('s3')->put($path.$filename, $image_resize);
                
                // Store original big image in S3
                Storage::disk('s3')->put($path.$bigFilename, $image_original);

            } else {

                // first check if directory exists or not
                if (! File::exists(public_path().$path)) {
                    File::makeDirectory(public_path().$path, 0775, true);
                }
        
                // Save resized thumbnail
                $image_resize->save(public_path($path . $filename));
                
                // Save original big image
                $image_original->save(public_path($path . $bigFilename));
            }
            
            return  $filename;
        }
    } 

    /**
     *  prepare_single_event
     */

    protected function prepare_single_event(Request $request)
    {
        $event = Event::where(['id' => $request->event_id])->first();
        
        // start validation will not apply if database start_date and request start is same
        if($event->start_date != $request->start_date)
        {
            $request->validate([
                'start_date'        => 'required|date|after_or_equal:today',
            ]);
           
        }

        // if logged in user is admin
        $this->is_admin($request);

        // 1. validate data
        $request->validate([
            'end_date'          => 'required|date|after_or_equal:start_date',
            'start_time'        => 'required|date_format:H:i:s',
            'end_time'          => 'required|date_format:H:i:s',
        ]);

        $data = [
            "start_date"        => serverTimezone($request->start_date.' '.$request->start_time, 'Y-m-d H:i:s', 'Y-m-d'),
            "start_time"        => serverTimezone($request->start_date.' '.$request->start_time, 'Y-m-d H:i:s', 'H:i:s'),
            "end_date"          => serverTimezone($request->end_date.' '.$request->end_time, 'Y-m-d H:i:s', 'Y-m-d'),
            "end_time"          => serverTimezone($request->end_date.' '.$request->end_time, 'Y-m-d H:i:s', 'H:i:s'),
            "repetitive"        => $request->repetitive,
        ];

        return [
            'status'    => true, 
            'data'      => $data
        ];
    }

    /**
     * prepare_repetitive_event
     */
   
    protected function prepare_repetitive_event(Request $request)
    {
        // if logged in user is admin
        $this->is_admin($request);

        $request->validate([
            'end_date'          => 'required|date|after_or_equal:start_date',
            // 'start_time'        => 'required|date_format:H:i:s',
            // 'end_time'          => 'required|date_format:H:i:s',
            'repetitive'        => 'required|numeric|between:1,1',
            'repetitive_type'   => 'required|numeric|between:1,3',
        ]);
        
        $event = Event::where(['id' => $request->event_id])->first();
        

        // start validation will not apply if database start_date and request start is same
        if($event->start_date != $request->start_date)
        {
            $request->validate([
                'start_date'        => 'required|date|after_or_equal:today',
            ]);
           
        }

        // 1. count_months => start_date & end_date
        // 2. months_dates => start_date & end_date
            // $months_dates[0]['from_date'] 
            // $months_dates[0]['to_date'] 

            // $months_dates[1]['from_date'] 
            // $months_dates[2]['to_date'] 

        // 3. count_months == count(repetitive_dates) == count(from_time) == count(to_time)
            // return error('Error message!', Response::HTTP_BAD_REQUEST );
        
        // Parse input dates
        $start_date = DateTime::createFromFormat('Y-m-d', $request->start_date);
        $end_date = DateTime::createFromFormat('Y-m-d', $request->end_date);

        // Ensure end_date is after start_date
        if ($end_date < $start_date) {
            [$start_date, $end_date] = [$end_date, $start_date];
        }

        // Set to first day of start month and last day of end month
        $start_month = new DateTime($start_date->format('Y-m-01'));
        $end_month = new DateTime($end_date->format('Y-m-t')); // 't' gives last day of month

        // Calculate months (inclusive)
        $interval = $start_month->diff($end_month);
        $count_months = ($interval->y * 12) + $interval->m + 1; // +1 to include both months

        // Handle same month case
        if ($start_month->format('Y-m') === $end_month->format('Y-m')) {
            $count_months = 1;
        }

        // validate from_time and to_time
        // $request->validate([
        //     'from_time'             => ['required', 'array', "min:$count_months", "max:$count_months"],
        //     'to_time'               => ['required', 'array', "min:$count_months", "max:$count_months"],
        // ]);

        $repetitive_type = (int) $request->repetitive_type;

        

        // count_months == count_repetitive_dates
        // repetitive dates
        if( ($repetitive_type === 1 || $repetitive_type === 3) && !empty($request->repetitive_dates))
        {
            // $request->validate([
            //     'repetitive_dates'       => ['required', 'array', "min:$count_months", "max:$count_months"],
            // ]);

            
            $messages = [
                'repetitive_date.required' => 'At Least One Field Required!',
            ];

            // at least one field is required
            Validator::make($request->all(), [
                'repetitive_date' => Rule::requiredIf(function () use ($request) {
                    
                    foreach($request->repetitive_dates as $key => $item)
                    {
                        if(!empty($item))
                        {
                            return false;
                        }
                    }
                    return true;
                }),
            ], $messages)->validate();

            foreach($request->repetitive_dates as $key => $item)
            {
                if( $request->from_time[$key] != 'Invalid date' ||  $request->to_time[$key] != 'Invalid date' || !empty($item)  )
                {
                    $request->validate([
                        'repetitive_dates.'.$key     => ['required', 'regex:/^[0-9 ,]+$/i'], 
                        'from_time.'.$key           => ['required', 'date_format:H:i:s'],
                        'to_time.'.$key             => ['required', 'date_format:H:i:s'],
                    ],[
                        'repetitive_dates.'.$key.'.required' =>  '#'.($key+1).' Schedule :- The Repetitive Dates is required',
                        'from_time.'.$key.'.date_format' =>  '#'.($key+1).' Schedule :- The Start time is required',
                        'to_time.'.$key.'.date_format' =>  '#'.($key+1).' Schedule :- The End time is required',
                    ]);
                    
                }
            }
        }
            
        // count_months == count_repetitive_days
        // repetitive days
        if( ($repetitive_type === 2) && !empty($request->repetitive_days))
        {
            $request->validate([
                'repetitive_days'       => ['required', 'array', "min:$count_months", "max:$count_months"],
                // 'repetitive_days.*'     => ['required', 'regex:/^[0-9 ,]+$/i'],
            ]);

            $messages = [
                'repetitive_day.required' => 'At Least One Field Required!',
            ];

            // at least one field is required
            Validator::make($request->all(), [
                'repetitive_day' => Rule::requiredIf(function () use ($request) {
                    
                    foreach($request->repetitive_days as $key => $item)
                    {
                        if(!empty($item))
                        {
                            return false;
                        }
                    }
                    return true;
                }),
            ], $messages)->validate();

            foreach($request->repetitive_days as $key => $item)
            {
                if( $request->from_time[$key] != 'Invalid date' ||  $request->to_time[$key] != 'Invalid date' || !empty($item)  )
                {
                    $request->validate([
                        'repetitive_days.'.$key     => ['required', 'regex:/^[0-9 ,]+$/i'], 
                        'from_time.'.$key           => ['required', 'date_format:H:i:s'],
                        'to_time.'.$key             => ['required', 'date_format:H:i:s'],
                    ],[
                        'repetitive_days.'.$key.'.required' =>  '#'.($key+1).' Schedule :- The Repetitive Days is required',
                        'from_time.'.$key.'.date_format' =>  '#'.($key+1).' Schedule :- The Start time is required',
                        'to_time.'.$key.'.date_format' =>  '#'.($key+1).' Schedule :- The End time is required',
                    ]);
                    
                }
            }
        }

        $start_date     = \Carbon\Carbon::createFromFormat('Y-m-d', $request->start_date)->modify('first day of this month');
        $end_date       = \Carbon\Carbon::createFromFormat('Y-m-d', $request->end_date)->modify('last day of this month');
        
        // get months name between two dates
        $month_names_temp = CarbonPeriod::create($start_date, '1 month', $end_date);
        

        $month_names     = [];
        $from_date       = [];
        $to_date         = [];
        
        foreach ($month_names_temp as $key => $value) 
        {
            $month_names[$key] = $value->format("Y-m-d") ;
        }
        
        if(!empty($month_names))
        {
            // get first day of months
            foreach ($month_names as $key => $value) {
                $first_day_month   = new \DateTime($value);
                $first_day_month->modify('first day of this month');
                $from_date[$key]   = $first_day_month->format('Y-m-d');
            }

            // get last day of months
            foreach ($month_names as $key => $value) {
                $last_day_month  = new \DateTime($value);
                $last_day_month->modify('last day of this month');
                $to_date[$key]   = $last_day_month->format('Y-m-d');
            }
        }
    
        $schedules           = [];

        // current date time
        $current_date_time   = Carbon::now()->toDateTimeString();
        

        // repetitive dates
        if( ($repetitive_type == 1 || $repetitive_type == 3) && !empty($request->repetitive_dates))
        {
            $schedules = $this->prepare_schedules($request, $schedules, $from_date, $repetitive_type);
        }    
        
        // repetitive days
        if( ($repetitive_type == 2) && !empty($request->repetitive_days))
        {
            if(!empty($event->merge_schedule))
                $this->prepare_schedules_weekly($request, $schedules, $from_date, $repetitive_type);
            foreach ($request->repetitive_days as $key => $value)
            {
                $schedules[$key]['event_id']             = $request->event_id;
                $schedules[$key]['user_id']              = $this->organiser_id;
                $schedules[$key]['repetitive_type']      = $repetitive_type;
                $schedules[$key]['repetitive_days']      = $value;
                
                $schedules[$key]['from_time']            = ($request->from_time[$key] == 'Invalid date') ? null : serverTimezone($from_date[$key].' '.$request->from_time[$key], 'Y-m-d H:i:s', 'H:i:s');
                $schedules[$key]['to_time']              = ($request->to_time[$key] == 'Invalid date') ? null : serverTimezone($to_date[$key].' '.$request->to_time[$key], 'Y-m-d H:i:s', 'H:i:s');

                // generate from start_date and end_date
                $schedules[$key]['from_date']            = $from_date[$key];
                $schedules[$key]['to_date']              = $to_date[$key];
                $schedules[$key]['created_at']           = $current_date_time;
                $schedules[$key]['updated_at']           = $current_date_time;

                // make repetitive_dates = null
                $schedules[$key]['repetitive_dates']      = null;
            }
        }    

        $start_date     = serverTimezone($request->start_date.' '.$request->start_time, 'Y-m-d H:i:s', 'Y-m-d');
        $end_date       = serverTimezone($request->end_date.' '.$request->end_time, 'Y-m-d H:i:s', 'Y-m-d');

        $start_time     = serverTimezone($request->start_date.' '.$request->start_time, 'Y-m-d H:i:s', 'H:i:s');
        $end_time       = serverTimezone($request->end_date.' '.$request->end_time, 'Y-m-d H:i:s', 'H:i:s');

        
        $data = [
            "start_date"        => $start_date,
            "start_time"        => $start_time,
            "end_date"          => $end_date,
            "end_time"          => $end_time,
            "repetitive"        => $request->repetitive,
            "merge_schedule"    => $repetitive_type > 1 ? $request->merge_schedule : 0,
            "user_id"           => $this->organiser_id,
        ];


        $repetitive_event = [
            'data'      => $data,
            'schedules' => $schedules,
        ];

        // check for update schedule
            // 1. Check if there's any schedule for this event (call model function)
            // if yes
            // -----------------------
                // 1. check if start_date and end_date changed (if)
                    // if dates changed then delete all schedules
                    // then continue below in this method
                
                // 2. if start_date and end_date not changed (else)
                // call this->update_schedule

            // -----------------------
            // if no 
            // then continue

            // if(already_schedules_available)
            // {
                // 
                    // if(check if dates are changed)
                    // {
                            // delete all schedules
                    // }
                    // else
                    // {
                            // call this->update_schedule
                            // return success;
                    // }
            // }
            // get old event
            $check_event    = $this->event->get_user_event($request->event_id, $this->organiser_id);
            // check schedule ids empty on not
            if(!empty($request->schedule_ids))
            {
                // validate from_time and to_time
                $request->validate([
                    'schedule_ids'          => ['required', 'array'],
                    'schedule_ids.*'        => ['required'],
                ]);

                $params  = [
                    'schedule_ids'      => $request->schedule_ids,
                    'event_id'          => $request->event_id,
                    'repetitive_type'   => $request->repetitive_type,
                    'user_id'           => $this->organiser_id,
                ];
                
                
                // check schedule ids existed on not in schedule table
                $check_schedule     = $this->schedule->check_schedule($params);

                if(!empty($check_schedule))
                {
                    $old_start_date     = Carbon::createFromFormat('Y-m-d', $check_event['start_date']);
                    $old_end_date       = Carbon::createFromFormat('Y-m-d', $check_event['end_date']);

                    $new_start_date     = Carbon::createFromFormat('Y-m-d', $request->start_date);
                    $new_end_date       = Carbon::createFromFormat('Y-m-d', $request->end_date);

                    // if event date have not changed to previous dates then change_date variable false 
                    $changed_date       = true;
                    // if($old_start_date->equalTo($new_start_date) && $old_end_date->equalTo($new_end_date))
                    // {
                        
                    //     $changed_date    = false;

                    //     if($request->merge_schedule != $check_event->merge_schedule)
                    //         $changed_date    = true;
                    // }

                    // if changed_date true means dates have changed then old schedule delete then new create schedule
                    if($changed_date)
                    {
                        $params  = [
                            'event_id'          => $request->event_id,
                            'user_id'           => $this->organiser_id,
                        ];
                        
                        // delete old schedule because changeid_date have true
                        $delete_schedule  = $this->schedule->delete_schedule($params);

                        if(empty($delete_schedule))
                        {
                            $msg = __('eventmie-pro::em.schedules_not_updated');
                            return error($msg, Response::HTTP_BAD_REQUEST );
                        }

                        $params = [
                            'repetitive' => 0
                        ];
                        // update repetitive column by 0 after schedule deleted
                        $this->event->save_event($params, $request->event_id);

                    }
                    else
                    {
                        $update_schedule  = $this->update_schedule($request, $schedules);

                        if(!$update_schedule['status'])
                                return ['update' => 1, 'update_schedule' => false];;
                        
                        return ['update' => 1, 'update_schedule' => true];
                    }
                }
                else
                {
                    $msg = __('eventmie-pro::em.schedules_not_updated');
                    return error($msg, Response::HTTP_BAD_REQUEST );
                }
            }

            $params  = [
                'event_id'          => $request->event_id,
                'user_id'           => $this->organiser_id,
            ];
            
            // delete old schedule 
            $delete_schedule  = $this->schedule->delete_schedule($params);

        return [
            'status'            => true,
            'repetitive_event'  => $repetitive_event,
        ]; 
        
    }


    // update repetitive event schedule
    protected function update_schedule(Request $request, $schedules = [])
    {
        // if logged in user is admin
        $this->is_admin($request);

        // if changed_date false means dates have not changed then update schedule
        
        if(empty($schedules))
        {
            $msg = __('eventmie-pro::em.schedules_not_updated');
            return error($msg, Response::HTTP_BAD_REQUEST );
        }
        
        $params       = [
            'schedules'     => $schedules,
            'schedule_ids'  => $request->schedule_ids,
            'event_id'      => $request->event_id,
            'user_id'       => $this->organiser_id,
        ];

        // in case of repetitive event
        if(!empty($params))
        {
            $update_schedule      =  $this->schedule->update_schedule($params);

            if(empty($update_schedule))
            {
                $msg = __('eventmie-pro::em.schedules_not_updated');
                return ['status' => false, 'error' => $msg];
            }
            return ['status' => true];
        }

        $msg = __('eventmie-pro::em.invalid').' '.__('eventmie-pro::em.data');
        return ['status' => false, 'error' => $msg];
    }

    // Make event title -> slug properly
    protected function slugify($text)
    {
        // replace non letter or digits by -
        $text = preg_replace('~[^\pL\d]+~u', '-', $text);
        
        // trim
        $text = trim($text, '-');

        // lowercase
        $text = strtolower($text);

        if (empty($text)) {
            return 'n-a';
        }

        return $text;
    }

    /**
     *  get organiser with pagination
     */
    public function get_organizers(Request $request)
    {
        $request->validate([
            'search'        => 'required|string|max:256',
        ]);

        $search     = $request->search;
        $organizers = $this->event->get_organizers($search);

        if(empty($organizers))
        {
            return response()->json(['status' => false, 'organizers' => []]);    
        }

        foreach($organizers as $key => $val)
            $organizers[$key]->name = $val->name.'  ( '.$val->email.' )';
        
        return response()->json(['status' => true, 'organizers' => $organizers ]);
    }

    /**
     *  delete image
     */

    public function delete_image(Request $request)
    {
        // if logged in user is admin
        $this->is_admin($request);
        
        // 1. validate data
        $request->validate([
            'event_id'             => 'required|numeric|min:1|regex:^[1-9][0-9]*$^',
            'image'                => 'required|string',
            
        ]);

        $event      = $this->event->get_user_event($request->event_id, $this->organiser_id);

        if(empty($event))
        {
            return error('access denied', Response::HTTP_BAD_REQUEST );
        }

        $images     = json_decode($event->images);
    
        $filtered_images = [];
        foreach($images as $key => $val)
        {
            if($val != $request->image)
                $filtered_images[$key] = $val;
        }
        
        $params = [
            'images' =>  !empty($filtered_images) ? json_encode(array_values($filtered_images)) : null, 
        ];

        $event   = $this->event->save_event($params, $request->event_id);

        if(empty($event))
        {
            return error('Database failure!', Response::HTTP_BAD_REQUEST );
        }


        // get media  related event_id who have created now
        return response()->json(['images' => $event, 'status' => true]);

    }

    /**
     *  prepare schedules
     */

    protected function prepare_schedules(Request $request, array $schedules = [], array $from_date = [], $repetitive_type =  null) : array
    {
        // current date time
        $current_date_time   = Carbon::now()->toDateTimeString();
        
        $schedules_dates = [];
                        
        $from_time = [];
        $to_time   = [];

        $repetitive_dates = $repetitive_type == 2 ? $request->repetitive_days : $request->repetitive_dates; 

        
        foreach ($repetitive_dates as $key => $value)
        {
            $client_dates = [];
            
            if(!empty($value))
                $client_dates = explode(',', $value);
            
            
            $dates   = [];
            
            $count_days       = \Carbon\Carbon::create($from_date[$key])->daysInMonth;
            
            for($i = 1; $i <= $count_days; $i++ )
            {
                $dates[] = str_pad($i, 2, '0', STR_PAD_LEFT);;
            }
            
            $month = \Carbon\Carbon::createFromFormat('Y-m-d', $from_date[$key])->format('Y-m');

            if(!empty($client_dates))
            {
                
                if($repetitive_type == 1)
                {
                    $client_dates  = array_diff($dates, $client_dates);
                }

                foreach($client_dates as $key1 => $value1)
                {

                    $date =    serverTimezone($month.'-'.$value1.' '.$request->from_time[$key], 'Y-m-d H:i:s', 'Y-m-d H:i:s');
                    
                    $from_time[\Carbon\Carbon::createFromFormat('Y-m-d H:i:s', $date)->format('Y-m')][] =    serverTimezone($request->from_time[$key], 'H:i:s', 'H:i:s');
                    
                    $to_time[\Carbon\Carbon::createFromFormat('Y-m-d H:i:s', $date)->format('Y-m')][]   =    serverTimezone($request->to_time[$key], 'H:i:s', 'H:i:s');


                    $schedules_dates[\Carbon\Carbon::createFromFormat('Y-m-d H:i:s', $date)->format('Y-m')][] = $date;

                }

                
                foreach($schedules_dates as $key1 => $d)
                {
                    $first_day_month   = new \DateTime($key1);
                    $last_day_month  = new \DateTime($key1);
            
                    $count_days       = \Carbon\Carbon::create($key1)->daysInMonth;
                    $dates            = [];

                    for($i = 1; $i <= $count_days; $i++ )
                    {
                        $dates[] = str_pad($i, 2, '0', STR_PAD_LEFT);;
                    }

                    $excepted_dates = [];

                    foreach($d as $key2 => $date)
                    {
                        // echo $date. "<br>";
                        $excepted_dates[]  = \Carbon\Carbon::createFromFormat('Y-m-d H:i:s', $date)->format('d');
                            
                    }    

                    if($repetitive_type == 1)
                    {
                        $excepted_dates  = array_diff($dates, $excepted_dates);
                    }
                    
                    $schedules[$key1]['event_id']             = $request->event_id;
                    $schedules[$key1]['user_id']              = $this->organiser_id;
                    $schedules[$key1]['repetitive_type']      = $repetitive_type;
                    
                    $schedules[$key1]['from_time']            = ($request->from_time[$key] == 'Invalid date') ? null : $from_time[$key1][0];
                    $schedules[$key1]['to_time']              = ($request->to_time[$key] == 'Invalid date') ? null : $to_time[$key1][0];
                    // generate from start_date and end_date
                    $schedules[$key1]['from_date']            = $first_day_month->modify('first day of this month')->format('Y-m-d');
                    $schedules[$key1]['to_date']              =  $last_day_month->modify('last day of this month')->format('Y-m-d');
                    $schedules[$key1]['created_at']           = $current_date_time;
                    $schedules[$key1]['updated_at']           = $current_date_time;
                    
                    if($repetitive_type == 1 || $repetitive_type == 3)
                    {
                        $schedules[$key1]['repetitive_dates']     = json_encode(implode(',',array_values($excepted_dates)));
                        $schedules[$key1]['repetitive_days']      = null;
                    }    
                    else
                    {
                        $schedules[$key1]['repetitive_days']     = json_encode(implode(',',array_values($excepted_dates)));
                        $schedules[$key1]['repetitive_dates']      = null;
                    }   

           
                }
                

            }

            else
            {
                $first_day_month   = new \DateTime($month);
                $last_day_month    = new \DateTime($month);

                $schedules[$month]['event_id']             = $request->event_id;
                $schedules[$month]['user_id']              = $this->organiser_id;
                $schedules[$month]['repetitive_type']      = $repetitive_type;
                
                $schedules[$month]['from_time']            = null ;
                $schedules[$month]['to_time']              = null ;
                // generate from start_date and end_date
                $schedules[$month]['from_date']            = $first_day_month->modify('first day of this month')->format('Y-m-d');
                $schedules[$month]['to_date']              = $last_day_month->modify('last day of this month')->format('Y-m-d');
                $schedules[$month]['created_at']           = $current_date_time;
                $schedules[$month]['updated_at']           = $current_date_time;
                
                if($repetitive_type == 1 || $repetitive_type == 3)
                {
                    $schedules[$month]['repetitive_dates']     = json_encode([]);
                    $schedules[$month]['repetitive_days']      = null;
                }    
                else
                {
                    $schedules[$month]['repetitive_days']     = json_encode([]);
                    $schedules[$month]['repetitive_dates']      = null;
                } 
                
            }
            

        

        }
             
        $schedules_temp = [];
        foreach($schedules as $schedule)
        {
            $schedules_temp[] = $schedule;
        }
        
        $this->save_server_dates($request, $schedules_dates, $repetitive_type);

        return collect($schedules_temp)->sortBy([
            ['from_date', 'asc'],
        ])->all();


    }

/**
     *  prepare schedules
     */

    protected function prepare_schedules_weekly(Request $request, array $schedules = [], array $from_date = [], $repetitive_type =  null) : array
    {
        // current date time
        $current_date_time   = Carbon::now()->toDateTimeString();
        
        $schedules_dates = [];
                        
        $from_time = [];
        $to_time   = [];

        $repetitive_dates = $request->repetitive_days; 

        
        foreach ($repetitive_dates as $key => $value)
        {
            $client_dates = [];
            $client_week_days = [];
            
            if(!empty($value)) {
                $client_dates = explode(',', $value);
                foreach($client_dates as $index1 => $item)
                {
                    $client_week_days[\Carbon\Carbon::createFromFormat('Y-m-d', \Carbon\Carbon::createFromFormat('Y-m-d',$from_date[$key])->format('Y-m').'-'.$item)->format('Y-m-d')] = \Carbon\Carbon::createFromFormat('Y-m-d', \Carbon\Carbon::createFromFormat('Y-m-d',$from_date[$key])->format('Y-m').'-'.$item)->format('l');

                }
                
            }
            $dates   = [];
            $week_days = []; 
            
            $count_days       = \Carbon\Carbon::create($from_date[$key])->daysInMonth;
            
            for($i = 1; $i <= $count_days; $i++ )
            {   
                $dates[] = str_pad($i, 2, '0', STR_PAD_LEFT);
                
                $week_days[\Carbon\Carbon::createFromFormat('Y-m-d', \Carbon\Carbon::createFromFormat('Y-m-d',$from_date[$key])->format('Y-m').'-'.$dates[$i-1])->format('Y-m-d')] = \Carbon\Carbon::createFromFormat('Y-m-d', \Carbon\Carbon::createFromFormat('Y-m-d',$from_date[$key])->format('Y-m').'-'.$dates[$i-1])->format('l');
            }
            

            $month = \Carbon\Carbon::createFromFormat('Y-m-d', $from_date[$key])->format('Y-m');



            if(!empty($client_dates))
            {
                $client_dates = [];

                foreach($client_week_days as $index2 => $item2 )
                {
                    foreach($week_days as $index3 => $item3 )
                    {
                        if($item2 == $item3)
                        {
                            $client_dates[] = \Carbon\Carbon::createFromFormat('Y-m-d', $index3)->format('d');
                        }
                    }
                }
                
                foreach($client_dates as $key1 => $value1)
                {

                    $date =    serverTimezone($month.'-'.$value1.' '.$request->from_time[$key], 'Y-m-d H:i:s', 'Y-m-d H:i:s');
                    
                    $from_time[\Carbon\Carbon::createFromFormat('Y-m-d H:i:s', $date)->format('Y-m')][] =    serverTimezone($request->from_time[$key], 'H:i:s', 'H:i:s');
                    
                    $to_time[\Carbon\Carbon::createFromFormat('Y-m-d H:i:s', $date)->format('Y-m')][]   =    serverTimezone($request->to_time[$key], 'H:i:s', 'H:i:s');


                    $schedules_dates[\Carbon\Carbon::createFromFormat('Y-m-d H:i:s', $date)->format('Y-m')][] = $date;

                }

                
                foreach($schedules_dates as $key1 => $d)
                {
                    $first_day_month   = new \DateTime($key1);
                    $last_day_month  = new \DateTime($key1);
            
                    $count_days       = \Carbon\Carbon::create($key1)->daysInMonth;
                    $dates            = [];

                    for($i = 1; $i <= $count_days; $i++ )
                    {
                        $dates[] = str_pad($i, 2, '0', STR_PAD_LEFT);;
                    }

                    $excepted_dates = [];

                    foreach($d as $key2 => $date)
                    {
                        // echo $date. "<br>";
                        $excepted_dates[]  = \Carbon\Carbon::createFromFormat('Y-m-d H:i:s', $date)->format('d');
                            
                    }    

                    
                    $schedules[$key1]['event_id']             = $request->event_id;
                    $schedules[$key1]['user_id']              = $this->organiser_id;
                    $schedules[$key1]['repetitive_type']      = $repetitive_type;
                    
                    $schedules[$key1]['from_time']            = ($request->from_time[$key] == 'Invalid date') ? null : $from_time[$key1][0];
                    $schedules[$key1]['to_time']              = ($request->to_time[$key] == 'Invalid date') ? null : $to_time[$key1][0];
                    // generate from start_date and end_date
                    $schedules[$key1]['from_date']            = $first_day_month->modify('first day of this month')->format('Y-m-d');
                    $schedules[$key1]['to_date']              =  $last_day_month->modify('last day of this month')->format('Y-m-d');
                    $schedules[$key1]['created_at']           = $current_date_time;
                    $schedules[$key1]['updated_at']           = $current_date_time;
                    
                    
                    $schedules[$key1]['repetitive_dates']     = json_encode(implode(',',array_values($excepted_dates)));
                    $schedules[$key1]['repetitive_days']      = null;
                    

           
                }
                

            }

            else
            {
                $first_day_month   = new \DateTime($month);
                $last_day_month    = new \DateTime($month);

                $schedules[$month]['event_id']             = $request->event_id;
                $schedules[$month]['user_id']              = $this->organiser_id;
                $schedules[$month]['repetitive_type']      = $repetitive_type;
                
                $schedules[$month]['from_time']            = null ;
                $schedules[$month]['to_time']              = null ;
                // generate from start_date and end_date
                $schedules[$month]['from_date']            = $first_day_month->modify('first day of this month')->format('Y-m-d');
                $schedules[$month]['to_date']              = $last_day_month->modify('last day of this month')->format('Y-m-d');
                $schedules[$month]['created_at']           = $current_date_time;
                $schedules[$month]['updated_at']           = $current_date_time;
                
                if($repetitive_type == 1 || $repetitive_type == 3)
                {
                    $schedules[$month]['repetitive_dates']     = json_encode([]);
                    $schedules[$month]['repetitive_days']      = null;
                }    
                else
                {
                    $schedules[$month]['repetitive_days']     = json_encode([]);
                    $schedules[$month]['repetitive_dates']      = null;
                } 
                
            }

        }
             
        $schedules_temp = [];
        foreach($schedules as $schedule)
        {
            $schedules_temp[] = $schedule;
        }
        
        $this->save_server_dates($request, $schedules_dates, $repetitive_type);

        return [];

    }



    /**
     *  save serve site dates in servesite_dates table
     */

    protected function save_server_dates(Request $request, $schedules_dates = [], $repetitive_type =  null)
    {
        DB::table('serverside_dates')->where(['event_id' => $request->event_id, 'user_id' => $this->organiser_id])->delete();

        $serve_dates = [];

        foreach($schedules_dates as $key => $dates)
        {
            $serve_dates[$key]['dates']      = json_encode($dates);   
            $serve_dates[$key]['from_date']  = $key.'-'.'01';   
            $serve_dates[$key]['event_id']   = $request->event_id;
            $serve_dates[$key]['user_id']    = $this->organiser_id;
        }
        
        DB::table('serverside_dates')->insert($serve_dates);
        
    }

    public function storeDetailEditorMedia(Request $request)
    {
        try {
            // Validate the request
            $request->validate([
                'image' => 'required|file|mimes:jpg,jpeg,png,webp|max:2048', // Limit file size to 2MB
                'field' => 'required|string|in:faq,description', // Validate the field parameter
            ]);

            $params = [
                'file' => $request->file('image'),
                'path' => "editor_images/events/{$request->input('field')}/" . now()->format('F_Y'), // Dynamic path
            ];

            $mediaUrl = vueEditorMedia($params);

            if ($mediaUrl) {
                return response()->json(['url' => $mediaUrl], 200);
            }

            return response()->json(['error' => 'Unable to process the image.'], 500);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Image upload failed: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function storeLocationEditorMedia(Request $request)
    {
        try {
            // Validate the request
            $request->validate([
                'image' => 'required|file|mimes:jpg,jpeg,png,webp|max:2048', // Limit file size to 2MB
                'field' => 'required|string|in:location', // Validate the field parameter
            ]);

            $params = [
                'file' => $request->file('image'),
                'path' => "editor_images/online_location/{$request->input('field')}/" . now()->format('F_Y'), // Dynamic path
            ];

            $mediaUrl = vueEditorMedia($params);

            if ($mediaUrl) {
                return response()->json(['url' => $mediaUrl], 200);
            }

            return response()->json(['error' => 'Unable to process the image.'], 500);

        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Image upload failed: ' . $e->getMessage(),
            ], 500);
        }
    }

     /**
     *  save sub organizers
     */

    public function save_sub_organizers(Request $request)
    {
        // 1. validate data
        $request->validate([
            'event_id'                => 'required|numeric|min:1|regex:^[1-9][0-9]*$^',

        ]);

        $event_id  = (int) $request->event_id;

        // convet json data into array
        $pos       =  json_decode($request->pos_ids, true);
        $scanner   =  json_decode($request->scanner_ids, true);

        // for pos sub organizers
        $this->prepare_sub_organizers($pos, $event_id, 4);

        // for scanner sub organizers
        $this->prepare_sub_organizers($scanner, $event_id, 5);

        // redirect
        $url = route('eventmie.myevents_index');
        $msg = __('eventmie-pro::em.add').' '.__('eventmie-pro::em.sub_organizer').' '.__('eventmie-pro::em.successful');
        session()->flash('status', $msg);

        return success_redirect($msg, $url);
    }
    /**
     *  get selected sub organizers for particular event
     */

    protected function get_sub_organizers($myevents = null)
    {
        // fetch all ids of all events
        $event_ids = $myevents->pluck('id');

        // get sub organizers
        $sub_organizers = \DB::table('user_roles')->select('user_roles.*', 'users.name', 'users.email')
                            ->leftJoin('users', 'users.id', '=', 'user_roles.user_id')
                            ->whereIn('event_id', $event_ids)
                            ->where(function ($query) {
                                $query->where('user_roles.role_id', '=', 4)
                                    ->orWhere('user_roles.role_id', '=', 5)
                                    ->orWhere('user_roles.role_id', '=', 6);
                            })
                            ->get();

        // group by event_id
        $sub_organizers   = $sub_organizers->groupBy('event_id');

        //set sub organizer for relevant event_id
        foreach($myevents as $key => $event)
        {
            $myevents[$key]['sub_organizers'] = [];

            //match event_id then attach sub_organizers with group by role_id
            if($sub_organizers->has($event->id))
                $myevents[$key]['sub_organizers'] = $sub_organizers[$event->id]->groupBy('role_id');

        };

        return $myevents;

    }

    /**
     *    get users whose created by login organizer and they have role_id  4 or 5
     */

    public function get_organizer_users(Request $request)
    {
        $this->is_admin($request);

        $data = User::where(['organizer_id' => $this->organiser_id])
                ->where(function ($query) {
                    $query->where('role_id', '=', 4)
                        ->orWhere('role_id', '=', 5)
                        ->orWhere('role_id', '=', 6);
                })->get();

        $sub_organizers = $data->groupBy('role_id');

                 // group by role_id
        return response()->json(['status' => true,  'sub_organizers' => $sub_organizers ]);
    }

    /**
     *  prepare data for sub organizers then insert
     */

    protected function prepare_sub_organizers($sub_organizers = [], $event_id = null, $role_id = null)
    {
        // delete before
        \DB::table('user_roles')->where(['event_id' => $event_id, 'role_id' => $role_id])->delete();

        // if empty sub_organizers then return
        if(empty($sub_organizers))
            return true;

        $params = [];

        //prepare data
        foreach($sub_organizers as $key => $value)
        {
            $params[$key]['user_id']  = $value;
            $params[$key]['role_id']  = $role_id;
            $params[$key]['event_id'] = $event_id;
        }

        // If the record exists, it will be updated and If the record not exists, it will be inserted
        foreach($params as $key => $value)
        {
             \DB::table('user_roles')
                ->updateOrInsert([
                    // check that the record exist or not base on user_id and event_id
                    'event_id' => $value['event_id'],
                    'user_id'  => $value['user_id']
                ],
                    $value
                );
        }

    }

    /**
     *  organizer create user
     */

    public function organizer_create_user(Request $request)
    {
        //CUSTOM
        $this->is_admin($request);
        //CUSTOM

        // 1. validate data
        $request->validate([
            // 'organizer_id'     => 'required|numeric|min:1|regex:^[1-9][0-9]*$^',
            'role'             => 'required|numeric|min:4|max:6|regex:^[1-9][0-9]*$^',
            'name'             => ['required', 'string', 'max:255'],
            'email'            => ['required', 'string', 'email', 'max:255', 'unique:users'],
            'password'         => ['required', 'string', 'min:8'],
        ]);

        // create user
        $user = User::create([
                    'name'          => $request->name,
                    'email'         => $request->email,
                    'password'      => \Hash::make($request->password),
                    'role_id'       =>  $request->role,
                    // 'organizer_id'  =>  $request->organizer_id,
                    //CUSTOM
                    'organizer_id'  =>  $this->organiser_id,
                    'email_verified_at'  => Carbon::now()
                    //CUSTOM
                ]);


         /* CUSTOM */
        // ====================== Notification ======================
        $mail['mail_subject']   = __('eventmie-pro::em.register_success');
        $mail['mail_message']   = __('eventmie-pro::em.get_tickets');
        $mail['action_title']   = __('eventmie-pro::em.login');
        $mail['action_url']     = route('eventmie.login');
        $mail['n_type']         = "user";

        // notification for
        $notification_ids       = [
            1, // admin
            $user->id, // new registered user
        ];

        $users = User::whereIn('id', $notification_ids)->get();

        try {
                    /* Send email verification link */
            new Registered($user);
            $user->sendEmailVerificationNotification();
        } catch (\Exception $e) {
            //
        }
        
        /* Send email verification link */
        // ====================== Notification ======================

        return response()->json(['status' => true]);
    }



}