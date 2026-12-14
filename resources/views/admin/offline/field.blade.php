<label>{{ $label }} @if($required ?? false)<span aria-hidden="true">*</span>@endif
    <input name="{{ $field }}" type="{{ $type ?? 'text' }}" value="{{ $value($form, $field, $default ?? null) }}"
        @if($required ?? false) required @endif
        @if(isset($min)) min="{{ $min }}" @endif @if(isset($max)) max="{{ $max }}" @endif
        @if(isset($maxlength)) maxlength="{{ $maxlength }}" @endif
        @if(isset($step)) step="{{ $step }}" @endif
        @if(isset($list)) list="{{ $list }}" @endif
        aria-invalid="{{ $invalid($form, $field) ? 'true' : 'false' }}">
    @if($invalid($form, $field))<span class="offline-error">{{ $errors->first($field) }}</span>@endif
</label>
