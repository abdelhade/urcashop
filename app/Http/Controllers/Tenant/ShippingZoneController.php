<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\ShippingZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/** FR-STO-03: shipping zones (one per governorate/region) with a rate and optional free-shipping threshold. */
class ShippingZoneController extends Controller
{
    public function index(): InertiaResponse
    {
        return Inertia::render('Tenant/Dashboard/Shipping/Index', [
            'zones' => ShippingZone::query()->orderBy('sort_order')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        ShippingZone::create($this->validated($request));

        return back()->with('success', 'تمت إضافة منطقة الشحن.');
    }

    public function update(Request $request, ShippingZone $zone): RedirectResponse
    {
        $zone->update($this->validated($request, $zone));

        return back()->with('success', 'تم تحديث منطقة الشحن.');
    }

    public function destroy(ShippingZone $zone): RedirectResponse
    {
        $zone->delete();

        return back()->with('success', 'تم حذف منطقة الشحن.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?ShippingZone $zone = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', 'unique:shipping_zones,name'.($zone ? ",{$zone->id}" : '')],
            'rate' => ['required', 'numeric', 'min:0', 'max:999999'],
            'free_shipping_over' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'estimated_days' => ['nullable', 'integer', 'min:0', 'max:60'],
            'is_active' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ], [
            'name.unique' => 'توجد منطقة شحن بنفس الاسم.',
        ]);

        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);

        return $data;
    }
}
