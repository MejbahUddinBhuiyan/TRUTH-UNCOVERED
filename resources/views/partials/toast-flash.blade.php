{{-- Keep existing inline messages; the shared frontend additionally announces them. --}}
@foreach (['success' => 'success', 'status' => 'success', 'error' => 'error'] as $key => $kind)
    @if (is_string(session($key)) && trim(session($key)) !== '')
        <span hidden data-tu-flash="{{ $kind }}">{{ session($key) }}</span>
    @endif
@endforeach
@if ($errors->any())
    <span hidden data-tu-flash="error">{{ $errors->first() }}</span>
@endif
