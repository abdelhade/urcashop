<?php

namespace Tests\Feature;

use App\Http\Controllers\Tenant\ProductController;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use ReflectionMethod;
use Tests\TestCase;

class ProductImageValidationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('migrate', ['--path' => database_path('migrations/tenant'), '--realpath' => true]);
    }

    public function test_avif_and_other_supported_images_are_accepted(): void
    {
        $files = [
            new UploadedFile($this->fixture('a.avif', $this->avifBytes()), 'a.avif', 'image/avif', null, true),
            UploadedFile::fake()->image('b.png', 50, 50),
            UploadedFile::fake()->image('c.webp', 50, 50),
        ];

        $validated = $this->validate(['uploaded_images' => $files]);

        $this->assertCount(3, $validated['uploaded_images']);
    }

    public function test_bad_files_links_and_counts_return_specific_errors(): void
    {
        $cases = [
            'uploaded_images.0' => ['uploaded_images' => [UploadedFile::fake()->create('doc.pdf', 10, 'application/pdf')]],
            'uploaded_images.1' => ['uploaded_images' => [UploadedFile::fake()->image('ok.png'), UploadedFile::fake()->image('huge.jpg')->size(5000)]],
            'image_urls.0' => ['image_urls' => ['not a link!']],
            'image_urls' => ['image_urls' => array_fill(0, 6, 'https://example.com/a.jpg')],
        ];

        foreach ($cases as $key => $input) {
            try {
                $this->validate($input);
                $this->fail("Expected a validation error for {$key}.");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey($key, $e->errors());
                $this->assertNotEmpty($e->errors()[$key][0]);
                $this->assertStringNotContainsString('validation.', $e->errors()[$key][0]);
            }
        }
    }

    public function test_saved_paths_and_https_links_are_accepted(): void
    {
        $validated = $this->validate(['image_urls' => ['products/abc123.jpg', 'https://example.com/a.avif']]);

        $this->assertCount(2, $validated['image_urls']);
    }

    /** @param array<string, mixed> $input */
    private function validate(array $input): array
    {
        $payload = [
            'name' => 'منتج',
            'status' => 'active',
            'variants' => [['title' => 'افتراضي', 'sku' => 'SKU-'.uniqid(), 'price' => 10, 'stock' => 1]],
        ];

        $files = ['uploaded_images' => $input['uploaded_images'] ?? []];
        unset($input['uploaded_images']);

        $request = Request::create('/dashboard/products', 'POST', $payload + $input, [], array_filter($files));

        $method = new ReflectionMethod(ProductController::class, 'validateProduct');

        return $method->invoke(app(ProductController::class), $request);
    }

    private function fixture(string $name, string $bytes): string
    {
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.uniqid().$name;
        file_put_contents($path, $bytes);

        return $path;
    }

    /** A tiny valid AVIF file header (ftyp/avif) that finfo recognises as image/avif. */
    private function avifBytes(): string
    {
        return pack('N', 24).'ftypavif'.pack('N', 0).'avifmif1'.str_repeat("\0", 64);
    }
}
