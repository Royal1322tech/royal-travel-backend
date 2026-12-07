<?php
namespace App\Http\Controllers\Api\V1\B2B\Hotels;
use App\Http\Controllers\Controller;
use App\Modules\Inventory\Models\B2BHotelFavorite;
use App\Services\Hotels\B2BHotelFavoriteService;
use App\Services\Hotels\RateHawkHotelContentService;
use App\Services\Hotels\RateHawkPublicHotelProjector;
use App\Services\Suppliers\SupplierEntitlementService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;
final class HotelFavoriteController extends Controller {
    public function index(Request $request, B2BHotelFavoriteService $favorites) {
        $data = $request->validate(['per_page'=>'sometimes|integer|min:1|max:50']);
        $page = $favorites->query($request)->orderByDesc('created_at')->orderByDesc('id')->paginate($data['per_page'] ?? 20)->through(fn ($row) => $favorites->present($row));
        return response()->json(['success'=>true,'data'=>$page])->header('Cache-Control','private, no-store');
    }
    public function store(Request $request, B2BHotelFavoriteService $favorites, RateHawkHotelContentService $content, RateHawkPublicHotelProjector $projector, SupplierEntitlementService $entitlements) {
        $data = $request->validate(['hid'=>'required|integer|min:1','language'=>'sometimes|in:en,ar']);
        $query = $favorites->query($request);
        abort_unless($entitlements->isAllowed('RATEHAWK','b2b','hotel'),503,'Hotel supplier unavailable.');
        $hid = (int)$data['hid'];
        $existing = (clone $query)->where('hid',$hid)->first();
        if ($existing) return response()->json(['success'=>true,'data'=>$favorites->present($existing)])->header('Cache-Control','private, no-store');
        try { $hotel = $content->getHotel($hid,$data['language'] ?? 'en'); }
        catch (Throwable $e) { report($e); return response()->json(['success'=>false,'message'=>'Hotel content unavailable.'],503); }
        abort_if(($hotel['is_closed'] ?? false) === true || ($hotel['deleted'] ?? false) === true,422,'Hotel unavailable.');
        $snapshot = array_intersect_key($projector->preview(0,[],$hotel),array_flip(['name','address','stars','image','latitude','longitude']));
        $identity = ['company_id'=>strtolower((string)$request->attributes->get('authenticated_company_id')),'user_id'=>$request->user()->id,'supplier_code'=>'RATEHAWK','hid'=>$hid];
        $favorite = B2BHotelFavorite::query()->firstOrCreate($identity,['hotel_content'=>$snapshot]);
        return response()->json(['success'=>true,'data'=>$favorites->present($favorite)],$favorite->wasRecentlyCreated ? 201 : 200)->header('Cache-Control','private, no-store');
    }
    public function check(Request $request, B2BHotelFavoriteService $favorites) {
        $data = $request->validate(['hid'=>'required|integer|min:1']);
        return response()->json(['success'=>true,'data'=>['hid'=>(int)$data['hid'],'is_favorite'=>$favorites->query($request)->where('hid',$data['hid'])->exists()]])->header('Cache-Control','private, no-store');
    }
    public function destroy(Request $request, int $hid, B2BHotelFavoriteService $favorites) {
        abort_unless($hid > 0,422);
        $favorites->query($request)->where('hid',$hid)->delete();
        return response()->json(['success'=>true,'data'=>['hid'=>$hid,'is_favorite'=>false]])->header('Cache-Control','private, no-store');
    }
}
