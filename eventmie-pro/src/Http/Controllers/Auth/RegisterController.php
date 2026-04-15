<?php

namespace Classiebit\Eventmie\Http\Controllers\Auth;
use Facades\Classiebit\Eventmie\Eventmie;

use App\Http\Controllers\Controller;

use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Http;
use Illuminate\Foundation\Auth\RegistersUsers;

use Classiebit\Eventmie\Models\User;
use Classiebit\Eventmie\Notifications\MailNotification;

use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
class RegisterController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Register Controller
    |--------------------------------------------------------------------------
    |
    | This controller handles the registration of new users as well as their
    | validation and creation. By default this controller uses a trait to
    | provide this functionality without requiring any additional code.
    |
    */

    use RegistersUsers;

    /**
     * Where to redirect users after registration.
     *
     * @var string
     */
    protected $redirectTo = '/';

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
         // language change
        $this->middleware('common');
        $this->middleware('guest');
        $this->middleware('throttle.recaptcha')->only('register');
        $this->redirectTo = \URL::previous();
    }

    /**
     * Show the application registration form.
     *
     * @return \Illuminate\Http\Response
     */
    public function showRegistrationForm()
    {   
        \Session::put('url.intended',\URL::previous());

        return Eventmie::view('eventmie::auth.register');
    }

    /**
     * Handle a registration request for the application.
     *
     * @param  \Illuminate\Http\Request  $request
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
            event(new Registered($user));
        }catch(\Throwable $th) {
        
        }

        $this->guard()->login($user);

        
        if ($response = $this->registered($request, $user)) {
            
            return $response;
        }


        $url = \Session::get('url.intended');

        if(Str::contains($url, ['voyager-assets', 'frontend-assets'])) {
            return  redirect()->route('eventmie.welcome');
        }

        return $request->wantsJson()
                    ? new JsonResponse([], 201)
                    : redirect()->intended($url);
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
     * @param  array  $data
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

            // notification for
            $notification_ids       = [
                1, // admin
                $user->id, // new registered user
            ];
            
            $users = User::whereIn('id', $notification_ids)->get();
            if(checkMailCreds()) 
            {
                try {
                    \Notification::locale(\App::getLocale())->send($users, new MailNotification($mail));
                } catch (\Throwable $th) {
                    
                }
            }
            // ====================== Notification ======================     
        }
        
        $this->redirectTo = \Session::get('url.intended'); 
        
        return $user;
    }

    
    
}
