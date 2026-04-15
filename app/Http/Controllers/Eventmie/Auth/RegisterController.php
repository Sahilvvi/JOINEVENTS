<?php

namespace App\Http\Controllers\Eventmie\Auth;

use Classiebit\Eventmie\Http\Controllers\Auth\RegisterController as BaseRegisterController;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Config;
use App\Service\MailChimpService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;

class RegisterController extends BaseRegisterController
{
    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
        // Note: throttle.recaptcha middleware is already applied in parent controller
        // The app middleware (App\Http\Middleware\ThrottleRecaptcha) will be used
        // because it's registered in bootstrap/app.php after the package service provider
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

    /**
     * Get a validator for an incoming registration request.
     *
     * @return \Illuminate\Contracts\Validation\Validator
     */
    protected function validator(array $data)
    {
        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users'],
            'password' => ['required', 'string', 'min:8'],
            'accept' => ['required'],
        ];

        // Only require reCAPTCHA if it's configured
        if ($this->isRecaptchaEnabled()) {
            $rules['g-recaptcha-response'] = 'required';
        }

        $messages = [];
        if ($this->isRecaptchaEnabled()) {
            $messages['g-recaptcha-response.required'] = 'The reCAPTCHA verification is required.';
        }

        return Validator::make($data, $rules, $messages);
    }

    /**
     * Handle a registration request for the application.
     *
     * @return \Illuminate\Http\RedirectResponse|\Illuminate\Http\JsonResponse
     */
    public function register(Request $request)
    {
        // Validate form data first (matches base controller behavior)
        $this->validator($request->all())->validate();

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
                    \Log::warning('RegisterController: reCAPTCHA API request failed', [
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
                    \Log::warning('RegisterController: reCAPTCHA validation failed', [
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
                        \Log::warning('RegisterController: reCAPTCHA score too low', [
                            'score' => $score,
                            'ip' => $request->ip(),
                        ]);

                        return redirect()->back()
                            ->withInput($request->except('password'))
                            ->withErrors(['g-recaptcha-response' => 'The reCAPTCHA verification failed. Please try again.']);
                    }
                }
            } catch (\Exception $e) {
                \Log::error('RegisterController: reCAPTCHA validation exception', [
                    'message' => $e->getMessage(),
                    'ip' => $request->ip(),
                ]);

                return redirect()->back()
                    ->withInput($request->except('password'))
                    ->withErrors(['g-recaptcha-response' => 'The reCAPTCHA verification failed. Please try again.']);
            }
        }

        try {
            $user = $this->create($request->all());
            
            if (! $user || ! $user->id) {
                \Log::error('RegisterController: User creation returned invalid user', [
                    'user' => $user,
                ]);

                return redirect()->back()
                    ->withInput($request->except('password'))
                    ->withErrors(['email' => 'Registration failed. Please try again.']);
            }
        } catch (\Throwable $th) {
            \Log::error('RegisterController: User creation failed', [
                'message' => $th->getMessage(),
                'trace' => $th->getTraceAsString(),
            ]);

            return redirect()->back()
                ->withInput($request->except('password'))
                ->withErrors(['email' => 'Registration failed. Please try again.']);
        }

        // Dispatch registered event - if it fails, log but continue
        try {
            event(new \Illuminate\Auth\Events\Registered($user));
        } catch (\Throwable $th) {
            \Log::warning('RegisterController: Registered event dispatch failed', [
                'message' => $th->getMessage(),
                'user_id' => $user->id ?? null,
            ]);
            // Continue with login even if event dispatch fails
        }

        $this->guard()->login($user);

        if ($response = $this->registered($request, $user)) {

            return $response;
        }

        $url = \Session::get('url.intended');

        if (\Illuminate\Support\Str::contains($url, ['voyager-assets', 'frontend-assets'])) {
            return redirect()->route('eventmie.welcome');
        }

        return $request->wantsJson()
                    ? new \Illuminate\Http\JsonResponse([], 201)
                    : redirect()->intended($url);
    }

    /**
     * Create a new user instance after a valid registration.
     *
     * @param  array  $data
     * @return \App\User
     */
    protected function create(array $data)
    {
        $user   = User::create([
                    'name'      => $data['name'],
                    'email'     => $data['email'],
                    'password'  => Hash::make($data['password']),
                    'role_id'  => 2,
                ]);

        // Send welcome email
        if(!empty($user->id))
        {
            // ====================== Notification ====================== 
            $mail['mail_subject']   = __('eventmie-pro::em.register_success');
            $mail['mail_message']   = __('eventmie-pro::em.get_tickets');
            $mail['action_title']   = __('eventmie-pro::em.login');
            $mail['action_url']     = eventmie_url();
            $mail['n_type']         = "user";

            /* CUSTOM */
            $mail['user']           = $user;
            /* CUSTOM */

            // notification for
            $notification_ids       = [
                1, // admin
                $user->id, // new registered user
            ];

            // CUSTOM
            try {
                $this->mailchimp_notification($user);
            } catch (\Throwable $th) {
                \Log::warning('RegisterController: MailChimp notification failed', [
                    'message' => $th->getMessage(),
                    'user_id' => $user->id ?? null,
                ]);
                // Continue even if MailChimp fails
            }
            // CUSTOM

            $users = User::whereIn('id', $notification_ids)->get();
            if(checkMailCreds()) 
            {
                try {
                    // \Notification::locale(\App::getLocale())->send($users, new MailNotification($mail));
                    //CUSTOM
                    \App\Jobs\RegistrationEmailJob::dispatch($mail, $users, 'register')->delay(now()->addSeconds(10));
                    //CUSTOM
                } catch (\Throwable $th) {}
            }
            // ====================== Notification ======================     
        }
        
        $this->redirectTo = \Session::get('url.intended'); 
        
        return $user;
    }

    /**
     * 
     */
    public function mailchimp_notification($user = null)
    {
        // mailchimp subcribe new user to admin
        $admin_id   = 1;
        $admin_user = User::find($admin_id)->toArray();
        if(!empty($admin_user) && !empty($admin_user['mailchimp_apikey']) && !empty($admin_user['mailchimp_list_id']))
        {
            $mailchimp = new MailChimpService($admin_user['mailchimp_apikey']);
            
            if(!$mailchimp->isSubscribed($user->email, $admin_user['mailchimp_list_id'])) {
                $mailchimp->subscribe($user->email, $admin_user['mailchimp_list_id']);
            }
            
            // Add tags
            $mailchimp->addTags($user->email, $admin_user['mailchimp_list_id'], ['Register']);
        }
       
    }


}
