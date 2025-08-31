@extends('app.app')

@section('title', 'Home')

@section('mainClass', 'p-4 text-center ')

@section('content')
<section class="">

    <h1 class="text-2xl font-bold text-gray-800 dark:text-white">Welcome to your new Laravel App!</h1>
    <p class="mt-2 text-gray-600 dark:text-gray-300">This is your starting point. Happy coding!</p>
    <button
        class="inline-block border-none py-4 px-8 m-0 no-underline bg-green-200 text-black font-sans text-base cursor-pointer text-center appearance-none transition-[background_250ms_ease-in-out,transform_150ms_ease] hover:bg-green-400 focus:bg-green-300  focus:outline focus:outline-white  active:scale-99">
        Action Button
    </button>
</section>
@endsection
