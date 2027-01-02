@extends('layouts.portal')
@section('title', 'System settings')
@section('subtitle', 'Platform details, commission rules and payment instructions')

@section('content')
<form method="POST" action="{{ route('admin.settings.update') }}">
    @csrf @method('PUT')
    <div class="row g-4">
        @foreach ($groups as $group => $fields)
            <div class="col-lg-{{ $group === 'General' ? 12 : 6 }}">
                <div class="card h-100">
                    <div class="card-header">{{ $group }}</div>
                    <div class="card-body row g-3">
                        @foreach ($fields as $key => $field)
                            @php [$label, $type, $default] = $field; @endphp
                            <div class="{{ $type === 'textarea' ? 'col-12' : ($group === 'General' ? 'col-md-4' : 'col-12') }}">
                                <label class="form-label small">{{ $label }}</label>
                                @if ($type === 'textarea')
                                    <textarea name="{{ $key }}" rows="2" class="form-control">{{ old($key, setting($key, $default)) }}</textarea>
                                @elseif ($type === 'select')
                                    <select name="{{ $key }}" id="{{ $key }}" class="form-select" aria-label="{{ $label }}">@foreach ($field[3] as $v => $text)<option value="{{ $v }}" @selected(old($key, setting($key, $default)) === $v)>{{ $text }}</option>@endforeach</select>
                                @else
                                    <input type="{{ $type }}" id="{{ $key }}" step="{{ $key === 'usd_rate' ? 'any' : '0.5' }}" name="{{ $key }}" value="{{ old($key, setting($key, $default)) }}" class="form-control">
                                @endif
                                @if ($key === 'usd_rate')
                                    <div class="form-text">{{ ! \App\Services\ExchangeRate::isLive() ? 'Fixed by admin.' : (($at = \App\Services\ExchangeRate::updatedAt()) ? 'Live rate, last updated '.$at->timezone('Africa/Kigali')->format('d M Y, H:i').'.' : 'Waiting for the first live rate.') }} Used to work out the RWF value of listings priced in dollars.</div>
                                @endif
                            </div>
                        @endforeach
                        @if ($group === 'Commissions')
                            <div class="col-12 small text-muted bg-surface rounded p-3">
                                <strong>How commission is split when a deal completes:</strong><br>
                                • <em>In-house deal:</em> agent earns their personal share %; Terra keeps the rest.<br>
                                • <em>Partner deal:</em> Terra keeps the plan's platform fee %; the partner gets the remainder, out of which a subcontractor earns their share %.<br>
                                • <em>Referral:</em> if the client was referred by a partner, the referral % is paid from Terra's share.
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        @endforeach
    </div>
    <div class="mt-4"><button class="btn btn-primary btn-lg"><i class="bi bi-check2"></i> Save settings</button></div>
</form>
<script>
    (() => {
        const mode = document.getElementById('usd_rate_mode'), rate = document.getElementById('usd_rate');
        const sync = () => { rate.readOnly = mode.value === 'live'; rate.classList.toggle('bg-surface', rate.readOnly); };
        mode.addEventListener('change', sync); sync();
    })();
</script>
@endsection
