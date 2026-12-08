# Ay Parçası — cPanel'e Git ile yükleme

Bu belge siteyi Turhost/cPanel'e **Git Version Control** ile çıkarmayı anlatır.
Bir kez kurulur; sonrasında her yayın "Deploy HEAD Commit" düğmesine basmaktan ibarettir.

Yükleme öncesi kapatılması gereken içerik eksikleri için sonundaki
[Canlıya çıkmadan önce](#canlıya-çıkmadan-önce) bölümüne bakın.

---

## 0. Neyin nerede durduğu

Bu pakette alan adının kök dizini değiştirilemiyor: her şey `public_html`
içinde olmak zorunda. Yerleşim buna göre kuruldu.

```
/home/aypa8479/
├── repositories/
│   └── ayparcasi/            ← cPanel'in klonladığı depo (deploy buradan çalışır)
└── public_html/              ← alan adının kök dizini
    ├── index.php             ← deploy/cpanel/index.php'nin kopyası
    ├── .htaccess             ← Laravel'in yönlendirme kuralları
    ├── build/ img/ css/ js/ fonts/ favicon.ico ...   ← public/ içeriği
    ├── storage → ayparcasi_app/storage/app/public    ← sembolik bağ
    └── ayparcasi_app/        ← uygulamanın tamamı
        ├── .htaccess         ← KLASÖRÜ WEB'E KAPATIR (aşağıyı okuyun)
        ├── .env              ← elle oluşturulur, git'e girmez
        ├── storage/          ← yüklenen görseller, günlükler (deploy dokunmaz)
        └── app/ config/ routes/ vendor/ public/ ...
```

> ### ⚠ Bunu atlarsanız site sızdırır
>
> `ayparcasi_app/` klasörü `public_html` içinde olduğu için tarayıcıdan
> erişilebilir bir adrestedir. İçindeki `.htaccess` klasörü tamamen kapatır;
> o dosya olmazsa **`.env` dosyanız — veritabanı parolanız, e-posta parolanız,
> `APP_KEY` — düz metin olarak indirilebilir.**
>
> Deploy her seferinde bu dosyayı yeniden koyar (`.cpanel.yml`, 2. adım).
> **Kurulumdan sonra bir kez elle doğrulayın**, 403 dönmeli:
>
> ```bash
> curl -I https://ALANADI/ayparcasi_app/.env
> ```
>
> 200 dönerse siteyi hemen kapatın (Ayarlar → Yapım aşamasında), sunucunun
> `.htaccess` dosyalarını okuduğundan emin olun, sonra `APP_KEY` ile bütün
> parolaları değiştirin.

Uygulamanın kendi `public/` dizini de `ayparcasi_app` altında duruyor;
silmeyin — Vite varlık listesi (`build/manifest.json`) oradan okunuyor.

## 1. Depo

Depo hazır ve **public** (nedeni 2-B'de):

```
https://github.com/ahmeterhancy-cpu/ayparcasi
```

Varsayılan dal `main`. `vendor/` ve `node_modules/` depoya girmez;
`public/build` **bilerek girer** (sunucuda node yok).
Ön yüzü her değiştirişinizde:

```bash
npm run build
git add public/build && git commit -m "chore: varlıkları derle"
```

## 2. cPanel tarafı

### 2-A. Veritabanı

cPanel → **MySQL® Veritabanları**:

1. Veritabanı oluştur: `kullanici_ayparcasi`
2. Kullanıcı oluştur, güçlü bir parola ver
3. Kullanıcıyı veritabanına ekle, **ALL PRIVILEGES** seç

### 2-B. Depoyu klonla

Depo **public**. cPanel adres içinde parola kabul etmiyor ("The clone URL
cannot include a password") ve bu hesapta *SSH Access* olmadığı için deploy
key de üretilemiyor — private depoyu klonlamanın yolu kalmamıştı. Bu yüzden
depo herkese açık.

cPanel → **Git Version Control** → *Create*:

- **Clone a Repository**: açık
- **Clone URL**: `https://github.com/ahmeterhancy-cpu/ayparcasi.git`
- **Repository Path**: `repositories/ayparcasi`
- **Repository Name**: `ayparcasi`

Önceki denemelerden kalan bir `repositories/ayparcasi` klasörü varsa önce
silin — cPanel dolu bir dizine klonlamaz.

> **Depo açık olduğu için:** kaynak koda hiçbir parola, anahtar ya da
> müşteri verisi girmemeli. `.env` zaten `.gitignore`'da ve geçmişte de hiç
> commit'lenmedi (doğrulandı). Seeder'daki demo parolaları da kaldırıldı.
>
> Ama **git geçmişi de okunabilir**: eski commit'lerde geçen `ayparcasi2026`
> artık yanmış sayılır, canlıda kullanmayın. Yereldeki kurulum için zararsız
> (yalnız 127.0.0.1'den erişiliyor).

### 2-C. `.cpanel.yml` dosyasını kendi hesabınıza göre düzeltin

Depodaki `.cpanel.yml` içinde üç satır var:

```yaml
- export WEBROOT=/home/aypa8479/public_html
- export APPPATH=/home/aypa8479/public_html/ayparcasi_app
- export PHPBIN=/opt/cpanel/ea-php83/root/usr/bin/php
```

Kullanıcı adı (`aypa8479`) doğrulandı, o satırlar hazır. Kontrol etmeniz
gereken tek satır **`PHPBIN`**: cPanel → *MultiPHP Manager*'da alan adı için
hangi sürüm seçiliyse ikilisi o olmalı. PHP 8.4 seçiliyse `ea-php83` yerine
`ea-php84` yazın. **Proje PHP 8.3 ve üstünü ister** — seçili sürüm 8.2 ya da
altındaysa önce MultiPHP'den yükseltin, yoksa composer kurulumu reddeder.

Düzeltmeyi yerelde yapıp `git push` edin; sunucuda dosya düzenlemeyin,
sonraki deploy üzerine yazar.

### 2-D. İlk deploy

**Klonlamak dosyaları `public_html`'e koymaz.** Klon yalnız
`repositories/ayparcasi` altına iner; taşıma işini deploy yapar.

Git Version Control → deponun satırındaki **Manage** → *Pull or Deploy*
sekmesi → **Deploy HEAD Commit**.

Deploy bitince `public_html` içinde şunlar olmalı: `index.php`, `.htaccess`,
`build/`, `img/`, `storage` (bağ) ve `ayparcasi_app/` klasörü.

İlk deploy `.env` olmadığı için `artisan` adımlarını atlayacak — normal,
3. bölümde `.env`'i oluşturup deploy'u tekrarlıyoruz.

**Deploy düğmesi görünmüyorsa** depoda `.cpanel.yml` görünmüyor demektir:
klonlanan dalın `main` olduğundan emin olun (*Manage* → *Basic Information*).

**Günlük:** deploy çıktısı aynı ekranda görünür; ayrıca
`/home/aypa8479/.cpanel/logs/` altına yazılır. Görevler `=== 1/7 ... ===`
diye numaralı, nerede durduğu oradan okunur.

### 2-E. vendor/ neden depoda

Bu sunucuda **composer yok** ve SSH de olmadığı için kurulamıyor. O yüzden
`vendor/` dizini depoya alındı; deploy onu olduğu gibi kopyalıyor.

`.gitignore` içinde `/vendor` satırı **duruyor** — dizin `git add -f` ile
zorla eklendi. Bunun faydası: yerelde `composer install` çalıştırıp
geliştirme paketlerini geri aldığınızda o dosyalar yok sayılıyor, depoya
sızmıyor.

### vendor'ın altı oynak dosyası

`vendor/composer/` altındaki şu altı dosya dev ve üretim kurulumunda farklıdır:
`autoload_classmap.php`, `autoload_files.php`, `autoload_psr4.php`,
`autoload_static.php`, `installed.json`, `installed.php`.

Yerelde `composer install` çalıştırdığınızda bunlar dev sürümüne dönüyor ve
her seferinde "değişmiş" görünüyordu. Bu yüzden **skip-worktree** ile
işaretlendiler: depoda üretim sürümü duruyor, yereldeki dev sürümü git
tarafından yok sayılıyor.

Yeni bir makinede çalışacaksanız aynı işaretlemeyi bir kez yapın:

```bash
git update-index --skip-worktree   vendor/composer/autoload_classmap.php vendor/composer/autoload_files.php   vendor/composer/autoload_psr4.php vendor/composer/autoload_static.php   vendor/composer/installed.json vendor/composer/installed.php
```

**Bağımlılık değiştirdiğinizde** (composer.json'a paket ekleyip çıkardığınızda)
şu sırayı izleyin — işaretlemeyi geçici olarak kaldırmak şart, yoksa yeni
`vendor` depoya girmez:

```bash
composer update                                   # ya da require/remove
composer install --no-dev --optimize-autoloader   # üretim sürümü
git update-index --no-skip-worktree vendor/composer/*.php vendor/composer/installed.json
git add -f vendor && git commit -m "chore: vendor güncelle"
git push
composer install                                  # yerelde dev paketlerini geri al
git update-index --skip-worktree   vendor/composer/autoload_classmap.php vendor/composer/autoload_files.php   vendor/composer/autoload_psr4.php vendor/composer/autoload_static.php   vendor/composer/installed.json vendor/composer/installed.php
```

Son iki satırı atlarsanız testler çalışmaz (phpunit ve pint dev paketidir) ve
`git status` sürekli kirli görünür.

Hosting desteği composer kurabilirse bu yükten kurtulursunuz: `.cpanel.yml`
zaten `composer install` deniyor, bulursa onu kullanır.

## 3. Sunucuda tek seferlik ayarlar (terminal olmadan)

SSH/Terminal olmadığı için `artisan` komutlarını elle çalıştıramıyoruz.
Bunların hepsini deploy görevleri (`.cpanel.yml`) çalıştırıyor. Size kalan
tek iş `.env` dosyasını oluşturmak.

### 3-A. `.env` dosyası

cPanel → **Dosya Yöneticisi** → sağ üst *Settings* → **Show Hidden Files**
açık olsun. `public_html/ayparcasi_app/` klasörüne girin:

1. `.env.production.example` dosyasını seçin → **Copy** → adı `.env` olsun
   (ya da *+ File* ile `.env` oluşturup içeriği yapıştırın)
2. `.env` dosyasını seçip **Edit** ile açın, şunları doldurun:

```dotenv
APP_URL=https://ayparcasicicekci.com
APP_KEY=base64:BURAYA-ANAHTAR

DB_HOST=localhost
DB_DATABASE=aypa8479_ayparcasi
DB_USERNAME=aypa8479_ayparcasi
DB_PASSWORD=veritabanı-parolanız

MAIL_USERNAME=merhaba@ayparcasicicekci.com
MAIL_PASSWORD=posta-parolanız

# Yönetici hesabı ilk deploy'da bundan açılır (en az 10 karakter).
# Panele girdikten sonra bu iki satırı SİLİN.
ADMIN_NAME="Ahmet"
ADMIN_EMAIL=admin@ayparcasicicekci.com
ADMIN_PASSWORD=uzun-ve-guclu-bir-parola
```

`APP_KEY` için `php artisan key:generate` çalıştıramıyoruz; anahtar
yerelde üretilip buraya yapıştırılır. **Anahtarı sonradan değiştirmeyin** —
şifrelenmiş oturum verileri okunamaz hâle gelir.

### 3-B. Deploy'u tekrar çalıştırın

`.env` hazır olduktan sonra Git Version Control → **Deploy HEAD Commit**.
Bu turda göçler, önbellek ve yönetici hesabı oluşur.

Deploy günlüğünü aynı ekranda görebilirsiniz. Aranacaklar:

| Günlükte | Anlamı |
|---|---|
| `COMPOSER BULUNAMADI` | 2-E'ye bakın |
| `... yönetici olarak açıldı` | panel girişi hazır |
| `zaten var, dokunulmadı` | hesap önceden açılmış, sorun yok |
| `Nothing to migrate` | veritabanı güncel |

Panele girdikten sonra `.env` içindeki `ADMIN_PASSWORD` satırını silin.

### 3-C. Güvenlik kontrolü (atlamayın)

Tarayıcıda şu adresi açın:

```
https://ayparcasicicekci.com/ayparcasi_app/.env
```

**403 / Forbidden** görmelisiniz. Dosyanın içeriği görünüyorsa 0. bölümdeki
uyarıyı okuyun — parolalarınız açıkta demektir.

### 3-D. Görseller

`storage/app/public` git'te **yok**. Ürün fotoğrafları, hero görselleri ve
tanıtım videosu ayrıca taşınır: cPanel → **Dosya Yöneticisi** →
`public_html/ayparcasi_app/storage/app/public/` altına yükleyin
(klasörü yoksa oluşturun). Toplu iş için yerelde zip'leyip yükleyip
Dosya Yöneticisi'nin *Extract* düğmesini kullanmak en hızlısı.

Sembolik bağı deploy kurduğu için dosyalar `/storage/...` adresinden görünür.

### 3-E. İzinler

Dosya Yöneticisi → klasörü seç → **Permissions**:
`ayparcasi_app/storage` ve `ayparcasi_app/bootstrap/cache` → **775**
(*Recurse into subdirectories* işaretli).

## 4. Zamanlanmış görev — şimdilik gerek yok

Projede zamanlanmış iş (`routes/console.php` boş) ve kuyruğa atılan iş
(`ShouldQueue` kullanan sınıf yok) **bulunmuyor**. Sipariş e-postaları
istek sırasında doğrudan gönderiliyor. Yani şu an cron kurmanıza gerek yok.

İleride zamanlanmış bir iş eklenirse (örneğin özel gün hatırlatması)
cPanel → **Cron Jobs** → dakikada bir:

```
* * * * * /opt/cpanel/ea-php83/root/usr/bin/php /home/aypa8479/public_html/ayparcasi_app/artisan schedule:run >> /dev/null 2>&1
```

> **E-posta uyarısı:** gönderim eşzamanlı olduğu için SMTP yavaşlarsa
> sipariş tamamlama ekranı da bekler. cPanel'in kendi posta sunucusu
> genelde hızlıdır; sipariş sonrası gecikme fark ederseniz e-postaları
> kuyruğa almak gerekir.

## 5. Sonraki yayınlar

```bash
npm run build                    # ön yüz değiştiyse
git add -A && git commit -m "..."
git push
```

Sonra cPanel → Git Version Control → **Deploy HEAD Commit**. Hepsi bu.

`.cpanel.yml` göç, önbellek ve Filament optimizasyonunu kendi çalıştırır.
`.env` ile `storage/` dizinine **dokunmaz**.

---

## Canlıya çıkmadan önce

Kod hazır; kapatılması gereken içerik eksikleri:

1. **Teslimat ücretleri** — 7 bölgenin hepsi placeholder (100 TL / 2.000 TL,
   Girne 150/2.500). Panel → Teslimat → Bölgeler.
2. **Tiko kimlik bilgileri** + evrakla alan adı doğrulaması. Gelene kadar
   `TIKO_ENABLED=false` bırakın; havale ve kapıda ödeme çalışır.
3. **E-posta kutusu** — `merhaba@ayparcasicicekci.com` gerçekten açılmalı,
   sipariş bildirimleri oraya gidiyor. Çalışma saatleri ve kapı numarası da eksik.
4. **Gerçek ürün fotoğrafları** ve dükkânın kendi tanıtım videosu.

## Sorun çıkarsa

| Belirti | Sebep |
|---|---|
| **`.env` tarayıcıdan iniyor** | `ayparcasi_app/.htaccess` yok ya da sunucu okumuyor → 0. bölüm |
| 500, boş sayfa | `.env` yok ya da `APP_KEY` boş → `php artisan key:generate` |
| Stiller gelmiyor | `public/build` commit'lenmemiş → `npm run build` + commit |
| Görseller kırık | `public_html/storage` bağı yok ya da dosyalar yüklenmemiş (3-B) |
| Ana sayfa açılıyor, alt sayfalar 404 | `public_html/.htaccess` kopyalanmamış ya da `mod_rewrite` kapalı |
| Hosting'in karşılama sayfası çıkıyor | `public_html/index.html` duruyor; Apache onu `index.php`'den önce servis ediyor → Dosya Yöneticisi'nden silin |
| `public_html` boş kaldı | Yalnız klonlandı, **Deploy HEAD Commit** çalıştırılmadı (2-D) |
| Ayar değişikliği görünmüyor | Config önbelleği eski → `php artisan optimize:clear` |
| `Class not found` | `composer install` çalışmamış → `.cpanel.yml`'deki composer yolu |
| `Access denied ... @'127.0.0.1'` | `DB_HOST=127.0.0.1` yazılmış; cPanel yetkiyi `@localhost` verir → `DB_HOST=localhost` |
| Görseller 404, URL doğru | `public_html/storage` sembolik bağı sunucuda takip edilmiyor → gerçek klasör yapın + `FILESYSTEM_PUBLIC_ROOT` |
| `.env` değişikliği hiç okunmuyor | Config önbellekte; `env()` config dosyaları DIŞINDA null döner → değeri `config/` altına taşıyın |
| **Deploy "in progress"da kalıyor, "Last Deployed" eski commit'te donuyor** | Bir görev SIFIRDAN FARKLI çıkmıştır; cPanel deploy'u orada bırakır. `~/deploy-son.log` son hangi `--- n/6 ---` başlığında kesildiyse hata o adımdadır. **Belirti aldatıcı:** dosya kopyalama adımları geçmiş olabilir, yani site YENİ dosyalarla ESKİ önbelleği servis eder. Her görevin sonuna `|| true` koymak çözüm değil -- gerçek hatayı da gizler; önce günlüğe bakın. (12 Ağu - 8 Ara 2026 arası tüm deploy'lar `ln -s` yüzünden böyle düştü.) |
| Deploy "başarılı" ama hiçbir şey değişmiyor | `.cpanel.yml` geçersiz YAML olabilir (metinlerde `iki nokta + boşluk`); cPanel son BAŞARILI commit'i göstermeye devam eder |
| `require a PHP version >= 8.4` | `vendor` başka PHP sürümüyle kurulmuş → `composer.json` içindeki `config.platform.php` sunucununkiyle aynı olmalı |
| Panel açılmıyor | `filament:optimize` sonrası → `php artisan filament:optimize-clear` |
