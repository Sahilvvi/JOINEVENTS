<?php

namespace Classiebit\Eventmie\Http\Controllers;
use Facades\Classiebit\Eventmie\Eventmie;

use App\Http\Controllers\Controller; 
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Http;

use Classiebit\Eventmie\Models\Contact;
use Classiebit\Eventmie\Models\User;

use Classiebit\Eventmie\Notifications\MailNotification;


class ContactController extends Controller
{

    
    public function __construct()
    {
        // language change
        $this->middleware('common');
        $this->middleware('throttle.recaptcha')->only('store_contact');
    
        $this->contact   = new Contact;
    }

    /**
     * Check if reCAPTCHA is configured and enabled.
     *
     * @return bool
     */
    protected function isRecaptchaEnabled(): bool
    {
        $siteKey = setting('recaptcha.site_key') ?: setting('recaptcha.api_site_key');
        $secretKey = setting('recaptcha.secret_key') ?: setting('recaptcha.api_secret_key');

        return ! empty($siteKey) && ! empty($secretKey);
    }


    // get featured events
    public function index($view = 'eventmie::contact', $extra = [])
    {
        return Eventmie::view($view, compact('extra'));
    }

    // contact save
    public function store_contact(Request $request)
    {
        // Only validate reCAPTCHA if it's configured
        if ($this->isRecaptchaEnabled()) {
            // Validate reCAPTCHA manually using HTTP request to Google
            $recaptchaResponse = $request->input('g-recaptcha-response');

            if (empty($recaptchaResponse) || ! is_string($recaptchaResponse)) {
                return redirect()->back()
                    ->withInput($request->except('password'))
                    ->withErrors(['g-recaptcha-response' => 'The reCAPTCHA verification is required.']);
            }

            // Validate reCAPTCHA response with Google's API
            $secretKey = setting('recaptcha.secret_key') ?: setting('recaptcha.api_secret_key');

            try {
                $verifyResponse = Http::timeout(10)->asForm()->post('https://www.google.com/recaptcha/api/siteverify', [
                    'secret' => $secretKey,
                    'response' => $recaptchaResponse,
                    'remoteip' => $request->ip(),
                ]);

                if (! $verifyResponse->successful()) {
                    \Log::warning('ContactController: reCAPTCHA API request failed', [
                        'status' => $verifyResponse->status(),
                        'ip' => $request->ip(),
                    ]);

                    return redirect()->back()
                        ->withInput($request->except('password'))
                        ->withErrors(['g-recaptcha-response' => 'The reCAPTCHA verification failed. Please try again.']);
                }

                $responseData = $verifyResponse->json();

                // Strict validation: check success flag and error codes
                if (! isset($responseData['success']) || $responseData['success'] !== true) {
                    $errorCodes = $responseData['error-codes'] ?? [];
                    \Log::warning('ContactController: reCAPTCHA validation failed', [
                        'errors' => $errorCodes,
                        'ip' => $request->ip(),
                    ]);

                    return redirect()->back()
                        ->withInput($request->except('password'))
                        ->withErrors(['g-recaptcha-response' => 'The reCAPTCHA verification failed. Please try again.']);
                }

                // Additional check: verify score for v3 (if using v3)
                $recaptchaVersion = setting('recaptcha.version') ?: 'v2';
                if ($recaptchaVersion === 'v3' && isset($responseData['score'])) {
                    $score = (float) $responseData['score'];
                    if ($score < 0.5) {
                        \Log::warning('ContactController: reCAPTCHA score too low', [
                            'score' => $score,
                            'ip' => $request->ip(),
                        ]);

                        return redirect()->back()
                            ->withInput($request->except('password'))
                            ->withErrors(['g-recaptcha-response' => 'The reCAPTCHA verification failed. Please try again.']);
                    }
                }
            } catch (\Exception $e) {
                \Log::error('ContactController: reCAPTCHA validation exception', [
                    'message' => $e->getMessage(),
                    'ip' => $request->ip(),
                ]);

                return redirect()->back()
                    ->withInput($request->except('password'))
                    ->withErrors(['g-recaptcha-response' => 'The reCAPTCHA verification failed. Please try again.']);
            }
        }

        $request->validate([
            'name'           => 'required|min:5|max:256',
            'email'          => 'required|email',
            'title'          => 'required|min:3|max:256',
            'message'        => 'required|min:2|max:1000',
        ]);

        $data = [
            'name'          => $request->name,
            'email'         => $request->email,
            'title'         => $request->title,
            'message'       => $request->message,
            'created_at'    => \Carbon\Carbon::now(),
            'updated_at'    => \Carbon\Carbon::now(),
        ];
        
        $contact     = $this->contact->store_contact($data);
        
        if(empty($contact))
        {
            return redirect()->back()->with('msg', __('eventmie-pro::em.message_sent_fail')); 
        }
        
        // ====================== Notification ====================== 
        //send notification after bookings
        $msg[]                  = __('eventmie-pro::em.name').' - '.$contact->name;
        $msg[]                  = __('eventmie-pro::em.email').' - '.$contact->email;
        $msg[]                  = __('eventmie-pro::em.title').' - '.$contact->title;
        $msg[]                  = __('eventmie-pro::em.message').' - '.$contact->message;
        $extra_lines            = $msg;

        $mail['mail_subject']   = __('eventmie-pro::em.message_sent');
        $mail['mail_message']   = __('eventmie-pro::em.get_tickets');
        $mail['action_title']   = __('eventmie-pro::em.view').' '.__('eventmie-pro::em.all').' '.__('eventmie-pro::em.events');
        $mail['action_url']     = route('eventmie.events_index');
        $mail['n_type']         = "contact";
        
        // notification for
        $notification_ids       = [
            User::whereId(1)->first(), // admin
            $contact->email
        ];
        
        // $users = User::whereIn('id', $notification_ids)->get();

        $users = $notification_ids;

        try {
            \Notification::route('mail', $users)->notify(new MailNotification($mail, $extra_lines));
        } catch (\Throwable $th) {}
        // ====================== Notification ====================== 
        
        return redirect()->back()->with('msg', __('eventmie-pro::em.message_sent')); 
    }
}    