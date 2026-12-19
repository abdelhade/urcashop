<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\StoreSetting;
use App\Services\CartService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class CartController extends Controller
{
    public function __construct(private readonly CartService $carts) {}

    public function show(Request $request): InertiaResponse
    {
        $cart = $this->carts->current($request);
        $notices = $this->carts->refresh($cart);

        return Inertia::render('Tenant/Storefront/Cart', [
            'storeSettings' => StoreSetting::current(),
            'cart' => $this->carts->summary($cart),
            'notices' => $notices,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'variant_id' => ['required', 'integer'],
            'quantity' => ['required', 'integer', 'min:1', 'max:'.CartService::MAX_QUANTITY_PER_LINE],
        ]);

        $this->carts->add($this->carts->current($request), (int) $data['variant_id'], (int) $data['quantity']);

        return back()->with('success', 'تمت الإضافة إلى السلة.');
    }

    public function update(Request $request, int $item): RedirectResponse
    {
        $data = $request->validate([
            'quantity' => ['required', 'integer', 'min:0', 'max:'.CartService::MAX_QUANTITY_PER_LINE],
        ]);

        $this->carts->update($this->carts->current($request), $item, (int) $data['quantity']);

        return back();
    }

    public function destroy(Request $request, int $item): RedirectResponse
    {
        $this->carts->remove($this->carts->current($request), $item);

        return back();
    }
}
