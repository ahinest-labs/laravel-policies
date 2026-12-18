@extends('policies::layout', ['pageTitle' => $item['title']])

@section('content')
    <a href="{{ route('policies.index') }}">{{ __($messages . 'back') }}</a>
    <article>
        <h1 lang="{{ $item['locale'] }}">{{ $item['title'] }}</h1>
        @include('policies::metadata')
        <a class="download" href="{{ route('policies.download', $item['route']) }}">{{ __($messages . 'download') }}</a>
    </article>
    @if ($inline)
        <p>{{ __($messages . 'fallback') }}</p>
        <iframe src="{{ route('policies.pdf', $item['route']) }}" title="{{ __($messages . 'viewer') }}" referrerpolicy="no-referrer"></iframe>
    @endif
@endsection
