{{--
    Ürün listesindeki Fiyat hücresi.

    Boy seçeneği olan üründe ürünün kendi fiyatı kullanılmıyor — vitrinde
    fiyat boylardan geliyor. Eskiden bu hücre öyle ürünlerde kilitliydi ve
    fiyatı değiştirmek için ürünü açmak gerekiyordu. Artık boylar burada
    açık duruyor, her birinin fiyatı yerinde düzenleniyor.

    Kaydetme sunucuya bırakıldı: ListProducts::fiyatKaydet() değeri
    doğruluyor ve kabul ettiği değeri geri döndürüyor, kutu onu yazıyor.
    Böylece geçersiz bir giriş (harf, eksi) kutuda asılı kalmıyor —
    eski fiyat anında geri geliyor.

    UYARI İŞARETİ: "eski fiyat" (compare_at_price) dolu ve ürünün indirim
    penceresi kapalıysa vitrin BU kutuyu değil eski fiyatı gösteriyor
    (bkz. ProductVariant::effectivePriceFor). Yani buradaki rakam
    değiştirilse de müşteri başka bir fiyat görüyor. Sessiz kalmasın diye
    farklı olan satırlara işaret konuyor.
--}}
@php
    $record = $getRecord();
    $variants = $record->variants;
@endphp

<div class="ay-fiyat">
    @if ($variants->isEmpty())
        @php
            $vitrin = $record->effective_price;
            $sapma = abs($vitrin - (float) $record->price) >= 0.01;
        @endphp

        <div class="ay-fiyat__tek">
            <input
                type="number"
                step="0.01"
                min="0"
                inputmode="decimal"
                class="ay-fiyat__kutu"
                aria-label="Fiyat"
                value="{{ $record->price }}"
                x-data
                x-on:change="$el.value = await $wire.fiyatKaydet('urun', {{ $record->id }}, $el.value)"
            >

            @if ($sapma)
                <span class="ay-fiyat__uyari" title="İndirim penceresi kapalı — vitrinde {{ money($vitrin) }} görünüyor">!</span>
            @endif
        </div>
    @else
        @foreach ($variants as $variant)
            @php
                $vitrin = $variant->effectivePriceFor($record);
                $sapma = abs($vitrin - (float) $variant->price) >= 0.01;
            @endphp

            <label
                @class([
                    'ay-fiyat__boy',
                    'ay-fiyat__boy--pasif' => ! $variant->is_active,
                ])
                wire:key="boy-{{ $variant->id }}"
            >
                {{-- Sütun dar; uzun boy adları üç noktayla kesiliyor.
                     title her adda var ki kesilen ad fareyle okunabilsin. --}}
                <span
                    class="ay-fiyat__ad"
                    title="{{ $variant->name }}{{ $variant->is_active ? '' : ' — satışta değil' }}"
                >{{ $variant->name }}</span>

                <span class="ay-fiyat__tek">
                    <input
                        type="number"
                        step="0.01"
                        min="0"
                        inputmode="decimal"
                        class="ay-fiyat__kutu"
                        aria-label="{{ $variant->name }} fiyatı"
                        value="{{ $variant->price }}"
                        x-data
                        x-on:change="$el.value = await $wire.fiyatKaydet('boy', {{ $variant->id }}, $el.value)"
                    >

                    @if ($sapma)
                        <span class="ay-fiyat__uyari" title="İndirim penceresi kapalı — vitrinde {{ money($vitrin) }} görünüyor">!</span>
                    @endif
                </span>
            </label>
        @endforeach
    @endif
</div>
