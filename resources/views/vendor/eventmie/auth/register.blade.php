@extends('eventmie::auth.authapp')

@section('title')
    @lang('eventmie-pro::em.register')
@endsection

@section('authcontent')

    <div class="card border-0 shadow">
        @if ($errors->any())
            <div class="alert alert-danger">
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>
                            <span class="" role="alert">
                                <strong>{{ $error }}</strong>
                            </span>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
        <div class="card-body p-5">


            <h3 class="mb-4">@lang('eventmie-pro::em.register')</h3>
            <!-- form -->
            {{-- <form method="POST" action="{{ route('eventmie.register') }}"> --}}
            <form method="POST" action="{{ route('eventmie.register') }}" onsubmit="event.preventDefault();onSubmit(event)"
                id="form">
                @csrf
                @honeypot

                {{-- CUSTOM CUSTOM --}}
                <!-- account type selector -->
                <div class="mb-3">
                    <label class="form-label">@lang('eventmie-pro::em.account_type')</label>
                    <div class="d-grid">
                        <div class="btn-group" role="group" aria-label="Account type">
                            <input type="radio" class="btn-check" name="account_type" id="acc_customer" value="customer" {{ old('account_type', 'customer') == 'customer' ? 'checked' : '' }}>
                            <label class="btn btn-outline-secondary w-50 text-start ps-2 ps-lg-5 py-2" for="acc_customer">
                                <i class="fas fa-user me-2"></i>
                                <span class="fw-semibold"> @lang('eventmie-pro::em.customer')</span>
                                <div class="small">@lang('eventmie-pro::em.customer_description')</div>
                            </label>

                            <input type="radio" class="btn-check" name="account_type" id="acc_organiser" value="organiser" {{ old('account_type') == 'organiser' ? 'checked' : '' }}>
                            <label class="btn btn-outline-secondary w-50 text-start ps-2 ps-lg-5 py-2" for="acc_organiser">
                                <i class="fas fa-briefcase me-2"></i>
                                <span class="fw-semibold"> @lang('eventmie-pro::em.organiser')</span>
                                <div class="small">@lang('eventmie-pro::em.organiser_description')</div>
                            </label>
                        </div>
                    </div>

                    @error('account_type')
                        <div class="invalid-feedback d-block">{{ $message }}</div>
                    @enderror

                    <div class="my-3 d-none" id="organisation_wrap">
                        <label for="organisation" class="form-label">@lang('eventmie-pro::em.organization') @lang('eventmie-pro::em.name')</label>
                        <input id="organisation" type="text" name="organisation" value="{{ old('organisation') }}"
                            class="form-control {{ $errors->has('organisation') ? ' is-invalid' : '' }}"
                            placeholder="@lang('eventmie-pro::em.organization') @lang('eventmie-pro::em.name')">
                        @error('organisation')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                </div>
                {{-- CUSTOM CUSTOM --}}

                <div class="mb-3">
                    <label for="email" class="form-label">@lang('eventmie-pro::em.name')</label>
                    <input id="name" type="text" class="form-control {{ $errors->has('name') ? ' is-invalid' : '' }}"
                        name="name" value="{{ old('name') }}" required autofocus placeholder="@lang('eventmie-pro::em.name')">
                </div>
                  


                <!-- email -->
                <div class="mb-3">
                    <label for="email" class="form-label">@lang('eventmie-pro::em.email_address')</label>
                    <input id="email" type="email"
                        class="form-control {{ $errors->has('email') ? ' is-invalid' : '' }}" name="email"
                        value="{{ old('email') }}" required placeholder="@lang('eventmie-pro::em.email')">

                </div>
                <!-- password -->
                <label for="password" class="form-label">@lang('eventmie-pro::em.password')</label>
                <div class="input-group mb-3">
                    <input id="password" type="password"
                        class="form-control {{ $errors->has('password') ? ' is-invalid' : '' }}" name="password" required
                        placeholder="@lang('eventmie-pro::em.password')">
                    <span class="input-group-text" ><span id="togglePassword" class="pointer fas fa-eye"></span></span>
                </div>

                
                <div class="mb-2">
                    <input class="form-check-input" type="checkbox" name="accept" id="accept" checked value="1"
                        hidden>
                    <p class="text-sm">
                        @lang('eventmie-pro::em.accept_terms')
                    </p>
                </div>
                <!-- button -->

                <button type="submit" class="btn btn-primary btn-block"><i class="fas fa-door-open"></i>
                    @lang('eventmie-pro::em.register')</button>

                <div class="d-flex justify-content-between mb-2 pb-2 mt-3 text-sm ">
                    <!-- form check -->
                    <div class="fw-bold">
                        <a href="{{ route('eventmie.password.request') }}" class="text-inherit">@lang('eventmie-pro::em.forgot_password')</a>
                    </div>
                    <!-- forgot password -->
                    <div class="fw-bold">
                        <a href="{{ route('eventmie.login') }}" class="text-inherit"> @lang('eventmie-pro::em.login')</a>
                    </div>
                </div>
                <div class="mt-3">
                    <hr style="border-top: 2px solid #eee;">
                    @if (!empty(config('services')['facebook']['client_id']) || !empty(config('services')['google']['client_id']))
                        <div class="d-flex justify-content-between mb-2 pb-2 mt-3 text-sm">
                            <div class="text-left">
                                <span>@lang('eventmie-pro::em.continue_with')</span>
                            </div>
                            <div class="text-right">
                                @if (!empty(config('services')['facebook']['client_id']))
                                    <a href="{{ route('eventmie.oauth_login', ['social' => 'facebook']) }}"
                                        class="btn btn-sm btn-primary btn-block"><i class="fab fa-facebook-f"></i>
                                        @lang('eventmie-pro::em.facebook')</a>
                                @endif

                                @if (!empty(config('services')['google']['client_id']))
                                    <a href="{{ route('eventmie.oauth_login', ['social' => 'google']) }}"
                                        class="btn btn-sm btn-primary btn-block"><i class="fab fa-google"></i>
                                        @lang('eventmie-pro::em.google')</a>
                                @endif
                            </div>
                        </div>
                    @endif
                </div>
            </form>



        </div>
    </div>

@endsection

@section('javascript')
    <script>
        let phone_error = true;

        const input = document.querySelector("#phone");
        let iti = null;
        if (input && window.intlTelInput) {
            iti = window.intlTelInput(input, {
                initialCountry: "us",
                showSelectedDialCode: true,
                utilsScript: "https://cdnjs.cloudflare.com/ajax/libs/intl-tel-input/19.2.16/js/utils.js"

            });
        } else {
            // If no phone input, don't block submission
            phone_error = false;
        }





        function onSubmit(e) {

            if (phone_error) {
                alert("{{ __('eventmie-pro::em.phone_error') }}");
                return true;
            }

            // set flag code
            if (iti) {
                let flag_code = iti.getSelectedCountryData();
                document.getElementById("flag_code").value = flag_code.iso2;
            }

            // set country code
            let dialCodeEl = document.querySelector(".iti__selected-dial-code");
            let dialCode = dialCodeEl ? dialCodeEl.innerHTML : '';

            // document.getElementById("phone").value = dialCode + ' ' + input.value;
            if (input) {
                document.getElementById("phone").value = input.value;
            }


            document.getElementById('form').submit();
            let submit = document.querySelector("#submit1");
            let loader = document.querySelector("#loader");

            submit.classList.add('d-none');
            loader.classList.remove('d-none');
            submit.disabled = true;

        }

        const handleChange = () => {
            if (!input || !iti) return;
            let output = document.querySelector("#output");
            let text;
            if (input.value) {

                if (iti.isValidNumber())
                    phone_error = false;
                else
                    phone_error = true;

                text = iti.isValidNumber() ? "" :
                    "<span class='label text-danger' >{{ __('eventmie-pro::em.phone_error') }}</span>";
            } else {
                text = "<span class='label text-danger' >{{ __('eventmie-pro::em.phone_error') }}</span>";
            }
            // const textNode = document.createTextNode(text);
            output.innerHTML = text;
            // output.appendChild(textNode);    
        };

        // listen to "keyup", but also "change" to update when the user selects a country
        if (input) {
            input.addEventListener('change', handleChange);
            input.addEventListener('keyup', handleChange);
        }

        const itiDropdown = document.querySelector(".iti--inline-dropdown");
        if (itiDropdown) {
            itiDropdown.classList.add('w-100');
        }

        // Organisation field toggle
        const orgWrap = document.getElementById('organisation_wrap');
        const accCustomer = document.getElementById('acc_customer');
        const accOrganiser = document.getElementById('acc_organiser');

        function toggleOrganisation() {
            if (accOrganiser && accOrganiser.checked) {
                orgWrap.classList.remove('d-none');
            } else {
                orgWrap.classList.add('d-none');
            }
        }

        if (accCustomer && accOrganiser) {
            accCustomer.addEventListener('change', toggleOrganisation);
            accOrganiser.addEventListener('change', toggleOrganisation);
            // Extra safety for some mobile browsers where change may be delayed
            accCustomer.addEventListener('click', toggleOrganisation);
            accOrganiser.addEventListener('click', toggleOrganisation);
            // initial state based on old input
            toggleOrganisation();
        }
    </script>
@endsection
