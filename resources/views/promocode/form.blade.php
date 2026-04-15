@extends('eventmie::o_dashboard.index')

@section('title')
    @lang('eventmie-pro::em.promocodes')
@endsection


@section('o_dashboard')
<div class="container-fluid my-2">
    <div class="row">
        <div class="col-md-12">
            <router-view :organizer_id="{{ json_encode($organizer_id, JSON_HEX_APOS) }}"></router-view>
        </div>
    </div>
</div>
@endsection

@section('javascript')
<script>
</script>

@Vite('resources/js/manage_promocode/index.js')

@stop
