<div class="tr-grid">
<label class="tr-field">English name<input name="name_en" required maxlength="120" value="{{ $package->name_en??'' }}"></label><label class="tr-field">Arabic name<input name="name_ar" required maxlength="120" value="{{ $package->name_ar??'' }}"></label>
<label class="tr-field">Duration type<select name="duration_type">@foreach(['fixed','flexible','custom'] as $type)<option value="{{ $type }}" @selected(($package->duration_type??'fixed')===$type)>{{ ucfirst($type) }}</option>@endforeach</select></label>
<label class="tr-field">Fixed minutes<input type="number" min="1" max="43200" name="duration_minutes" value="{{ $package->duration_minutes??'' }}"></label>
<label class="tr-field">Minimum minutes (flexible/custom)<input type="number" min="1" max="43200" name="min_duration_minutes" value="{{ $package->min_duration_minutes??'' }}"></label>
<label class="tr-field">Maximum minutes (flexible/custom)<input type="number" min="1" max="43200" name="max_duration_minutes" value="{{ $package->max_duration_minutes??'' }}"></label>
<input type="hidden" name="is_active" value="0"><label><input type="checkbox" name="is_active" value="1" @checked($package->is_active??true)> Active package</label>
</div>
