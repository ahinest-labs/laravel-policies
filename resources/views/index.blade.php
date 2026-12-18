@extends('policies::layout', ['pageTitle' => __($messages . 'title')])

@section('content')
    <header>
        <strong>{{ __($messages . 'title') }}</strong>
        <h1>{{ __($messages . 'current') }}</h1>
        @if ($filtered || count($languages) > 1)
            <nav aria-label="{{ __($messages . 'language') }}">
                @if ($filtered)
                    <a href="{{ route('policies.index') }}">{{ __($messages . 'all') }}</a>
                @else
                    @foreach ($languages as $language)
                        <a href="{{ route('policies.index', ['locale' => $language]) }}">{{ $language }}</a>
                    @endforeach
                @endif
            </nav>
        @endif
    </header>
    @forelse ($items as $item)
        <article>
            <h2 lang="{{ $item['locale'] }}">
                <a href="{{ route('policies.show', $item['route']) }}">{{ $item['title'] }}</a>
            </h2>
            @include('policies::metadata')
        </article>
    @empty
        <p>{{ __($messages . 'empty') }}</p>
    @endforelse
@endsection
