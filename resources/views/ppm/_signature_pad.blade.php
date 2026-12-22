@php
    $fieldName = $name ?? 'signature';
    $canvasId = $id ?? 'sig-'.uniqid();
    $isRequired = $required ?? true;
    $allowRejectBypass = $allowRejectBypass ?? false;
@endphp
<div class="signature-pad-box" data-signature-pad @if($allowRejectBypass) data-signature-allow-reject="1" @endif>
    <div class="signature-pad-header">
        <div>
            <strong>{{ $label ?? 'Tanda Tangan Digital' }} @if($isRequired)<span class="required">*</span>@endif</strong>
            <small class="muted" style="display:block;">
                Penandatangan: <strong>{{ $signerName }}</strong>@if(!empty($signerPosition)) · {{ $signerPosition }}@endif
            </small>
        </div>
        <button type="button" class="secondary small-btn" data-signature-clear>Hapus TTD</button>
    </div>
    <div class="signature-canvas-frame">
        <canvas id="{{ $canvasId }}" class="signature-canvas" width="520" height="170" aria-label="{{ $label ?? 'Kotak tanda tangan' }}"></canvas>
    </div>
    <input type="hidden" name="{{ $fieldName }}" value="{{ old($fieldName) }}" data-signature-input @if($isRequired) data-signature-required="1" @endif>
    <div class="signature-pad-footer">
        <small class="muted" data-signature-status>Goreskan tanda tangan menggunakan mouse atau jari pada kotak di atas.</small>
    </div>
</div>
