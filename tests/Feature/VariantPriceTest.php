<?php

namespace Tests\Feature;

use App\Filament\Resources\Products\Pages\ListProducts;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Ürün listesindeki fiyat hücresi.
 *
 * Boy seçeneği olan üründe vitrindeki fiyat boylardan geliyor; o yüzden
 * boylar listede açık duruyor ve fiyatları yerinde düzenleniyor.
 */
class VariantPriceTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['role' => 'admin']);
    }

    private function product(array $overrides = []): Product
    {
        return Product::create(array_merge([
            'name' => 'Kırmızı Gül Buketi',
            'slug' => 'kirmizi-gul-buketi',
            'price' => 2000,
        ], $overrides));
    }

    private function variant(Product $product, string $name, float $price, array $overrides = []): ProductVariant
    {
        return $product->variants()->create(array_merge([
            'name' => $name,
            'price' => $price,
            'stock' => 5,
        ], $overrides));
    }

    private function page(): Testable
    {
        return Livewire::actingAs($this->admin())->test(ListProducts::class);
    }

    // -- görünüm ---------------------------------------------------------

    public function test_boylar_listede_acik_gelir(): void
    {
        $product = $this->product();
        $this->variant($product, 'Küçük', 1900);
        $this->variant($product, 'Büyük', 3900);

        $this->page()
            ->assertCanRenderTableColumn('price')
            ->assertSee('Küçük')
            ->assertSee('Büyük')
            // Her boyun kendi kutusu ve kendi kaydetme çağrısı olmalı
            ->assertSeeHtml("fiyatKaydet('boy', ".$product->variants->first()->id);
    }

    public function test_boyu_olmayan_urunde_tek_kutu_cikar(): void
    {
        $product = $this->product();

        $this->page()->assertSeeHtml("fiyatKaydet('urun', ".$product->id);
    }

    public function test_satista_olmayan_boy_da_duzenlenebilir(): void
    {
        $product = $this->product();
        $variant = $this->variant($product, 'Büyük', 3900, ['is_active' => false]);

        // Sezon başında fiyatı girip sonra açmak isteniyor: kutu kilitli
        // olmamalı, yalnız adından satışta olmadığı anlaşılmalı.
        $this->page()
            ->assertSeeHtml('ay-fiyat__boy--pasif')
            ->assertSeeHtml("fiyatKaydet('boy', ".$variant->id);
    }

    public function test_indirim_suresi_dolmussa_uyari_isareti_cikar(): void
    {
        // Eski fiyatı olan ve indirim penceresi KAPANMIŞ ürün: vitrin
        // artık 2600'ü gösteriyor, kutudaki 2200'ü değil. Panelde bunu
        // görmeden fiyat değiştiren kişi hiçbir şey değişmedi sanır.
        $product = $this->product(['sale_ends_at' => now()->subDay()]);
        $this->variant($product, 'Küçük', 2200, ['compare_at_price' => 2600]);

        $this->page()->assertSeeHtml('ay-fiyat__uyari');
    }

    public function test_indirim_surerken_uyari_cikmaz(): void
    {
        $product = $this->product(['sale_ends_at' => now()->addWeek()]);
        $this->variant($product, 'Küçük', 2200, ['compare_at_price' => 2600]);

        $this->page()->assertDontSeeHtml('ay-fiyat__uyari');
    }

    // -- kaydetme --------------------------------------------------------

    public function test_boy_fiyati_kaydedilir(): void
    {
        $product = $this->product();
        $variant = $this->variant($product, 'Orta', 2750);

        $this->page()->call('fiyatKaydet', 'boy', $variant->id, '3100.50');

        $this->assertSame('3100.50', $variant->refresh()->price);
    }

    public function test_urun_fiyati_kaydedilir(): void
    {
        $product = $this->product();

        $this->page()->call('fiyatKaydet', 'urun', $product->id, '2450');

        $this->assertSame('2450.00', $product->refresh()->price);
    }

    public function test_noktali_fiyat_bozulmadan_kaydedilir(): void
    {
        $product = $this->product();

        // type="number" kutusu "3700.00" gönderiyor. Binlik ayracı temizleme
        // adımı buna dokunursa 370000 olurdu — canlıda fiyatı yüz katına
        // çıkarırdı, bu yüzden ayrı test.
        $this->page()->call('fiyatKaydet', 'urun', $product->id, '3700.00');

        $this->assertSame('3700.00', $product->refresh()->price);
    }

    public function test_turkce_yazim_kabul_edilir(): void
    {
        $product = $this->product();

        $this->page()->call('fiyatKaydet', 'urun', $product->id, '2.400,50');

        $this->assertSame('2400.50', $product->refresh()->price);
    }

    // -- reddedilen girişler ---------------------------------------------

    public function test_sayi_olmayan_giris_reddedilir_ve_eski_fiyat_doner(): void
    {
        $product = $this->product(['price' => 2000]);

        $this->page()
            ->call('fiyatKaydet', 'urun', $product->id, 'bedava')
            // Dönen değer kutuya yazılıyor; eski fiyat olmalı ki ekranda
            // kaydedilmemiş bir rakam asılı kalmasın.
            ->assertReturned('2000.00');

        $this->assertSame('2000.00', $product->refresh()->price);
    }

    public function test_eksi_fiyat_reddedilir(): void
    {
        $product = $this->product();
        $variant = $this->variant($product, 'Küçük', 1900);

        $this->page()->call('fiyatKaydet', 'boy', $variant->id, '-50');

        $this->assertSame('1900.00', $variant->refresh()->price);
    }

    public function test_bos_giris_reddedilir(): void
    {
        $product = $this->product(['price' => 2000]);

        $this->page()->call('fiyatKaydet', 'urun', $product->id, '');

        $this->assertSame('2000.00', $product->refresh()->price);
    }

    public function test_olmayan_kayit_hata_vermez(): void
    {
        $this->page()
            ->call('fiyatKaydet', 'boy', 999999, '100')
            ->assertReturned('');
    }

    public function test_sifir_fiyat_kabul_edilir(): void
    {
        $product = $this->product();

        // Toplu fotoğraftan açılan taslakların fiyatı 0 ile başlıyor;
        // bilerek 0 yazmak geçerli bir hareket.
        $this->page()->call('fiyatKaydet', 'urun', $product->id, '0');

        $this->assertSame('0.00', $product->refresh()->price);
    }
}
