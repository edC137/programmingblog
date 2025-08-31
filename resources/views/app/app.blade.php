@extends('app.base')

@section('bodyClass', ' font-body')

@section('body')
<div class="flex flex-col min-h-screen">
    @include('partials.header')
    <main class="flex-grow mx-auto @yield('mainClass')">
        @yield('content')
    </main>
    @include('partials.footer')
</div>
@endsection