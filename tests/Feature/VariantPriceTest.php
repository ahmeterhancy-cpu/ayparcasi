<?php

namespace Tests\Feature;

use App\Filament\Resources\Products\Pages\ListProducts;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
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

    // -- listeden boy ekleme / duzenleme ---------------------------------

    public function test_boyu_olmayan_urune_listeden_boy_eklenir(): void
    {
        $product = $this->product(['price' => 2000]);

        $this->page()->callAction(
            TestAction::make('boylar')->table($product),
            ['variants' => [
                ['name' => 'Küçük', 'description' => '9 dal', 'price' => 1450, 'stock' => 5, 'is_active' => true, 'is_default' => false],
                ['name' => 'Büyük', 'description' => '25 dal', 'price' => 2950, 'stock' => 2, 'is_active' => true, 'is_default' => true],
            ]],
        )->assertHasNoActionErrors();

        $variants = $product->refresh()->variants;

        $this->assertCount(2, $variants);
        $this->assertSame(['Küçük', 'Büyük'], $variants->pluck('name')->all());
        $this->assertSame('1450.00', $variants[0]->price);
        $this->assertSame(5, $variants[0]->stock);
        $this->assertSame('9 dal', $variants[0]->description);

        // Sıra formdaki sıradan gelir — vitrinde boylar böyle dizilir
        $this->assertSame([0, 1], $variants->pluck('position')->all());

        // Ürün artık boylu sayılır; vitrin fiyatı en ucuz boydan gelir
        $this->assertTrue($product->has_variants);
        $this->assertSame(1450.0, $product->display_price);
    }

    public function test_eklenen_boylar_listede_gorunur(): void
    {
        $product = $this->product();

        $this->page()->callAction(
            TestAction::make('boylar')->table($product),
            ['variants' => [
                ['name' => 'Orta', 'price' => 2100, 'stock' => 3, 'is_active' => true, 'is_default' => true],
            ]],
        )->assertHasNoActionErrors();

        $variant = $product->refresh()->variants->first();

        $this->page()
            ->assertSee('Orta')
            ->assertSeeHtml("fiyatKaydet('boy', ".$variant->id);
    }

    public function test_varsayilan_isaretlenmediyse_ilk_satistaki_boy_secilir(): void
    {
        $product = $this->product();

        // Müşteri boy seçmeden sepete eklediğinde CartController varsayılanı
        // arıyor; hiçbiri işaretli değilse seçim rastgeleye kalırdı.
        $this->page()->callAction(
            TestAction::make('boylar')->table($product),
            ['variants' => [
                ['name' => 'Küçük', 'price' => 1450, 'stock' => 0, 'is_active' => false, 'is_default' => false],
                ['name' => 'Orta', 'price' => 2100, 'stock' => 3, 'is_active' => true, 'is_default' => false],
                ['name' => 'Büyük', 'price' => 2950, 'stock' => 1, 'is_active' => true, 'is_default' => false],
            ]],
        )->assertHasNoActionErrors();

        $variants = $product->refresh()->variants;

        $this->assertSame('Orta', $variants->firstWhere('is_default', true)->name);
        $this->assertSame(1, $variants->where('is_default', true)->count());
    }

    public function test_birden_fazla_varsayilan_isaretlenemez(): void
    {
        $product = $this->product();

        $this->page()->callAction(
            TestAction::make('boylar')->table($product),
            ['variants' => [
                ['name' => 'Küçük', 'price' => 1450, 'stock' => 1, 'is_active' => true, 'is_default' => true],
                ['name' => 'Büyük', 'price' => 2950, 'stock' => 1, 'is_active' => true, 'is_default' => true],
            ]],
        )->assertHasNoActionErrors();

        $variants = $product->refresh()->variants;

        $this->assertSame(1, $variants->where('is_default', true)->count());
        $this->assertSame('Küçük', $variants->firstWhere('is_default', true)->name);
    }

    public function test_mevcut_boy_yeniden_olusturulmaz_guncellenir(): void
    {
        $product = $this->product();
        $variant = $this->variant($product, 'Orta', 2100);

        $this->page()->callAction(
            TestAction::make('boylar')->table($product),
            ['variants' => [
                ['id' => $variant->id, 'name' => 'Orta boy', 'price' => 2250, 'stock' => 7, 'is_active' => true, 'is_default' => true],
            ]],
        )->assertHasNoActionErrors();

        $product->refresh();

        // Aynı satır güncellendi — yeni kayıt açılmadı
        $this->assertCount(1, $product->variants);
        $this->assertSame($variant->id, $product->variants->first()->id);
        $this->assertSame('Orta boy', $product->variants->first()->name);
        $this->assertSame('2250.00', $product->variants->first()->price);
    }

    public function test_formdan_cikarilan_boy_silinir(): void
    {
        $product = $this->product();
        $kalan = $this->variant($product, 'Küçük', 1450);
        $silinecek = $this->variant($product, 'Büyük', 2950);

        $this->page()->callAction(
            TestAction::make('boylar')->table($product),
            ['variants' => [
                ['id' => $kalan->id, 'name' => 'Küçük', 'price' => 1450, 'stock' => 1, 'is_active' => true, 'is_default' => true],
            ]],
        )->assertHasNoActionErrors();

        $this->assertCount(1, $product->refresh()->variants);
        $this->assertDatabaseMissing('product_variants', ['id' => $silinecek->id]);
    }

    public function test_tum_boylar_silinince_urun_kendi_fiyatina_doner(): void
    {
        $product = $this->product(['price' => 2000]);
        $this->variant($product, 'Küçük', 1450);

        $this->page()->callAction(
            TestAction::make('boylar')->table($product),
            ['variants' => []],
        )->assertHasNoActionErrors();

        $product->refresh();

        $this->assertCount(0, $product->variants);
        $this->assertFalse($product->has_variants);
        $this->assertSame(2000.0, $product->display_price);
    }

    public function test_adi_bos_satir_formda_reddedilir(): void
    {
        $product = $this->product();

        // Form boş adı sessizce ATMIYOR, uyarı veriyor: kullanıcı yarım
        // bıraktığı satırı görmeden kaydetti sanmasın.
        $this->page()->callAction(
            TestAction::make('boylar')->table($product),
            ['variants' => [
                ['name' => 'Küçük', 'price' => 1450, 'stock' => 1, 'is_active' => true, 'is_default' => true],
                ['name' => '', 'price' => 0, 'stock' => 0, 'is_active' => true, 'is_default' => false],
            ]],
        )->assertHasActionErrors();

        $this->assertCount(0, $product->refresh()->variants);
    }

    public function test_sync_adi_bos_satiri_atlar(): void
    {
        $product = $this->product();

        // Formun ötesinde bir güvenlik ağı: syncVariants doğrudan
        // çağrıldığında (ilişki yöneticisi, ileride içe aktarma) adsız
        // satır boy olarak kaydedilmemeli.
        $product->syncVariants([
            ['name' => 'Küçük', 'price' => 1450, 'stock' => 1, 'is_active' => true],
            ['name' => '   ', 'price' => 999, 'stock' => 0, 'is_active' => true],
        ]);

        $this->assertCount(1, $product->refresh()->variants);
        $this->assertSame('Küçük', $product->variants->first()->name);
    }

    public function test_boy_silmek_siparis_gecmisini_bozmaz(): void
    {
        $product = $this->product();
        $variant = $this->variant($product, 'Büyük', 2950);

        // order_items boyun KİMLİĞİNİ değil ADINI saklıyor; boy silinse de
        // eski sipariş hangi boyun satıldığını göstermeye devam etmeli.
        $this->page()->callAction(
            TestAction::make('boylar')->table($product),
            ['variants' => []],
        )->assertHasNoActionErrors();

        $this->assertDatabaseMissing('product_variants', ['id' => $variant->id]);
        $this->assertTrue(
            Schema::hasColumn('order_items', 'variant_name'),
            'order_items.variant_name yoksa boy silmek sipariş geçmişini bozar',
        );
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
