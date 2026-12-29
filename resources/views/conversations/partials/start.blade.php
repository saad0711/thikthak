{{-- F12: start (or reopen) the chat about $serviceRequest. A customer also passes $providerId. --}}
@can('create', [\App\Models\Conversation::class, $serviceRequest])
    <form method="POST" action="{{ route('conversations.store', $serviceRequest) }}" class="{{ $class ?? '' }}">
        @csrf
        @isset($providerId)
            <input type="hidden" name="provider_id" value="{{ $providerId }}">
        @endisset
        <button type="submit" class="{{ $buttonClass ?? 'btn-secondary text-xs' }}">{{ $label ?? 'Message' }}</button>
    </form>
@endcan
