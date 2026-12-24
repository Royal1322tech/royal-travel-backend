<div class="tr-grid tc-package-fields">
 <label class="tr-field">Code<input name="code" value="{{ $package->code??'' }}" maxlength="64" required placeholder="half_day"></label>
 <label class="tr-field">Display order<input type="number" name="sort_order" min="0" max="10000" value="{{ $package->sort_order??0 }}" required></label>
 <label class="tr-field">Name (EN)<input name="name_en" value="{{ $package->name_en??'' }}" maxlength="120" required placeholder="Half Day"></label>
 <label class="tr-field">Name (AR)<input name="name_ar" value="{{ $package->name_ar??'' }}" maxlength="120" required dir="rtl" placeholder="نصف يوم"></label>
 <label class="tr-field">Description (EN)<textarea name="description_en" maxlength="1000">{{ $package->description_en??'' }}</textarea></label>
 <label class="tr-field">Description (AR)<textarea name="description_ar" maxlength="1000" dir="rtl">{{ $package->description_ar??'' }}</textarea></label>
 <label class="tr-field full">Duration type<select name="duration_type" data-tc-duration-type>@foreach(['fixed'=>'Fixed duration','flexible'=>'Flexible duration range','custom'=>'Custom duration range'] as $code=>$label)<option value="{{ $code }}" @selected(($package->duration_type??'fixed')===$code)>{{ $label }}</option>@endforeach</select></label>
 <label class="tr-field full" data-tc-fixed>Fixed duration (minutes)<input name="duration_minutes" type="number" min="1" max="43200" value="{{ $package->duration_minutes??'' }}" placeholder="240"></label>
 <label class="tr-field" data-tc-range>Minimum minutes<input name="min_duration_minutes" type="number" min="1" max="43200" value="{{ $package->min_duration_minutes??'' }}"></label>
 <label class="tr-field" data-tc-range>Maximum minutes<input name="max_duration_minutes" type="number" min="1" max="43200" value="{{ $package->max_duration_minutes??'' }}"></label>
 <label class="tr-check full"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($package->is_active??true)> Active on website</label>
</div>
