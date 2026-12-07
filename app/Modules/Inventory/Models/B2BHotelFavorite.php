<?php
namespace App\Modules\Inventory\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
final class B2BHotelFavorite extends Model {
    use HasUuids;
    protected $table = 'rt_b2b_hotel_favorites';
    protected $fillable = ['company_id','user_id','supplier_code','hid','hotel_content'];
    protected $casts = ['hid'=>'integer','hotel_content'=>'array'];
}
