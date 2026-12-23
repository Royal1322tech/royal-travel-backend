@php $fieldValue=($sensitive ?? false)?'':old($name,$value??''); @endphp
<label class="tr-field {{ ($full??false)?'full':'' }}">
    <span>{{ $label }} @if($required??false)<span aria-hidden="true">*</span>@endif</span>
    @if(isset($options))
      <select name="{{ $name }}" @if($required??false) required @endif><option value="">Select</option>@foreach($options as $key=>$option)<option value="{{ $key }}" @selected((string)$fieldValue===(string)$key)>{{ $option }}</option>@endforeach</select>
    @elseif(($inputType??'text')==='textarea')
      <textarea name="{{ $name }}" @if($required??false) required @endif placeholder="{{ $placeholder??'' }}">{{ $fieldValue }}</textarea>
    @else
      <input type="{{ $inputType??'text' }}" name="{{ $name }}" value="{{ $fieldValue }}" @if($required??false) required @endif @if(isset($min)) min="{{ $min }}" @endif @if(isset($max)) max="{{ $max }}" @endif @if(isset($step)) step="{{ $step }}" @endif placeholder="{{ $placeholder??'' }}" @if($sensitive??false) autocomplete="off" @endif>
    @endif
    @if(isset($hint))<small>{{ $hint }}</small>@endif
    @error($name)<small style="color:#b42318">{{ $message }}</small>@enderror
</label>
