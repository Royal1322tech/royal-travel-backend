@php
    $v=$value instanceof \BackedEnum ? $value->value : ($value ?? 'not_reviewed');
    $tone=match($v){'active','approved','verified','passed','available'=>'good','pending','update_required','pending_final_approval','inspection_failed'=>'warn','rejected','failed','expired','suspended'=>'bad','under_review','inspection_scheduled','scheduled','on_trip'=>'info',default=>''};
@endphp
<span class="tr-badge {{ $tone }}">{{ str($v)->replace('_',' ')->title() }}</span>
