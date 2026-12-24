<?php

namespace App\Http\Controllers\Tenant;

use App\Events\LowStockDetected;
use App\Events\PriceChanged;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\Tenant;
use App\Services\InventoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class ProductController extends Controller
{
    private const MAX_IMAGES = 5;

    private const MAX_IMAGE_KB = 4096;

    public function index(Request $request): InertiaResponse
    {
        /** @var Tenant $currentTenant */
        $currentTenant = tenant();

        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', '');
        $categoryId = $request->query('category_id');

        $filtered = Product::query()
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    // SKU is matched by prefix so the lookup stays on its unique index.
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhereIn('id', ProductVariant::query()->select('product_id')->where('sku', 'like', "{$search}%"));
                });
            })
            ->when(in_array($status, ['draft', 'active', 'archived'], true), fn ($q) => $q->where('status', $status))
            ->when($categoryId, fn ($q) => $q->where('category_id', $categoryId));

        // simplePaginate + id order: no COUNT(*) and no sort of the whole table on every scroll page.
        $products = (clone $filtered)
            ->with([
                'category:id,name',
                'variants:id,product_id,title,sku,price,compare_at_price,stock,low_stock_threshold,is_default,external_source',
                'primaryImage',
            ])
            ->orderByDesc('id')
            ->simplePaginate(20)
            ->withQueryString();

        $totalProducts = null;
        $countAll = function () use (&$totalProducts) {
            return $totalProducts ??= Product::query()->count();
        };
        $hasFilters = $search !== '' || $status !== '' || filled($categoryId);

        // Closures are skipped on infinite-scroll requests, which only ask for `products`.
        return Inertia::render('Tenant/Dashboard/Products/Index', [
            'products' => Inertia::scroll($products),
            'productsTotal' => fn () => $hasFilters ? $filtered->count() : $countAll(),
            'categories' => fn () => Category::query()->orderBy('name')->get(['id', 'name']),
            'filters' => [
                'search' => $search,
                'status' => $status,
                'category_id' => $categoryId,
            ],
            'planUsage' => fn () => [
                'used' => $countAll(),
                'limit' => $currentTenant->maxProducts(),
                'plan_name' => $currentTenant->planConfig()['name'],
            ],
            'syncPrograms' => IntegrationController::PROGRAMS,
            'syncSettings' => fn () => IntegrationController::publicSettings(),
        ]);
    }

    public function create(): InertiaResponse
    {
        /** @var Tenant $currentTenant */
        $currentTenant = tenant();

        return Inertia::render('Tenant/Dashboard/Products/Form', [
            'product' => null,
            'categories' => Category::query()->orderBy('name')->get(['id', 'name', 'parent_id']),
            'canCreateMore' => $this->canCreateMoreProducts($currentTenant),
            'planLimit' => $currentTenant->maxProducts(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var Tenant $currentTenant */
        $currentTenant = tenant();

        if (! $this->canCreateMoreProducts($currentTenant)) {
            return back()->with('error', 'لقد وصلت للحد الأقصى للمنتجات في باقتك الحالية. قم بترقية الباقة لإضافة المزيد.');
        }

        $validated = $this->validateProduct($request);

        DB::transaction(function () use ($request, $validated) {
            $slug = $this->makeUniqueSlug($validated['slug'] ?? null, $validated['name']);

            $product = Product::create([
                'category_id' => $validated['category_id'] ?? null,
                'name' => $validated['name'],
                'slug' => $slug,
                'description' => $validated['description'] ?? null,
                'status' => $validated['status'],
                'track_inventory' => (bool) ($validated['track_inventory'] ?? true),
                'seo_title' => $validated['seo_title'] ?? null,
                'seo_description' => $validated['seo_description'] ?? null,
            ]);

            $tenantId = (string) tenant('id');

            foreach ($validated['variants'] as $idx => $variantData) {
                $variant = ProductVariant::create([
                    'product_id' => $product->id,
                    'title' => $variantData['title'] ?: 'افتراضي',
                    'sku' => $variantData['sku'],
                    'options' => $variantData['options'] ?? null,
                    'price' => $variantData['price'],
                    'compare_at_price' => $variantData['compare_at_price'] ?? null,
                    'stock' => (int) $variantData['stock'],
                    'low_stock_threshold' => (int) ($variantData['low_stock_threshold'] ?? 5),
                    'is_default' => $idx === 0,
                ]);

                StockMovement::create([
                    'product_variant_id' => $variant->id,
                    'user_id' => $request->user()?->id,
                    'quantity_change' => $variant->stock,
                    'stock_after' => $variant->stock,
                    'reason' => 'initial',
                    'note' => 'رصيد افتتاحي عند إنشاء المنتج',
                ]);

                if ($product->track_inventory && $variant->stock <= $variant->low_stock_threshold) {
                    LowStockDetected::dispatch(
                        $tenantId,
                        $product->id,
                        $product->name,
                        $variant->id,
                        $variant->sku,
                        $variant->stock,
                        $variant->low_stock_threshold,
                    );
                }
            }

            $this->syncImages($request, $product, $validated['image_urls'] ?? []);
        });

        return redirect()
            ->route('tenant.products.index')
            ->with('success', 'تم إضافة المنتج بنجاح.');
    }

    public function edit(Product $product): InertiaResponse
    {
        $product->load(['variants', 'images']);

        return Inertia::render('Tenant/Dashboard/Products/Form', [
            'product' => $product,
            'categories' => Category::query()->orderBy('name')->get(['id', 'name', 'parent_id']),
            'canCreateMore' => true,
            'planLimit' => tenant()->maxProducts(),
        ]);
    }

    public function update(Request $request, Product $product, InventoryService $inventory): RedirectResponse
    {
        $validated = $this->validateProduct($request, $product);

        DB::transaction(function () use ($request, $product, $validated, $inventory) {
            $slug = $this->makeUniqueSlug($validated['slug'] ?? $product->slug, $validated['name'], $product->id);

            $product->update([
                'category_id' => $validated['category_id'] ?? null,
                'name' => $validated['name'],
                'slug' => $slug,
                'description' => $validated['description'] ?? null,
                'status' => $validated['status'],
                'track_inventory' => (bool) ($validated['track_inventory'] ?? true),
                'seo_title' => $validated['seo_title'] ?? null,
                'seo_description' => $validated['seo_description'] ?? null,
            ]);

            $existingVariants = $product->variants()->get()->keyBy('id');
            $keptIds = [];
            $tenantId = (string) tenant('id');

            foreach ($validated['variants'] as $idx => $variantData) {
                $variantId = isset($variantData['id']) ? (int) $variantData['id'] : null;

                if ($variantId && $existingVariants->has($variantId)) {
                    /** @var ProductVariant $variant */
                    $variant = $existingVariants->get($variantId);
                    $oldPrice = (string) $variant->price;
                    $newPrice = number_format((float) $variantData['price'], 2, '.', '');
                    $oldStock = (int) $variant->stock;
                    $newStock = (int) $variantData['stock'];

                    $variant->update([
                        'title' => $variantData['title'] ?: 'افتراضي',
                        'sku' => $variantData['sku'],
                        'options' => $variantData['options'] ?? null,
                        'price' => $variantData['price'],
                        'compare_at_price' => $variantData['compare_at_price'] ?? null,
                        'low_stock_threshold' => (int) ($variantData['low_stock_threshold'] ?? 5),
                        'is_default' => $idx === 0,
                    ]);

                    if ($oldPrice !== $newPrice) {
                        PriceChanged::dispatch(
                            $tenantId,
                            $product->id,
                            $variant->id,
                            $oldPrice,
                            $newPrice,
                        );
                    }

                    if ($oldStock !== $newStock) {
                        $inventory->setStock(
                            $variant,
                            $newStock,
                            'manual_adjustment',
                            $request->user()?->id,
                            'تعديل من نموذج المنتج',
                        );
                    }

                    $keptIds[] = $variant->id;
                } else {
                    $created = ProductVariant::create([
                        'product_id' => $product->id,
                        'title' => $variantData['title'] ?: 'افتراضي',
                        'sku' => $variantData['sku'],
                        'options' => $variantData['options'] ?? null,
                        'price' => $variantData['price'],
                        'compare_at_price' => $variantData['compare_at_price'] ?? null,
                        'stock' => (int) $variantData['stock'],
                        'low_stock_threshold' => (int) ($variantData['low_stock_threshold'] ?? 5),
                        'is_default' => $idx === 0,
                    ]);

                    StockMovement::create([
                        'product_variant_id' => $created->id,
                        'user_id' => $request->user()?->id,
                        'quantity_change' => $created->stock,
                        'stock_after' => $created->stock,
                        'reason' => 'initial',
                        'note' => 'متغير جديد',
                    ]);

                    $keptIds[] = $created->id;
                }
            }

            $product->variants()->whereNotIn('id', $keptIds)->delete();

            if (array_key_exists('image_urls', $validated) || $request->hasFile('uploaded_images')) {
                $this->syncImages($request, $product, $validated['image_urls'] ?? [], replaceExistingUrls: true);
            }
        });

        return redirect()
            ->route('tenant.products.index')
            ->with('success', 'تم تحديث المنتج بنجاح.');
    }

    public function adjustStock(Request $request, ProductVariant $variant, InventoryService $inventory): RedirectResponse
    {
        $validated = $request->validate([
            'stock' => ['required', 'integer', 'min:0'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $inventory->setStock(
            $variant,
            (int) $validated['stock'],
            'manual_adjustment',
            $request->user()?->id,
            $validated['note'] ?? 'تعديل سريع للمخزون',
        );

        return back()->with('success', "تم تحديث مخزون {$variant->sku} بنجاح.");
    }

    public function destroy(Product $product): RedirectResponse
    {
        $product->update(['status' => 'archived']);

        return back()->with('success', 'تمت أرشفة المنتج.');
    }

    private function canCreateMoreProducts(Tenant $tenant): bool
    {
        $max = $tenant->maxProducts();

        if ($max === null) {
            return true;
        }

        return Product::query()->count() < $max;
    }

    private function validateProduct(Request $request, ?Product $product = null): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:180'],
            'slug' => [
                'nullable',
                'string',
                'max:200',
                Rule::unique('products', 'slug')->ignore($product?->id),
            ],
            'category_id' => ['nullable', 'exists:categories,id'],
            'description' => ['nullable', 'string', 'max:5000'],
            'status' => ['required', Rule::in(['draft', 'active', 'archived'])],
            'track_inventory' => ['boolean'],
            'seo_title' => ['nullable', 'string', 'max:190'],
            'seo_description' => ['nullable', 'string', 'max:500'],
            'variants' => ['required', 'array', 'min:1'],
            'variants.*.id' => ['nullable', 'integer'],
            'variants.*.title' => ['required', 'string', 'max:120'],
            'variants.*.sku' => ['required', 'string', 'max:80', 'distinct'],
            'variants.*.options' => ['nullable', 'array'],
            'variants.*.price' => ['required', 'numeric', 'min:0'],
            'variants.*.compare_at_price' => ['nullable', 'numeric', 'min:0'],
            'variants.*.stock' => ['required', 'integer', 'min:0'],
            'variants.*.low_stock_threshold' => ['nullable', 'integer', 'min:0'],
            'image_urls' => ['nullable', 'array', 'max:'.self::MAX_IMAGES],
            // A full link, or the storage path of an image uploaded earlier.
            'image_urls.*' => ['nullable', 'string', 'max:500', 'regex:/^(https?:\/\/\S+|[\w\-\/.]+)$/'],
            'uploaded_images' => ['nullable', 'array', 'max:'.self::MAX_IMAGES],
            'uploaded_images.*' => ['file', 'mimes:jpg,jpeg,png,webp,gif,avif', 'max:'.self::MAX_IMAGE_KB],
        ];

        $validated = $request->validate($rules, [
            'image_urls.max' => 'الحد الأقصى '.self::MAX_IMAGES.' صور للمنتج.',
            'image_urls.*.max' => 'رابط الصورة طويل جدًا (الحد الأقصى 500 حرف).',
            'image_urls.*.regex' => 'رابط الصورة غير صالح، يجب أن يبدأ بـ https:// أو http://.',
            'uploaded_images.max' => 'الحد الأقصى '.self::MAX_IMAGES.' صور للمنتج.',
            'uploaded_images.*.file' => 'تعذر رفع هذه الصورة، الملف غير صالح.',
            'uploaded_images.*.uploaded' => 'فشل رفع هذه الصورة، ربما حجمها أكبر من المسموح على الخادم.',
            'uploaded_images.*.mimes' => 'صيغة الصورة غير مدعومة. المسموح: JPG وPNG وWEBP وGIF وAVIF.',
            'uploaded_images.*.max' => 'حجم الصورة أكبر من الحد المسموح ('.(self::MAX_IMAGE_KB / 1024).' ميجابايت).',
        ]);

        $totalImages = count(array_filter($validated['image_urls'] ?? []))
            + count($request->file('uploaded_images') ?? []);

        if ($totalImages > self::MAX_IMAGES) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'uploaded_images' => 'الحد الأقصى '.self::MAX_IMAGES.' صور للمنتج (الروابط + المرفوعة).',
            ]);
        }

        foreach ($validated['variants'] as $index => $variantInput) {
            $ignoreVariantId = $variantInput['id'] ?? null;
            $skuExists = ProductVariant::query()
                ->where('sku', $variantInput['sku'])
                ->when($ignoreVariantId, fn ($q) => $q->where('id', '!=', $ignoreVariantId))
                ->exists();

            if ($skuExists) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    "variants.{$index}.sku" => "رمز SKU ({$variantInput['sku']}) مستخدم بالفعل.",
                ]);
            }
        }

        return $validated;
    }

    private function syncImages(
        Request $request,
        Product $product,
        array $imageUrls,
        bool $replaceExistingUrls = false,
    ): void {
        if ($replaceExistingUrls) {
            $product->images()->delete();
        }

        $order = 0;

        foreach (array_filter($imageUrls) as $url) {
            ProductImage::create([
                'product_id' => $product->id,
                'path' => trim($url),
                'alt_text' => $product->name,
                'sort_order' => $order,
                'is_primary' => $order === 0,
            ]);
            $order++;
        }

        if ($request->hasFile('uploaded_images')) {
            foreach ($request->file('uploaded_images') as $file) {
                $storedPath = $file->store('products', 'public');
                ProductImage::create([
                    'product_id' => $product->id,
                    'path' => $storedPath,
                    'alt_text' => $product->name,
                    'sort_order' => $order,
                    'is_primary' => $order === 0 && $product->images()->where('is_primary', true)->doesntExist(),
                ]);
                $order++;
            }
        }
    }

    private function makeUniqueSlug(?string $customSlug, string $name, ?int $ignoreId = null): string
    {
        return Product::uniqueSlug($customSlug, $name, $ignoreId);
    }
}
