<div class="footer pt-8 pb-2">
    <div class="container">
        <div class="row">
            <div class="col-lg-4">
                <div class="d-lg-flex align-items-center mb-2">
                    <img src="{{ getStorageImage(setting('site.logo')) }}" alt="{{ setting('site.site_name') }}" class="img-fluid w-lg-auto" style="max-height: 75px;">
                    <div class="w-100 w-lg-auto mt-2 mt-lg-0 ms-lg-3">
                        <p class="fs-5 fw-bold mb-0 lh-p2">{{ setting('site.site_name') }}</p>
                        <p class="small opacity-75 mb-0">{{ setting('site.site_slogan') }}</p>
                    </div>
                </div>
                
                <div class="d-flex gap-3 justify-content-center justify-content-md-start justify-content-xl-center mb-3 mt-lg-0 mt-3">
                    @if (!empty(setting('site.playstore_url')))
                        <div>
                            <a href="{{setting('site.playstore_url')}}" class="btn btn-dark btn-sm py-2 px-3 rounded-3 border border-1">
                                <p class="text-gray-400 small m-0">@lang('eventmie-pro::em.app_download_on')</p>
                                <i class="fab fa-google-play"></i> <strong>@lang('eventmie-pro::em.play_store')</strong>
                            </a>
                        </div>
                    @endif
                    @if (!empty(setting('site.appstore_url')))
                        <div>
                            <a href="{{setting('site.appstore_url')}}" class="btn btn-dark btn-sm py-2 px-3 rounded-3 border border-1">
                                <p class="text-gray-400 small m-0">@lang('eventmie-pro::em.app_download_on')</p>
                                <i class="fab fa-apple"></i> <strong>@lang('eventmie-pro::em.app_store')</strong>
                            </a>
                        </div>
                    @endif
                </div>

                <p class="small text-gray-500 text-white">&copy; {{ date('Y') }} @if (!empty(setting('site.site_footer'))) {!! setting('site.site_footer') !!}@endif</p>
                
            </div>
            <div class="col-lg-8 d-flex flex-wrap justify-content-between">
                <div class="footer-column text-start">
                    <h6 class="fw-bold mb-2">@lang('eventmie-pro::em.useful_links')</h6>
                    <ul class="list-unstyled small lh-lg">
                        <li><a class="footer-link" href="{{ route('eventmie.page', ['page' => 'about']) }}">@lang('eventmie-pro::em.about')</a></li>
                        <li><a class="footer-link" href="{{ route('eventmie.events_index') }}">@lang('eventmie-pro::em.events')</a></li>
                        <li><a class="footer-link" href="{{ route('eventmie.get_posts') }}">@lang('eventmie-pro::em.blogs')</a></li>
                        <li><a class="footer-link" href="{{ route('eventmie.page', ['page' => 'terms']) }}">@lang('eventmie-pro::em.terms')</a></li>
                        <li><a class="footer-link" href="{{ route('eventmie.page', ['page' => 'privacy']) }}">@lang('eventmie-pro::em.privacy')</a></li>
                    </ul>
                </div>
                <div class="footer-column text-start">
                    <h6 class="fw-bold mb-2">@lang('eventmie-pro::em.social')</h6>
                    <ul class="list-unstyled small lh-lg">
                        @if (setting('social.facebook')) <li><a class="footer-link" href="https://www.facebook.com/{{ setting('social.facebook') }}" target="_blank">@lang('eventmie-pro::em.facebook')</a></li> @endif
                        @if (setting('social.twitter')) <li><a class="footer-link" href="https://x.com/{{ setting('social.twitter') }}" target="_blank">@lang('eventmie-pro::em.twitter')</a></li> @endif
                        @if (setting('social.instagram')) <li><a class="footer-link" href="{{ setting('social.instagram') }}" target="_blank">@lang('eventmie-pro::em.instagram')</a></li> @endif
                        @if (setting('social.linkedin')) <li><a class="footer-link" href="{{ setting('social.linkedin') }}" target="_blank">@lang('eventmie-pro::em.linkedin')</a></li> @endif
                    </ul>
                </div>
                <div class="footer-column text-start">
                    <h6 class="fw-bold mb-2">@lang('eventmie-pro::em.contact')</h6>
                    <ul class="list-unstyled small lh-lg">
                        <li><a class="footer-link" href="{{ route('eventmie.contact') }}">@lang('eventmie-pro::em.contact_send_message')</a></li>
                        <li><a class="footer-link" href="{{ route('eventmie.contact') }}">@lang('eventmie-pro::em.contact_find_us')</a></li>
                    </ul>
                </div>
            </div>
        </div>

        @php $footerMenuItems = footerMenu() @endphp
        @if (!empty($footerMenuItems))
        <div class="row">
            <div class="col-lg-4">&nbsp;</div>
            <div class="col-lg-8 d-flex flex-wrap justify-content-between">
                @php $key = 1; @endphp
                @foreach ($footerMenuItems as $parentItem)
                    <div class="footer-column text-start">
                        <h6 class="fw-bold mb-2"><i class="{{ $parentItem->icon_class }}"></i> {{ $parentItem->title }}</h6>
                        <ul class="list-unstyled small lh-lg">
                            @foreach ($parentItem->submenu as $childItem)
                                <li>
                                    <a class="footer-link" target="{{ $childItem->target }}"
                                        href="{{ $childItem->url }}">
                                        <i class="{{ $childItem->icon_class }}"></i> {{ $childItem->title }}
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </div>

                    {{-- @if (!($key % 4))
                    </div>
                    @endif --}}

                    @php $key++; @endphp
                @endforeach
            </div>
        </div>
        @endif

        <div class="row justify-content-center mb-4 mt-4">
            <div class="col-auto h-scroll h-scroll-dark">
                @foreach (lang_selector() as $val)
                    <a class="btn btn-sm btn-outline-light mx-1 {{ $val == config('app.locale') ? 'active' : '' }}" href="{{ route('eventmie.change_lang', ['lang' => $val]) }}">
                        @lang('eventmie-pro::em.lang_' . $val)
                    </a>
                @endforeach
            </div>
        </div>

        
    </div>
</div>
