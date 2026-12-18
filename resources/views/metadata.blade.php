<dl>
    <div>
        <dt>{{ __($messages . 'type') }}</dt>
        <dd>{{ $item['type'] }}</dd>
    </div>
    <div>
        <dt>{{ __($messages . 'language') }}</dt>
        <dd>{{ $item['locale'] }}</dd>
    </div>
    <div>
        <dt>{{ __($messages . 'version') }}</dt>
        <dd>{{ $item['version'] }}</dd>
    </div>
    <div>
        <dt>{{ __($messages . 'effective') }}</dt>
        <dd><time datetime="{{ $item['effectiveAt'] }}">{{ str_replace(['T', '+00:00'], [' ', ' UTC'], $item['effectiveAt']) }}</time></dd>
    </div>
</dl>
