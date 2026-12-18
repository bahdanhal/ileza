<?php

declare(strict_types=1);

namespace App\Tests\Market;

use App\Market\Application\ProductCatalog;
use App\Market\Domain\Product;
use App\Market\Domain\ProductRepository;
use PHPUnit\Framework\TestCase;

final class ProductCatalogTest extends TestCase
{
    public function testCachesRepositoryProductsAndDerivedFamiliesForTheRequest(): void
    {
        $product = new Product(
            'test-product',
            'Test Product',
            'Test definition',
            'smartphones',
            familySlug: 'test-family',
            familyName: 'Test Family',
            image: '/images/test.jpg',
            imageCredit: 'Test Credit',
            imageSource: 'https://example.com/image',
        );
        $repository = $this->createMock(ProductRepository::class);
        $repository->expects(self::once())->method('all')->willReturn([$product]);
        $repository->expects(self::never())->method('get');

        $catalog = new ProductCatalog($repository);

        $first = $catalog->all();
        $second = $catalog->all();
        self::assertSame([$product], $first);
        self::assertSame($first, $second);
        self::assertSame($product, $catalog->get('test-product'));
        self::assertSame($catalog->families(), $catalog->families());
    }

    public function testPeugeotFamilyContainsBothEngineVariants(): void
    {
        $catalog = new ProductCatalog();
        $family = array_values(array_filter($catalog->families(), static fn ($item) => $item->slug === 'peugeot-206-cc'))[0] ?? null;

        self::assertNotNull($family);
        self::assertSame('Peugeot 206 CC', $family->name);
        self::assertCount(2, $family->configurations);
        self::assertSame('peugeot-206-cc-1-6-petrol', $family->defaultConfiguration()->slug);
    }

    public function testFindsFamilyByConfigurationSlug(): void
    {
        $catalog = new ProductCatalog();
        $family = $catalog->familyFor('iphone-13-128gb');

        self::assertNotNull($family);
        self::assertSame('iphone-13', $family->slug);
        self::assertNull($catalog->familyFor('non-existent-slug'));
    }

    public function testContainsAllIphoneGenerationsFromXTo17(): void
    {
        $catalog = new ProductCatalog();
        $expectedGenerations = [
            'iphone-x',
            'iphone-xr',
            'iphone-xs',
            'iphone-11',
            'iphone-se-2020',
            'iphone-12',
            'iphone-13',
            'iphone-se-2022',
            'iphone-14',
            'iphone-15',
            'iphone-16',
            'iphone-17',
        ];

        $familySlugs = array_map(static fn ($f) => $f->slug, $catalog->families());
        foreach ($expectedGenerations as $expected) {
            self::assertContains($expected, $familySlugs, "Expected family {$expected} to exist in catalog.");
        }
    }

    public function testIphone17ContainsCurrentStorageConfigurations(): void
    {
        $catalog = new ProductCatalog();
        $family = array_values(array_filter(
            $catalog->families(),
            static fn ($item) => $item->slug === 'iphone-17'
        ))[0] ?? null;

        self::assertNotNull($family);
        $slugs = array_map(static fn ($product) => $product->slug, $family->configurations);
        self::assertContains('iphone-17-256gb', $slugs);
        self::assertContains('iphone-17-pro-1tb', $slugs);
        self::assertContains('iphone-17-pro-max-2tb', $slugs);
    }

    public function testContainsMacbookProFamilies(): void
    {
        $catalog = new ProductCatalog();
        $familySlugs = array_map(static fn ($f) => $f->slug, $catalog->families());

        self::assertContains('macbook-pro-m1-pro', $familySlugs);
        self::assertContains('macbook-pro-m1-max', $familySlugs);
        self::assertContains('macbook-pro-m3-pro', $familySlugs);
    }

    public function testContainsRamMemoryKits(): void
    {
        $catalog = new ProductCatalog();
        $familySlugs = array_map(static fn ($f) => $f->slug, $catalog->families());

        self::assertContains('ram-ddr4-desktop', $familySlugs);
        self::assertContains('ram-ddr5-desktop', $familySlugs);
        self::assertContains('ram-ddr4-laptop', $familySlugs);
        self::assertContains('ram-ddr5-laptop', $familySlugs);
    }

    public function testListsOneGraphicsCardPerChipModelAndVram(): void
    {
        $catalog = new ProductCatalog();
        $gpus = array_values(array_filter($catalog->all(), static fn ($product): bool => $product->category === 'gpus'));
        self::assertCount(93, $gpus);
        self::assertCount(93, array_unique(array_map(static fn ($product): string => $product->slug, $gpus)));

        $product = $catalog->get('gpu-geforce-rtx-3060-ti-8gb');
        self::assertNotNull($product);
        self::assertSame('NVIDIA GeForce RTX 3060 Ti 8 GB', $product->name);
        self::assertSame('gpus', $product->category);
        self::assertSame(
            ['brand' => 'NVIDIA', 'generation' => 'GeForce RTX 30', 'model' => 'RTX 3060 Ti 8 GB', 'tier' => 'Mid-range', 'vram' => '8 GB'],
            $product->specifications
        );
        self::assertStringContainsString('any partner design', $product->definition);

        // Ti and non-Ti cards, and VRAM variants of one chip, are separate products.
        self::assertNotNull($catalog->get('gpu-geforce-rtx-3060-8gb'));
        self::assertNotNull($catalog->get('gpu-geforce-rtx-3060-12gb'));
        self::assertNotNull($catalog->get('gpu-radeon-rx-6600-xt-8gb'));
        self::assertNotNull($catalog->get('gpu-intel-arc-a770-16gb'));
        self::assertNull($catalog->get('gpu-geforce-rtx-30-mid-range-8gb'));

        $family = $catalog->familyFor('gpu-geforce-rtx-3060-ti-8gb');
        self::assertNotNull($family);
        self::assertSame('gpu-geforce-rtx-30', $family->slug);
        self::assertSame('NVIDIA GeForce RTX 30', $family->name);
        self::assertCount(12, $family->configurations);

        $familySlugs = array_map(static fn ($f) => $f->slug, $catalog->familiesForHub('gpus'));
        foreach (['gpu-geforce-gtx-10', 'gpu-geforce-rtx-50', 'gpu-radeon-rx-500', 'gpu-radeon-rx-9000', 'gpu-intel-arc-b'] as $expected) {
            self::assertContains($expected, $familySlugs);
        }
    }

    public function testFamiliesCarryTheLicenseOfTheirBundledPhoto(): void
    {
        $catalog = new ProductCatalog();
        $licenses = [];
        foreach ($catalog->families() as $family) {
            $licenses[$family->slug] = $family->imageLicense;
        }

        self::assertSame('CC BY 4.0', $licenses['gpu-geforce-rtx-30']);
        self::assertSame('CC0 1.0', $licenses['gpu-intel-arc-a']);
        self::assertSame('Public domain', $licenses['gpu-geforce-gtx-10']);
        self::assertSame('CC BY-SA 4.0', $licenses['gpu-radeon-rx-7000']);
        self::assertSame('CC BY 2.0', $licenses['iphone-12']);
        self::assertSame('CC0 1.0', $licenses['iphone-17']);
    }

    public function testResolvesGraphicsCardHubInBothLanguages(): void
    {
        $catalog = new ProductCatalog();
        // The product page resolves its hub from the category key.
        foreach (['karty-graficzne', 'graphics-cards', 'gpus'] as $slug) {
            $hub = $catalog->resolveHub($slug);
            self::assertNotNull($hub);
            self::assertSame('gpus', $hub['category']);
            self::assertSame('karty-graficzne', $hub['canonicalSlugPl']);
            self::assertSame('graphics-cards', $hub['canonicalSlugEn']);
        }
    }

    public function testAllProductsHaveValidUrlSafeSlugsAndNonEmptyImages(): void
    {
        $catalog = new ProductCatalog();
        $products = $catalog->all();
        self::assertNotEmpty($products);

        $slugs = [];
        foreach ($products as $product) {
            self::assertMatchesRegularExpression('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $product->slug);
            self::assertNotEmpty($product->name);
            self::assertNotEmpty($product->definition);
            self::assertNotContains($product->slug, $slugs, "Duplicate slug found: {$product->slug}");
            $slugs[] = $product->slug;
        }

        foreach ($catalog->families() as $family) {
            self::assertNotEmpty($family->image);
            self::assertNotEmpty($family->imageCredit);
            self::assertNotEmpty($family->imageSource);
            self::assertNotEmpty($family->defaultConfiguration()->slug);
            self::assertStringStartsNotWith('/images/market/iphone-device.svg', $family->image);
            self::assertStringStartsNotWith('/images/market/macbook-pro.svg', $family->image);
            self::assertStringStartsNotWith('/images/market/ram-module.svg', $family->image);

            $publicPath = dirname(__DIR__, 2) . '/public' . $family->image;
            self::assertFileExists($publicPath, "Image file {$family->image} for family {$family->slug} must exist in public directory.");
        }
    }
}
