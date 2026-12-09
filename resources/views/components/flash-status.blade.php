@if (session('status'))
    <div {{ $attributes->merge(['class' => 'rounded-md bg-green-50 border border-green-200 px-4 py-3 text-sm font-medium text-green-800']) }} role="status">
        {{ session('status') }}
    </div>
@endif
