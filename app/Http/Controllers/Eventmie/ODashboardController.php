<?php

namespace App\Http\Controllers\Eventmie;

use App\Models\Event;
use App\Models\Booking;
use App\Models\Commission;
use Illuminate\Http\Request;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Classiebit\Eventmie\Charts\EventChart;
use Classiebit\Eventmie\Http\Controllers\ODashboardController as BaseODashboardController;

class ODashboardController extends BaseODashboardController
{    
    /**
     * index
     *
     * @return void
     */
    public function index()
    {  
        $organizer = Auth::user();
        $total_events = $organizer->events->count();
        $total_earning =   $this->organiser_total_earning($organizer->id);
        $total_bookings = $organizer->events->pluck('bookings')->flatten()->where('status', 1)->where('is_paid', 1)->sum('quantity');
       
        $top_selling_events       = $this->get_top_selling_events(Auth::id());
        
        $labels = [];
        $values = [];
        if(!empty($top_selling_events))
        {
            foreach($top_selling_events as $val)
            {
                $labels[] = strlen($val['title']) > 25 ? mb_substr($val['title'], 0, 25, 'utf-8')."..." : $val['title'];
                $values[] = $val['total_booking'];
            }
        }
        $eventsChart = new EventChart;
        $eventsChart
        ->labels($labels)
        ->dataset(__('voyager::generic.total').' '.__('voyager::generic.Bookings'), 'bar', $values)
        ->color("rgba(27, 137, 239, 1)")
        ->backgroundcolor("rgba(26, 136, 239, 0.7)");
        
        return view('eventmie::o_dashboard.dashboard', compact('total_earning', 'total_events', 'total_bookings', 'eventsChart'));
    }
    /**
     * eventDashboard
     *
     * @param  mixed $request
     * @return void
     */
    public function eventDashboard(Request $request)
    {
        $request->validate([
            'event_id' => 'required|gt:0|numeric'
        ]);

        $event = Event::select(['id', 'title'])
                ->withCount(['bookings as total_bookings' => function($query) {
                    $query->where(['is_paid' => 1, 'status' => 1]);
                },'tickets as total_tickets' ])
                ->with(['tickets' => function($query){
                    $query->select(['id', 'title', 'event_id'])
                    ->withCount(['bookings as total_bookings' => function($query) {
                            $query->where(['is_paid' => 1, 'status' => 1]);
                        },
                        'bookings as total_checkins' => function($query){
                            $query->where(['is_paid' => 1, 'status' => 1])
                                ->whereHas('checkins');
                        },
                        'attendees as total_attendees' => function($query){
                            $query->whereHas('booking', function($query){
                                $query->where(['is_paid' => 1, 'status' => 1]);
                            });
                        },
                    ]);
                 
                },'tickets.bookings' => function($query){
                        $query->where(['is_paid' => 1, 'status' => 1])
                            ->with(['checkins', 'attendees']);
                    },
                'tickets.attendees' => function($query){
                        $query->whereHas('booking', function($query){
                            $query->where(['is_paid' => 1, 'status' => 1]);
                        });
                    }
                ])
                ->where(['id' => request()->event_id, 'user_id' => Auth::id()])->first();

        if(empty($event))
            return response()->json(['status' => false, 'msg' => __('eventmie-pro::em.not_found')]);

        return response()->json(['status' => true, 'data' => $event]);
    }   
    /**
     *  Event total by sales price
     */

    public function EventTotal(Request $request, $user_id = null)
    {
        $user_id = Auth::id();
        
        $event_id    = (int) $request->event_id;
        
        $sub_organizer_id    = (int) $request->sub_organizer_id;
        
        $full_query  = null;

        $query       = Event::query();

        $full_query = $query->whereHas('bookings', function ($query) {
                    if(!empty(request()->start_date) && !empty(request()->end_date))
                    {
                        $query ->whereDate('bookings.created_at', '>=' , request()->start_date);
                        $query ->whereDate('bookings.created_at', '<=' , request()->end_date);


                        if(!empty(request()->event_id))
                            $query->where(['event_id', request()->event_id]);
                    }
                })->with(['tickets', 'bookings' => function($query) use($sub_organizer_id) {
                
                $query->where(function($query) use($sub_organizer_id){
                        // in case of searching by between two dates
                        if(!empty(request()->start_date) && !empty(request()->end_date))
                        {
                            $query ->whereDate('bookings.created_at', '>=' , request()->start_date);
                            $query ->whereDate('bookings.created_at', '<=' , request()->end_date);


                            if(!empty(request()->event_id))
                                $query->where(['event_id', request()->event_id]);
                        }
                    if(!empty($sub_organizer_id)) {
                        $query->where(function($query) use($sub_organizer_id) {
                                $query->orWhere('pos_id' ,'=', $sub_organizer_id)->orWhere('agent_id' ,'=', $sub_organizer_id)->orWhere('sponsor_id' ,'=', $sub_organizer_id);
                        });
                    }   
                });
        }, 'tickets.bookings' => function($query) use($sub_organizer_id) {
                
                $query->where(function($query) use($sub_organizer_id){
                        
                    // in case of searching by between two dates
                    if(!empty(request()->start_date) && !empty(request()->end_date))
                    {
                        $query ->whereDate('bookings.created_at', '>=' , request()->start_date);
                        $query ->whereDate('bookings.created_at', '<=' , request()->end_date);

                        if(!empty(request()->event_id))
                            $query->where(['event_id', request()->event_id]);
                    }

                    if(!empty($sub_organizer_id)) {
                        $query->where(function($query) use($sub_organizer_id) {
                                $query->orWhere('pos_id' ,'=', $sub_organizer_id)->orWhere('agent_id' ,'=', $sub_organizer_id)->orWhere('sponsor_id' ,'=', $sub_organizer_id);
                        });
                    }   
                });
            }])->withSum('tickets', 'quantity')->where(['user_id' => $user_id]);
        
        
        // searching event by event id

        if($event_id > 0)
        {
            $full_query = $query->where('id', $event_id);
        }

        // Order latest events first
        $full_query = $full_query->orderBy('events.id', 'desc');
        
        $totalData     = Event::whereHas('bookings', function ($query) {
                            if(!empty(request()->start_date) && !empty(request()->end_date))
                            {
                                $query ->whereDate('bookings.created_at', '>=' , request()->start_date);
                                $query ->whereDate('bookings.created_at', '<=' , request()->end_date);

                                if(!empty(request()->event_id))
                                    $query->where(['event_id', request()->event_id]);
                            }
                        })->with(['bookings' => function($query) use($sub_organizer_id) {
                        
                                $query->where(function($query) use($sub_organizer_id){
                                    
                                    // in case of searching by between two dates
                                    if(!empty(request()->start_date) && !empty(request()->end_date))
                                    {
                                        $query ->whereDate('bookings.created_at', '>=' , request()->start_date);
                                        $query ->whereDate('bookings.created_at', '<=' , request()->end_date);

                                        if(!empty(request()->event_id))
                                            $query->where(['event_id', request()->event_id]);
                                    }

                                    if(!empty($sub_organizer_id)) {
                                        $query->where(function($query) use($sub_organizer_id) {
                                                $query->orWhere('pos_id' ,'=', $sub_organizer_id)->orWhere('agent_id' ,'=', $sub_organizer_id)->orWhere('sponsor_id' ,'=', $sub_organizer_id);
                                        });
                                    }   
                            });
                        } ])->where(['user_id' => $user_id])->count();        

        $totalFiltered = $totalData; 


        $events = $full_query->get();
        
        $data = [];

        if($events->isNotEmpty())
        {
            $custom_key          = 0;

            foreach ($events as $key => $event)
            {
                //heading row
                $data[$custom_key]['title']            = $event->title;
                $data[$custom_key]['tickets']          = null;
                $data[$custom_key]['tickets_quantity'] = $event->bookings->sum('quantity');
                $data[$custom_key]['total_price']      = number_format($event->bookings->sum('net_price'), 2);
                

                $custom_key                      = $custom_key + 1;
                
                foreach($event->tickets as $key1 => $ticket)
                {
                   if($ticket->bookings->isEmpty())
                        continue;

                    $data[$custom_key]['title']             = $event->title;
                    $data[$custom_key]['tickets']           = $ticket->title;
                    $data[$custom_key]['tickets_quantity']  = $ticket->bookings->sum('quantity');
                    $data[$custom_key]['total_price']       = number_format($ticket->bookings->sum('net_price'), 2);
                    
                    $custom_key                      = $custom_key + 1;

                }

            }
            
        }
        
        return response()->json(['rows' => $data, 'total' => $totalFiltered]);
     
       

    }

    public function get_top_selling_events()
    {
        $query = Event::query();
        
        $query->leftJoin("categories", "categories.id", '=', "events.category_id")
                
                ->select(["events.*", "categories.name as category_name", ])
                ->selectRaw("(SELECT SUM(BK.quantity) FROM bookings BK WHERE BK.event_id = events.id and BK.status = 1 and BK.is_paid = 1 ) total_booking")
                ->selectRaw("(SELECT CN.country_name FROM countries CN WHERE CN.id = events.country_id) country_name")
                ->selectRaw("(SELECT SD.repetitive_type  FROM schedules SD WHERE SD.event_id = events.id limit 1 ) repetitive_type")
                ->where(['events.publish' => 1, 'events.status' => 1, 'categories.status' => 1])
                // CUSTOM
                ->whereNull('event_password')
                ->where(['is_private' => 0])
                ->where(['user_id' => Auth::id()]);
                
            return $query->whereDate('end_date', '>=', Carbon::today()->toDateString())
                ->orderBy('total_booking', 'desc')
                ->limit(6)
                ->get();

    }

    public function organiser_total_earning($organiser_id = null)
    {
        return Commission::select([
                        DB::raw("SUM(commissions.customer_paid) as customer_paid_total"),
                        DB::raw("SUM(commissions.admin_commission) as admin_commission_total"),
                        DB::raw("SUM(commissions.admin_tax) as admin_tax_total"),
                        DB::raw("SUM(commissions.organiser_earning) - SUM(bookings.promocode_reward) as organiser_earning_total"),
                        DB::raw("SUM(bookings.promocode_reward) as promocode_total"),
                        'bookings.currency'
                    ])->where([
                        'commissions.organiser_id' => $organiser_id,
                        "commissions.status" => 1,
                        "bookings.is_paid" => 1,
                        "bookings.status" => 1
                    ])->join('bookings', 'commissions.booking_id', '=', 'bookings.id')->groupBy('bookings.currency')->get();

    }

    public function EventBulkTotal(Request $request, $user_id = null)
    {
        $user_id = Auth::id();
        
        $event_id    = (int) $request->event_id;
        
        $sub_organizer_id    = (int) $request->sub_organizer_id;
        
        $full_query  = null;

        $query       = Event::query();

        $full_query = $query->whereHas('bookings', function ($query) {
                    if(!empty(request()->start_date) && !empty(request()->end_date))
                    {
                        $query ->whereDate('bookings.created_at', '>=' , request()->start_date);
                        $query ->whereDate('bookings.created_at', '<=' , request()->end_date);

                        if(!empty(request()->event_id))
                            $query->where(['event_id', request()->event_id]);
                    }
                })->with(['tickets', 'bookings' => function($query) use($sub_organizer_id) {
                
                $query->where(function($query) use($sub_organizer_id){
                        // in case of searching by between two dates
                        if(!empty(request()->start_date) && !empty(request()->end_date))
                        {
                            $query ->whereDate('bookings.created_at', '>=' , request()->start_date);
                            $query ->whereDate('bookings.created_at', '<=' , request()->end_date);

                            if(!empty(request()->event_id))
                                $query->where(['event_id', request()->event_id]);
                        }
                    if(!empty($sub_organizer_id)) {
                        $query->where(function($query) use($sub_organizer_id) {
                                $query->orWhere('pos_id' ,'=', $sub_organizer_id)->orWhere('agent_id' ,'=', $sub_organizer_id)->orWhere('sponsor_id' ,'=', $sub_organizer_id);
                        });
                    }   
                })->where('is_bulk', 1);
        }, 'bookings.checkins', 'tickets.bookings' => function($query) use($sub_organizer_id) {
                
                $query->where(function($query) use($sub_organizer_id){
                        
                    // in case of searching by between two dates
                    if(!empty(request()->start_date) && !empty(request()->end_date))
                    {
                        $query ->whereDate('bookings.created_at', '>=' , request()->start_date);
                        $query ->whereDate('bookings.created_at', '<=' , request()->end_date);

                        if(!empty(request()->event_id))
                            $query->where(['event_id', request()->event_id]);
                    }

                    if(!empty($sub_organizer_id)) {
                        $query->where(function($query) use($sub_organizer_id) {
                                $query->orWhere('pos_id' ,'=', $sub_organizer_id)->orWhere('agent_id' ,'=', $sub_organizer_id)->orWhere('sponsor_id' ,'=', $sub_organizer_id);
                        });
                    }   
                })->where('is_bulk', 1);
            }, 'tickets.bookings.checkins'])->withSum('tickets', 'quantity')->where(['user_id' => $user_id]);
        
        if($event_id > 0)
        {
            $full_query = $query->where('id', $event_id);
        }

        // Order latest events first
        $full_query = $full_query->orderBy('events.id', 'desc');
        
        $totalData = Event::whereHas('bookings', function ($query) {
                            if(!empty(request()->start_date) && !empty(request()->end_date))
                            {
                                $query ->whereDate('bookings.created_at', '>=' , request()->start_date);
                                $query ->whereDate('bookings.created_at', '<=' , request()->end_date);

                                if(!empty(request()->event_id))
                                    $query->where(['event_id', request()->event_id]);
                            }
                        })->with(['bookings' => function($query) use($sub_organizer_id) {
                        
                                $query->where(function($query) use($sub_organizer_id){
                                    
                                    // in case of searching by between two dates
                                    if(!empty(request()->start_date) && !empty(request()->end_date))
                                    {
                                        $query ->whereDate('bookings.created_at', '>=' , request()->start_date);
                                        $query ->whereDate('bookings.created_at', '<=' , request()->end_date);

                                        if(!empty(request()->event_id))
                                            $query->where(['event_id', request()->event_id]);
                                    }

                                    if(!empty($sub_organizer_id)) {
                                        $query->where(function($query) use($sub_organizer_id) {
                                                $query->orWhere('pos_id' ,'=', $sub_organizer_id)->orWhere('agent_id' ,'=', $sub_organizer_id)->orWhere('sponsor_id' ,'=', $sub_organizer_id);
                                        });
                                    }   
                            })->where('is_bulk', 1);
                        } ])->where(['user_id' => $user_id])->count();        

        $totalFiltered = $totalData; 

        $events = $full_query->get();
        
        $data = [];

        if($events->isNotEmpty())
        {
            $custom_key = 0;

            foreach ($events as $key => $event)
            {
                // Group bookings by bulk_code
                $bulkBookings = $event->bookings->groupBy('bulk_code');
                
                foreach($bulkBookings as $bulkCode => $bookings)
                {
                    //heading row for bulk group
                    $data[$custom_key]['title'] = $event->title;
                    $data[$custom_key]['tickets'] = "Distributor: ". $bookings->first()->distributor_tag . " #" . $bulkCode;
                    $data[$custom_key]['tickets_quantity'] = $bookings->sum('quantity');
                    $data[$custom_key]['tickets_checked_in'] = $bookings->sum(function($b){
                        $checkedCount = $b->checkins->count();
                        $allowed = (int) ($b->quantity ?? 0);
                        return min($checkedCount, $allowed);
                    });
                    $custom_key++;

                    // Individual ticket types within bulk group
                    foreach($event->tickets as $ticket)
                    {
                        $ticketBookings = $ticket->bookings->where('bulk_code', $bulkCode);
                        if($ticketBookings->isEmpty())
                            continue;

                        $data[$custom_key]['title'] = $event->title;
                        $data[$custom_key]['tickets'] = $ticket->title;
                        $data[$custom_key]['tickets_quantity'] = $ticketBookings->sum('quantity');
                        $data[$custom_key]['tickets_checked_in'] = $ticketBookings->sum(function($b){
                            $checkedCount = $b->checkins->count();
                            $allowed = (int) ($b->quantity ?? 0);
                            return min($checkedCount, $allowed);
                        });
                        $custom_key++;
                    }
                }
            }
        }
        
        return response()->json(['rows' => $data, 'total' => $totalFiltered]);
    }

}
