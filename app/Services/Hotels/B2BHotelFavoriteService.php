<?php
namespace App\Services\Hotels;
use App\Modules\Inventory\Models\B2BHotelFavorite;
use App\Services\Notifications\B2BNotificationContext;
use Illuminate\Http\Request;
use Illuminate\Database\Eloquent\Builder;
final class B2BHotelFavoriteService {
    public function query(Request $request): Builder {
        $context = app(B2BNotificationContext::class)->resolve($request);
        abort_unless(strtolower((string) $request->attributes->get('authenticated_company_id')) === $context['company_id'], 403);
        return B2BHotelFavorite::query()->where('company_id', $context['company_id'])->where('user_id', $context['user_id'])->where('supplier_code','RATEHAWK');
    }
    public function flags(Request $request, array $hotels): array {
        $query = $this->query($request);
        $ids = array_values(array_unique(array_filter(array_column($hotels,'hid'), fn ($id) => is_int($id) && $id > 0)));
        $found = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            foreach ((clone $query)->whereIn('hid',$chunk)->pluck('hid') as $id) $found[(string)$id] = true;
        }
        foreach ($hotels as &$hotel) $hotel['is_favorite'] = isset($found[(string)($hotel['hid'] ?? '')]);
        unset($hotel);
        return $hotels;
    }
    public function present(B2BHotelFavorite $favorite): array {
        return ['id'=>$favorite->id,'hid'=>$favorite->hid,'supplier_code'=>$favorite->supplier_code,'is_favorite'=>true,'created_at'=>$favorite->created_at?->toISOString()] + $favorite->hotel_content;
    }
}
