@php
    $hasSigned = !empty($signaturePath);
    $isRejected = $isRejected ?? false;
    $waitingText = $waitingText ?? 'Menunggu tanda tangan';
@endphp
<div class="ppm-sig-compact-item {{ $hasSigned ? 'is-signed' : ($isRejected ? 'is-rejected' : 'is-waiting') }}" data-sig-viewer>
    <div class="ppm-sig-compact-head">
        <div class="ppm-sig-compact-info">
            <small class="muted">{{ $title }}</small>
            @if($hasSigned)
                <div class="ppm-sig-compact-name">
                    <strong>{{ $signerName }}</strong>
                    <span class="badge verified">Tertandatangani</span>
                </div>
                <small class="muted">{{ $signerPosition }}@if(!empty($signedAt)) · {{ $signedAt->format('d/m/Y H:i') }}@endif</small>
            @elseif($isRejected)
                <div class="ppm-sig-compact-name">
                    <strong>{{ $signerName }}</strong>
                    <span class="badge rejected">Ditolak</span>
                </div>
                @if(!empty($signedAt))
                    <small class="muted">{{ $signedAt->format('d/m/Y H:i') }}</small>
                @endif
            @else
                <small class="muted">{{ $waitingText }}</small>
            @endif
        </div>

        @if($hasSigned)
            <button
                type="button"
                class="button secondary small-btn"
                data-sig-toggle
                data-sig-src="{{ route('ppm.signature', [$ppm, $slot]) }}"
                aria-expanded="false"
            >
                Lihat TTD
            </button>
        @endif
    </div>

    @if($hasSigned)
        <div class="ppm-sig-reveal" data-sig-panel hidden>
            <a href="{{ route('ppm.signature', [$ppm, $slot]) }}" target="_blank" rel="noopener" title="Buka tanda tangan ukuran penuh">
                <img class="ppm-sig-img" data-sig-img alt="TTD {{ $title }}" loading="lazy">
            </a>
        </div>
    @endif
</div>
