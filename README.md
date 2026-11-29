# Nereye? — Kuzey Kıbrıs Rastgele Keşif Rehberi

**Nereye?**, Kuzey Kıbrıs’taki kafe, bar ve restoranları **moduna, bütçene, şehrine ve konumuna** göre öneren, tamamen **PHP** ile yazılmış bir web uygulamasıdır. Tek düğmeyle tek bir mekan seçebilir ya da varış saatleri hesaplanmış, uygun olduğunda 2–3 duraklı bir **gün planı** oluşturabilirsin.

Sıradan bir “rastgele mekan” uygulamasından ayrıldığı yerler:

- **Moda göre seçim:** Kategori değil, ruh hali (Sakin, Romantik, Canlı, Lezzet, Macera, Serinle).
- **Yakınımdaki:** Tarayıcı konum izni verilirse yalnızca **15 km** içindeki mekanlar gelir; konum sunucuda saklanmaz ve paylaşılan plan linkine yazılmaz.
- **Kişi başı tahmini harcama:** Kartta ve gün planında “~₺750 / kişi” gibi dürüst bir bütçe fikri verir.
- **Akıllı açık/kapalı bilgisi:** “Şimdi açık”, “Kapanmak üzere”, “35 dk sonra açılıyor” — kapalı kapıya göndermez.
- **“Neden bu?” şeffaflığı:** Seçilen mekanın aktif filtrelerle neden eşleştiğini kısa etiketlerle gösterir.
- **Varış saatli gün planı:** Duraklar, oraya gerçekten vardığın saatte açık olacak şekilde seçilir; plan “17:40 → 21:12” gibi bir zaman aralığı ve mesafe tahmini verir.
- **Tek linkle paylaşım:** Plan `?plan=3,7,12&start=19:30&mood=romantik` biçiminde paylaşılır; açan kişide aynı rota, başlık ve saatler yüklenir, tek tıkla takvime eklenir.

Panelden mekan ekleyebilir, fotoğraf yükleyebilir, harita ve iletişim bilgilerini düzenleyebilir, mod ve çalışma saatlerini tanımlayabilir, mekanları yayından kaldırabilir veya silebilirsin.

> **Teknoloji özeti:** PHP 8.1+ · SQLite (PDO) · sunucu taraflı HTML · saf CSS · vanilla JavaScript. Composer, Node.js, derleme adımı veya harici çatı **yoktur**.

---

## İçindekiler

1. [Özellikler](#özellikler)
2. [Hızlı kurulum](#hızlı-kurulum)
3. [Varsayılan yönetici hesabı](#varsayılan-yönetici-hesabı)
4. [Kullanım](#kullanım)
5. [Klasör ve dosya haritası](#klasör-ve-dosya-haritası)
6. [Rastgele seçim algoritması](#rastgele-seçim-algoritması)
7. [Mod, bütçe ve gün planı](#mod-bütçe-ve-gün-planı)
8. [Ayarları özelleştirme](#ayarları-özelleştirme)
9. [Veritabanı komutları](#veritabanı-komutları)
10. [Güvenlik notları](#güvenlik-notları)
11. [Canlıya alma (deployment)](#canlıya-alma-deployment)
12. [Sorun giderme](#sorun-giderme)
13. [Tasarım ve kod yaklaşımı](#tasarım-ve-kod-yaklaşımı)

---

## Özellikler

### Ziyaretçi tarafı

- **Şehir filtresi:** Lefkoşa, Girne, Gazimağusa, İskele, Güzelyurt, Lefke.
- **Kategori filtresi:** Kafe ☕, Bar 🍸, Yemek 🍽️, Macera 🧭, Serinle 🌊.
- **Mod filtresi:** Sakin 🌿, Romantik 🌅, Canlı 🎶, Lezzet 🍴, Macera 🧭, Serinle 🌊. Mod seçimi kategori ve şehirle birlikte çalışır.
- **Bütçe filtresi:** “En fazla ₺ / ₺₺ / ₺₺₺” mantığıyla çalışır.
- **“Yakınımdaki” filtresi:** Konum izniyle 15 km yarıçapındaki mekanları getirir; yakın olanlar seçimde hafifçe öne çıkar.
- **“Şimdi açık” filtresi:** Yalnızca o anda gerçekten açık mekanları getirir.
- **Adil rastgele seçim:** Az önerilen mekanlar daha sık, çok önerilenler daha seyrek çıkar.
- **Slot/reel animasyonu:** Seçim yapılırken isimler hızlıca döner, sonuç yumuşak bir animasyonla açılır. Sekme arka plandaysa animasyon atlanır; arayüz kilitlenmez.
- **Sonuç kartı:** Fotoğraf (yoksa emoji + renkli arka plan), açıklama, fiyat seviyesi, şehir, kategori, adres, mod etiketleri ve çalışma saati; konum verildiyse **mesafe**, biliniyorsa **kişi başı tahmini harcama**.
- **Akıllı açık durumu:** `Şimdi açık` / `Kapanmak üzere` / `Şu an kapalı` / `Saat bilgisi yok`; kapanışa kaç dakika kaldığı gösterilir.
- **“Neden bu?” satırı:** Seçimin aktif filtrelere neden uyduğunu açıklar (ör. “Sakin moduna uygun”, “Bütçene uygun”, “Şu an açık”).
- **Gün planı:** Uygun olduğunda 2–3 duraklı rota; kafe → yemek → bar akışı, saat 20:00–04:00 arasında yemek → bar → kafe olur. Dar filtrede tek durak döner ve arayüz bunu açıklar.
  - Her durak için **tahmini varış saati** ve kalma süresi hesaplanır.
  - Duraklar, varış anında planlanan kalma süresi + 15 dk daha açık kalacak şekilde seçilir.
  - Plan başlığı moda göre editoryal olur: “Sakin bir gün”, “Romantik bir akşam”…
  - **Başlangıç saati:** “Şimdi” veya önümüzdeki saatlerden biri seçilebilir; seçim değişince plan aynı filtrelerle yeniden kurulur.
  - Toplam mesafe, yol süresi, **kişi başı tahmini harcama** ve planın bitiş saati gösterilir; Google Maps rota linki üretilir.
  - Plan `?plan=id,id,id&start=19:30&mood=romantik` bağlantısıyla paylaşılır; açan kişide aynı başlık, saatler ve mod yüklenir.
  - **Takvime ekle** planı `.ics` dosyası olarak indirir; telefonun takviminde etkinlik olarak açılır.
- **Aksiyonlar:**
  - “Gidiyorum” — mekanın sayaçını artırır (oturum başına hız sınırlı).
  - “Favorilere ekle” — `localStorage` ile tarayıcıda saklanır, hesap gerekmez.
  - “Paylaş” — Web Share API varsa paylaşır, yoksa bağlantıyı panoya kopyalar.
  - “Haritada aç” — Google Maps bağlantısı üretir.
- **Favori çekmecesi:** Kaydedilen mekanları listeler, haritada açar veya listeden çıkarır. Plan ve favoriler aynı çekmece dilini kullanır.
- **Klavye kısayolu:** Boşluk tuşu zarı atar (form alanlarında değilken).
- **Tema:** Karanlık / aydınlık tema; tercih `localStorage`’da tutulur.
- **Konfetı efekti:** Hareket azaltma tercihine (`prefers-reduced-motion`) saygı duyar.
- **Mobil uyumlu:** Telefon, tablet ve masaüstünde çalışır; mod ızgarası mobilde iki sütuna düşer.

### Yönetim paneli

- **Giriş / çıkış:** Güvenli oturum, CSRF koruması, hatalı deneme sınırı (10 dakikada 5 deneme).
- **Panel (dashboard):** Toplam/yayındaki mekan sayısı, gösterim ve “Gidiyorum” istatistikleri, son eklenenler, kategori dağılımı.
- **Mekan yönetimi:**
  - Ekleme, düzenleme, silme.
  - Arama, şehir/kategori/durum filtresi, sıralama ve sayfalama.
  - Listeden sayfa yenilemeden **yayında / öne çıkan** anahtarları.
- **Mekan alanları:** Ad, açıklama, kategori, şehir, adres, fiyat seviyesi, enlem/boylam, Google Maps linki, Instagram, telefon, emoji, fotoğraf, **modlar**, **açılış/kapanış saati**, öne çıkan / gizli hazine / yayında durumları.
- **Fotoğraf yükleme:**
  - Sürükle-bırak veya dosya seç.
  - Gerçek MIME kontrolü (`finfo`), `getimagesize` doğrulaması.
  - Rastgele dosya adı, boyut limiti.
  - GD varsa otomatik küçültme (en uzun kenar 1600 px).
  - Dış URL ile fotoğraf kullanma veya mevcut fotoğrafı kaldırma.
- **Profil:** Kullanıcı bilgileri ve şifre değiştirme.
- **Bildirimler:** İşlem sonuçları toast ve uyarı kutularıyla gösterilir.
- **Mobil menü:** 1024 px altında açılır/kapanır sidebar.
- **Tema desteği:** Panel de aydınlık/karanlık temayı destekler.

---

## Hızlı kurulum

### Gereksinimler

| Gereksinim | Not |
|---|---|
| PHP **8.1 veya üzeri** | 8.3 ile test edilmiştir. |
| `pdo_sqlite` | Veritabanı için zorunlu. |
| `mbstring` | Türkçe karakterli metin işlemleri için. |
| `fileinfo` | Yüklenen dosyanın gerçek türünü kontrol eder. |
| `gd` | Fotoğraf küçültme için önerilir (yoksa yükleme yine çalışır). |
| Yazma izni | `storage/` ve `public/uploads/` klasörlerine. |

Kurulum adımları:

```bash
# 1) Proje klasörüne gir
cd nereye-iskelet

# 2) Veritabanını oluştur (şema + örnek mekanlar + admin hesabı)
php database/migrate.php --fresh

# 3) Geliştirme sunucusunu başlat
php -S localhost:8000 -t public
```

Tarayıcıda **http://localhost:8000** adresini aç.

> `--fresh` mevcut veritabanını siler. İlk kurulumda kullan; var olan veriyi korumak için sadece `php database/migrate.php` çalıştır.

Kurulum aslında ilk sayfa isteğinde de otomatik yapılır: `storage/app.db` yoksa şema kurulur, örnek veriler bir kez eklenir ve admin hesabı açılır. Yine de terminalden çalıştırmak hataları daha erken görmeni sağlar.

> **Windows'ta tek tık:** Proje kökündeki **`kur.bat`** dosyasına çift tıkla. Betik PHP 8.1+ ve zorunlu eklentileri (`pdo_sqlite`, `mbstring`, `fileinfo`) kontrol eder, `storage/` ve `public/uploads/` klasörlerini hazırlar, `php database/migrate.php` ile veritabanını kurar/günceller ve istersen `http://localhost:8000` adresinde geliştirme sunucusunu açar. **Mevcut veritabanını silmez; `--fresh` kullanmaz.** Verileri sıfırlamak istersen bunu elle ve bilinçli olarak ayrı bir komutla yapmalısın.

### Klasör izinleri (Linux/macOS)

```bash
chmod -R 775 storage public/uploads
```

Sunucu kullanıcısı (ör. `www-data`) bu klasörlere yazabilmelidir.

---

## Varsayılan yönetici hesabı

| Alan | Değer |
|---|---|
| Panel adresi | `http://localhost:8000/admin/` |
| Kullanıcı adı | `admin` |
| Şifre | `admin123` |

> **Önemli:** Giriş yaptıktan sonra **Profil & şifre** sayfasından şifreyi hemen değiştir. Varsayılan şifre yalnızca ilk kurulum içindir.

Yeni bir yönetici eklemek veya şifre sıfırlamak için:

```bash
php database/create_admin.php kullanici_adi yeni_sifre
```

---

## Kullanım

### Ziyaretçi akışı

1. Bir **mod** seç (istersen boş bırak) — “Sakin”, “Romantik”, “Canlı”…
2. İsteğe bağlı olarak şehir, kategori, bütçe, **“Yakınımdaki”** ve **“Şimdi açık”** filtresini aç.
3. **Zarı at** düğmesine bas.
4. Çıkan kartı incele:
   - Üstteki rozet mekanın **şu an açık olup olmadığını** söyler.
   - Konum izni verdiysen **mesafe** (“Yakınında · 3,4 km”), her durumda **kişi başı tahmini harcama** görünür.
   - Mod etiketleri ve **“Neden bu?”** satırı seçimin gerekçesini gösterir.
   - **Gidiyorum** → sayaç artar.
   - **Kalp** → tarayıcıdaki favorilere ekler.
   - **Paylaş** → bağlantıyı paylaşır.
   - **Haritada aç** → konumu Google Maps’te açar.
5. **Gün planı** düğmesiyle uygun olduğunda 2–3 duraklı rota kur:
   - Plan başlığı moduna göre gelir.
   - **Başlangıç** açılır listesinden “Şimdi” veya ileri bir saat seç; plan anında yeniden kurulur.
   - Her durakta varış saati, kalma süresi, açık/kapalı durumu ve **kişi başı tahmini harcama** görünür.
   - Plan özetinde toplam kişi başı harcama (“~₺1.320 / kişi”) yazar.
   - Kapanmaya az kaldıysa sarı uyarı çıkar.
   - **Haritada aç** tüm durakları rota olarak açar; **Paylaş** plan linkini (saatiyle birlikte) kopyalar.
   - **Takvime ekle** planı `.ics` olarak indirir; duraklar varış saatleriyle takvim etkinliğine yazılır.
   - **Yenile** aynı filtrelerle ve aynı başlangıç saatiyle yeni bir rota kurar.

Filtreler ve plan adres çubuğuna yazılır:

```text
/?mood=sakin&city=Girne&budget=2&open=1      → filtrelenmiş keşif
/?near=1&lat=35.3414&lng=33.3199&radius=15   → yalnızca yakınımdaki mekanlar
/?plan=3,7,12&start=19:30&mood=romantik      → saatli, modlu paylaşılan gün planı
```

Konum parametreleri yalnızca o anki filtre içindir; paylaşılan plan linkine
konum eklenmez. Sunucu, `near=1` gelse bile geçerli `lat`/`lng` yoksa filtreyi
kapalı kabul eder.

### Yönetim akışı

1. `/admin/` adresinden giriş yap.
2. **Mekanlar** sayfasında ara, filtrele veya yeni mekan ekle.
3. Mekan formunda:
   - Zorunlu alanlar: ad, kategori, şehir, açıklama (10–800 karakter).
   - **Modlar:** En az bir mod seç (Sakin, Romantik, Canlı, Lezzet, Macera, Serinle). Boş bırakılırsa mekan yalnızca kategori/şehir filtreleriyle çıkar.
   - **Çalışma saatleri:** `09:00` – `23:30` biçiminde. Kapanış açılıştan küçükse gece yarısını aştığı kabul edilir (`18:00` – `02:00`). Açılış = kapanış ise 24 saat açık sayılır. Boş bırakılırsa “saat bilgisi yok” gösterilir.
   - Fotoğraf yükle veya dış URL gir.
   - Harita linki boşsa koordinatlar; o da boşsa “mekan adı + şehir” araması kullanılır.
   - **Yayında** kapalıysa mekan rastgele seçimde çıkmaz.
4. Listede anahtarlarla yayın/öne çıkarma durumunu anında değiştir.
5. Silme işlemi onay ister ve varsa yüklenmiş fotoğrafı da temizler.

### Öne çıkan ve gizli hazine

- **Öne çıkan:** Seçilme ağırlığı **1.75×** artar.
- **Gizli hazine:** Ağırlık **0.7×** olur; kartta özel rozet görünür. Editörün “az bilinen ama iyi” seçkisi için idealdir.

---

## Klasör ve dosya haritası

```text
nereye-iskelet/
├── app/                        PHP sınıfları ve uygulama çekirdeği
│   ├── config.php              Tek ayar dosyası (şehirler, kategoriler, modlar, bütçe, limitler)
│   ├── bootstrap.php           Her istekte çalışan açılış + açık/kapalı ve saat yardımcıları
│   ├── Database.php            PDO/SQLite bağlantısı, pragma ayarları
│   ├── Installer.php           Otomatik şema + örnek veri + varsayılan admin
│   ├── PlaceRepository.php     Tüm SQL sorguları (mekan, filtre, istatistik)
│   ├── PlaceService.php        Seçim algoritması, mod/bütçe, gün planı ve rota hesabı
│   └── Admin/
│       ├── Auth.php            Giriş, oturum, hatalı deneme sayacı
│       ├── Csrf.php            CSRF token üretimi ve doğrulaması
│       ├── AdminRepository.php Panel sorguları (liste, istatistik, güncelleme)
│       ├── PlaceValidator.php  Form doğrulama ve temizleme
│       ├── ImageUploader.php   Güvenli fotoğraf yükleme / silme / küçültme
│       └── StatsService.php    Dashboard istatistikleri
│
├── database/
│   ├── schema.sql              SQLite tabloları ve indeksler
│   ├── seed.php                ~20 örnek KKTC mekanı
│   ├── migrate.php             Kurulum / sıfırlama betiği (CLI)
│   └── create_admin.php        Yeni yönetici oluşturma (CLI)
│
├── public/                     Web kökü — sadece bu klasör dışarı açılmalı
│   ├── index.php               Ana sayfa controller’ı
│   ├── api/
│   │   ├── random.php          Rastgele seçim, aday sayımı, gün planı ve “Gidiyorum” JSON API’si
│   │   └── plan-ics.php        Gün planını takvime eklenebilir .ics dosyası olarak indirir
│   ├── admin/
│   │   ├── _init.php           Admin ortak ön hazırlığı (guard, view, defaults)
│   │   ├── login.php           Giriş işlemi
│   │   ├── logout.php          Çıkış
│   │   ├── index.php           Dashboard
│   │   ├── places.php          Mekan listesi + filtreler
│   │   ├── place-form.php      Ekle/düzenle formu
│   │   ├── place-save.php      Form kaydetme (POST)
│   │   ├── place-delete.php    Silme (POST)
│   │   ├── place-toggle.php    Switch’ler için JSON uç noktası
│   │   └── profile.php         Profil ve şifre değiştirme
│   ├── assets/
│   │   ├── css/
│   │   │   ├── main.css        Renk değişkenleri, tipografi, genel düzen, hero ve konsol
│   │   │   ├── background.css  Kontur çizgileri ve düşük güneş arka planı
│   │   │   ├── button.css      Düğme, mod düğmesi ve rozet stilleri
│   │   │   ├── card.css        Sonuç bileti, gün planı çekmecesi, favoriler, sahne
│   │   │   └── admin.css       Tüm yönetim paneli tasarımı
│   │   ├── js/
│   │   │   ├── api.js          Fetch sarmalayıcı + CSRF başlığı + count/plan sözleşmesi
│   │   │   ├── reel.js         Slot animasyonu (arka planda güvenli şekilde biter)
│   │   │   ├── card.js         Kart çizimi, açık durumu, mod etiketleri, “Neden bu?”
│   │   │   ├── main.js         Filtre durumu, seçim, gün planı, çekmeceler
│   │   │   └── admin.js        Panel etkileşimleri (menü, switch, yükleme…)
│   │   └── ...
│   └── uploads/                Yüklenen fotoğraflar
│       └── .htaccess           PHP çalıştırmayı engelleyen güvenlik kuralları
│
├── storage/
│   └── app.db                  SQLite veritabanı (kurulumda oluşur)
│
├── views/
│   ├── layout.php              Ziyaretçi sayfalarının ortak iskeleti
│   ├── home.php                Ana sayfa
│   ├── partials/
│   │   ├── background.php      Dekoratif arka plan
│   │   └── icons.php           SVG sembol kütüphanesi
│   └── admin/
│       ├── layout.php          Panel iskeleti (sidebar + topbar)
│       ├── partials/sidebar.php
│       ├── login.php
│       ├── dashboard.php
│       ├── places-list.php
│       ├── place-form.php
│       └── profile.php
│
├── README.md
└── .gitignore
```

### Katmanların sorumluluğu

- **Controller** (`public/*.php`): isteği okur, doğrular, servisi çağırır, view’e veri verir. HTML üretmez.
- **Service** (`PlaceService.php`): iş kuralı ve algoritma.
- **Repository** (`PlaceRepository.php`, `AdminRepository.php`): yalnızca SQL.
- **View** (`views/*.php`): yalnızca sunum. Tüm çıktılar `e()` ile kaçırılır.
- **Assets:** Statik CSS/JS. Derleme yoktur; tarayıcı doğrudan yükler.

---

## Rastgele seçim algoritması

Saf `random_int()` adil değildir: aynı mekan arka arkaya gelebilir. Bu projede her adaya bir **ağırlık** verilir ve rulet çarkı yöntemiyle seçim yapılır.

### 1. Aday havuzu

SQL tarafında yalnızca şu kayıtlar alınır:

- `is_active = 1`
- Şehir filtresi varsa `city = :city`
- Kategori filtresi varsa `category = :category`
- Mod filtresi varsa `moods` alanında o mod geçmeli (`LIKE` ile güvenli biçimde)
- Bütçe filtresi varsa `price_level <= :budget`
- “Şimdi açık” açıksa mekanın o an açık olması gerekir (PHP tarafında saat hesabı)
- Son gösterilen ID’ler `NOT IN (...)` ile hariç tutulur.

### 2. Ağırlık hesabı

```text
ağırlık = 1 / (1 + gösterim_sayısı ^ 1.35)
```

- Hiç gösterilmemiş mekan → `1.0`
- 1 kez gösterilmiş → `≈ 0.5`
- 10 kez gösterilmiş → `≈ 0.09`

Yani az gösterilen mekan belirgin şekilde avantajlıdır; fark her gösterimde biraz azalır.

Ek çarpanlar:

- **Öne çıkan:** `× 1.75`
- **Gizli hazine:** `× 0.7`
- **Rastgelelik:** `× (0.85 … 1.15)` — aynı istatistikteki mekanlar arasında da çeşitlilik sağlar.

### 3. Rulet çarkı

Tüm ağırlıklar toplanır. `0` ile toplam arasında rastgele bir nokta seçilir; hangi dilime düşerse o mekan kazanır. Bu yöntem, ağırlıkların oranını tam olarak korur.

### 4. Tekrar göstermeme

Frontend son 25 ID’yi `exclude` parametresiyle gönderir. Havuzdaki tüm adaylar tükenirse:

1. Hariç tutma listesi sıfırlanır,
2. Aynı filtrede baştan seçim yapılır,
3. İstemciye `reset: true` döner ve arayüz “Havuzun tamamını gördün, baştan başlıyoruz.” bildirimi gösterir.

Böylece buton hiçbir zaman boş dönmez.

### 5. Sayaç güncellemesi

Seçilen mekanın `shown_count` değeri artırılır. Bir sonraki seçimde ağırlığı otomatik olarak düşer. “Gidiyorum” tıklaması ayrı bir `go_count` sayacını artırır; bu sayaç seçim olasılığını etkilemez, yalnızca ilgi göstergesidir.

> İlgili kod: `app/PlaceService.php` → `pick()`.

---

## Mod, bütçe ve gün planı

### Modlar nerede tanımlı?

`app/config.php` içindeki `moods` dizisi hem filtre düğmelerini hem mekan formundaki seçenekleri hem de plan başlıklarını üretir:

```php
'sakin' => [
    'label' => 'Sakin',
    'emoji' => '🌿',
    'color' => '#4f9d8a',
    'desc'  => 'Kalabalıktan uzak, yavaş bir gün',
    'plan'  => 'Sakin bir gün', // gün planı başlığı
],
```

Veritabanında modlar virgülle ayrılmış slug metni olarak tutulur: `sakin,romantik`. Formdan gelen değerler yalnızca `moods` listesindeki slug’larla eşleşiyorsa kaydedilir.

### Açık/kapalı hesabı

- `opens_at` ve `closes_at` alanları `HH:MM` biçimindedir.
- Kapanış açılıştan küçükse gece yarısını aştığı kabul edilir: `18:00` – `02:00`.
- Açılış = kapanış ise 24 saat açık sayılır.
- Saat girilmemişse arayüz “Saat bilgisi yok” der; yanlış bilgi vermez.
- Son 45 dakikada durum **“Kapanmak üzere”** olur ve kalan dakika gösterilir.

İlgili yardımcılar: `place_open_info()`, `place_is_open()`, `place_fits_at()`, `place_clock()`, `place_spend()` — hepsi `app/bootstrap.php` içinde.

### Yakınımdaki ve harcama

- Tarayıcı konumu yalnızca kullanıcı **“Yakınımdaki”** düğmesine bastığında istenir.
- İzin verilirse adaylar kuş uçuşu mesafeye göre `radius` (varsayılan 15 km) içine indirilir; koordinatı olmayan mekanlar elenir.
- Seçim ağırlığına yakınlık çarpanı eklenir: merkeze çok yakın mekan ~1.9x, yarıçap sınırındaki ~1.0x. Adalet algoritması korunur.
- Konum URL’ye `near=1&lat=..&lng=..&radius=..` olarak yazılır; paylaşılan plan linkine **eklenmez**.
- Kişi başı harcama `config('spend')` matrisinden gelir: kategori (kafe/yemek/bar) × `price_level` (1–3). Bilinmeyen kategori/seviyede `null` döner ve arayüz tutar göstermez.
- Plan toplamı, durakların bilinen tahminleri toplanarak `spend_per_person` alanına yazılır; kesin hesap değildir.

### Gün planı nasıl kurulur?

1. Filtrelere uyan aday havuzu alınır.
2. Başlangıç saati belirlenir: seçilen saat (`start=19:30`) veya “şimdi”ye en yakın 10 dakikalık dilim.
3. Plan, **plan saatinde** açık olan mekanlardan kurulur; “şu an açık” değil. Örn. 17:00’de 21:00 planı istenirse 20:00’de kapanan kafeler aday olmaz. Hiçbir aday uymuyorsa plan boş döner; kapalı mekan önerilmez.
4. Saate göre akış sırası belirlenir:
   - 04:00–19:59: **kafe → yemek → bar**
   - 20:00–03:59: **yemek → bar → kafe**
5. **Çapa bölgesi:** İlk durak, 45 km çevresinde en çok mekan bulunan bölgeden seçilir. Sonraki duraklar bu bölgeye 45 km’den uzaksa atlanır; böylece rota ada çapında dağılmaz.
6. Her durak için bir önceki duraktan **yol süresi** (kuş uçuşu × 1.3, ortalama 32 km/s + 4 dk pay) hesaplanır.
7. Aday, varış anında **planlanan kalma süresi + 15 dakika** daha açık kalıyorsa havuza girer (`place_fits_at`). Böylece planda “kapanmak üzere” uyarısıyla karşılaşmazsın.
8. Kategoriye göre tahmini kalma süresi eklenir: kafe 45, yemek 75, bar 60, macera 90, serinle 60 dk.
9. Filtre çok darsa plan tek durakta kalmasın diye en yakın **ve hâlâ açık** mekan eklenir. Bu saatte uygun ikinci durak yoksa plan dürüstçe tek durak döner; arayüz bunu açıklar.
10. Çıktı: başlık, kategori özeti, varış/ayrılış saatleri, toplam km, toplam yol süresi, başlangıç ve bitiş saati, Google Maps rota linki, saatli paylaşım linki.

Uygun aday bulunamazsa plan boş dönmez; ama kapanmış bir mekanı “doldurma” için rotaya eklemez.

### API uç noktaları

`public/api/random.php`:

| İstek | Cevap |
|---|---|
| `GET /api/random.php?mood=sakin&budget=2&open=1` | Tek mekan (`place`, `pool`, `reset`) |
| `GET /api/random.php?near=1&lat=35.3414&lng=33.3199&radius=15` | Yalnızca 15 km içindeki mekanlar; karta `distance_km` ve `spend` eklenir |
| `GET /api/random.php?action=count&mood=sakin` | `{ ok, pool }` — filtreye uyan aday sayısı |
| `GET /api/random.php?action=plan&mood=romantik` | Filtrelerden gün planı ("şimdi"den başlar) |
| `GET /api/random.php?action=plan&mood=romantik&start=19:30` | Planı seçilen saatten başlatır |
| `GET /api/random.php?action=plan&ids=3,7,12&start=19:30&mood=romantik` | Paylaşılan planı aynı başlık ve saatlerle yeniden yükler |

`public/api/plan-ics.php`:

| İstek | Cevap |
|---|---|
| `GET /api/plan-ics.php?ids=3,7,12&start=19:30&mood=romantik` | `text/calendar` — planı takvim etkinliği olarak indirir |

İndirilen dosyada başlangıç/bitiş saati, her durağın varış–ayrılış saati, adres ve harita linki bulunur. Plan gece yarısını aşarsa bitiş ertesi güne taşınır.

Plan cevabındaki her durakta `arrive_at`, `leave_at`, `stay_min`, `timing` (`ok` / `tight`), `timing_note`, `open_state`, `open_label`, `step_label`, `spend` ve (konum verildiyse) `distance_km` alanları bulunur. Planın tamamında `spend_per_person` kişi başı toplam tahmini verir.

> İlgili kod: `PlaceService::plan()`, `planPayload()`, `pickTimed()`, `routeLegs()`.

---

## Ayarları özelleştirme

Neredeyse tüm kişiselleştirme **`app/config.php`** dosyasındadır.

### Yeni şehir eklemek

```php
'cities' => [
    'Lefkoşa',
    'Girne',
    'Gazimağusa',
    'İskele',
    'Güzelyurt',
    'Lefke',
    'Yeni Şehir', // ← ekle
],
```

Filtre düğmeleri, admin seçenekleri ve doğrulama otomatik güncellenir.

### Yeni kategori eklemek

```php
'categories' => [
    // ...
    'tatli' => [
        'label' => 'Tatlı',
        'emoji' => '🍰',
        'color' => '#f472b6',
        'desc'  => 'Tatlı krizleri için',
    ],
],
```

`slug` veritabanına yazılır; `label`, `emoji` ve `color` arayüzde kullanılır. Mevcut kayıtların kategori değerini admin panelinden güncellemeyi unutma.

### Diğer ayarlar

| Anahtar | Açıklama |
|---|---|
| `app_name` | Site adı (başlık, panel, footer). |
| `tagline` | Ana sayfa sloganı. |
| `timezone` | Varsayılan `Europe/Nicosia`. |
| `debug` | Canlıda **false** yap. |
| `moods` | Mod listesi; `label`, `emoji`, `color`, `desc`, `plan` başlığı. |
| `budgets` | Bütçe etiketleri (1–3). |
| `spend` | Kategori × fiyat seviyesi için kişi başı tahmini TL; `place_spend()` kullanır. |
| `near.radius_km` | “Yakınımdaki” filtresinin varsayılan yarıçapı (15 km). |
| `limits.image_mb` | Fotoğraf boyut limiti (varsayılan 5 MB). |
| `limits.image_side` | Otomatik küçültmede en uzun kenar (1600 px). |
| `limits.exclude_max` | Tekrar göstermeme listesinin üst sınırı (30). |
| `limits.reel_names` | Animasyonda dönecek isim sayısı (24). |
| `limits.admin_page` | Panelde sayfa başına kayıt (12). |
| `login.max_attempts` | 10 dakikadaki hatalı giriş hakkı (5). |

---

## Veritabanı komutları

```bash
# Şemayı kur, eksikse örnek veriyi ekle (veriyi silmez)
php database/migrate.php

# Her şeyi sil ve sıfırdan kur (DİKKAT: tüm veriler gider)
php database/migrate.php --fresh

# Yeni yönetici ekle / aynı kullanıcı adının şifresini güncelle
php database/create_admin.php kullanici sifre
```

### Yedekleme

SQLite tek dosyadır:

```bash
cp storage/app.db storage/app-$(date +%Y%m%d).db
```

Windows PowerShell:

```powershell
Copy-Item storage\app.db "storage\app-$(Get-Date -Format yyyyMMdd).db"
```

Geri yüklemek için dosyayı `storage/app.db` olarak kopyala. Sunucu çalışırken kopyalamak yerine kısa süreliğine durdurmak daha güvenlidir.

### Şemayı elle incelemek

```bash
php -r "require 'app/bootstrap.php'; $p = Database::connection(); print_r($p->query('SELECT name, city, category, is_active FROM places')->fetchAll(PDO::FETCH_ASSOC));"
```

### Yeni sütunlar (mod ve saatler)

`places` tablosuna sonradan eklenen alanlar:

| Sütun | Tür | Not |
|---|---|---|
| `moods` | `TEXT` | Virgülle ayrılmış mod slug’ları (`sakin,romantik`). |
| `opens_at` | `TEXT` | `HH:MM`; boş olabilir. |
| `closes_at` | `TEXT` | `HH:MM`; boş olabilir, gece yarısını aşabilir. |

Eski bir veritabanını güncellemek için:

```bash
php database/migrate.php
```

Betik eksik sütunları ekler ve seed verisindeki mod/saat değerlerini boş kayıtlara tamamlar. `--fresh` ise her şeyi sıfırdan kurar.

---

## Güvenlik notları

Bu proje küçük/orta ölçekli bir site için makul varsayılanlarla gelir. Yine de canlıya almadan önce aşağıdakileri uygula.

### Uygulamada bulunan korumalar

- **SQL enjeksiyonu:** Tüm sorgular PDO prepared statement kullanır.
- **XSS:** Tüm kullanıcı çıktısı `e()` (`htmlspecialchars`) ile kaçırılır; JS tarafında `textContent` tercih edilir.
- **CSRF:** Formlarda `csrf_field()`, fetch isteklerinde `X-CSRF-Token` başlığı; `hash_equals` ile doğrulama.
- **Oturum:** `HttpOnly`, `SameSite=Lax`, HTTPS’te `Secure` çerez.
- **Brute-force:** 10 dakikada 5 hatalı girişten sonra kilit.
- **Dosya yükleme:**
  - `finfo` ile gerçek MIME kontrolü,
  - `getimagesize` doğrulaması,
  - rastgele dosya adı,
  - boyut limiti,
  - `uploads/.htaccess` ile PHP çalıştırmanın kapatılması.
- **Yol aşımı (path traversal):** Silme işlemi yalnızca `realpath` ile `uploads/` içinde kalan dosyalara dokunur.
- **Hız sınırı:** “Gidiyorum” için oturum başına dakikada 30 istek.
- **Yetki:** Tüm admin dosyaları `admin_guard()` ile korunur; oturum yoksa girişe yönlendirir.
- **Gizli dosyalar:** `storage/` web kökünün dışındadır; `public/` dışına erişim verilmemelidir.

### Canlıda mutlaka yap

1. `app/config.php` içinde `'debug' => false`.
2. Varsayılan `admin123` şifresini değiştir.
3. HTTPS kullan (çerez `Secure` otomatik devreye girer).
4. Web sunucusunun document root’unu **`public/`** yap; proje kökünü açma.
5. `storage/` ve `public/uploads/` dışındaki klasörlere web erişimini kapat.
6. Düzenli `storage/app.db` yedeği al.
7. Mümkünse admin panelini IP kısıtlaması veya HTTP Basic Auth ile ayrıca koru.

---

## Canlıya alma (deployment)

### Apache

Document root `public/` olacak şekilde yapılandır:

```apache
<VirtualHost *:443>
    ServerName nereye.example.com
    DocumentRoot /var/www/nereye/public

    <Directory /var/www/nereye/public>
        AllowOverride All
        Require all granted
        Options -Indexes
    </Directory>

    # Uygulama çekirdeğine ve veritabanına erişimi kapat
    <Directory /var/www/nereye/app>
        Require all denied
    </Directory>
    <Directory /var/www/nereye/storage>
        Require all denied
    </Directory>

    ErrorLog ${APACHE_LOG_DIR}/nereye-error.log
    CustomLog ${APACHE_LOG_DIR}/nereye-access.log combined
</VirtualHost>
```

`public/uploads/.htaccess` Apache’de otomatik devreye girer ve PHP çalıştırmayı engeller.

### Nginx + PHP-FPM

```nginx
server {
    listen 443 ssl;
    server_name nereye.example.com;
    root /var/www/nereye/public;
    index index.php;

    # Yüklenen dosyalarda PHP çalıştırma
    location ^~ /uploads/ {
        location ~ \.php$ { return 403; }
        try_files $uri =404;
    }

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
    }

    # Gizli dosyalar
    location ~ /\.(?!well-known) { deny all; }
}
```

> Nginx `.htaccess` okumaz. Yukarıdaki `location ^~ /uploads/` bloğu bu yüzden önemlidir.

### İzinler

```bash
sudo chown -R www-data:www-data storage public/uploads
sudo chmod -R 775 storage public/uploads
```

### PHP ayarları

`php.ini` içinde önerilenler:

```ini
upload_max_filesize = 8M
post_max_size = 10M
expose_php = Off
display_errors = Off
log_errors = On
```

`upload_max_filesize`, `config.php` içindeki `limits.image_mb` değerinden büyük olmalıdır.

---

## Sorun giderme

| Belirti | Olası neden / çözüm |
|---|---|
| “Veritabanı oluşturulamadı” | `storage/` yazılabilir değil. İzinleri kontrol et. |
| Sayfa boş / 500 | `debug` açıkken hata mesajına bak; PHP sürümünün 8.1+ olduğundan emin ol. |
| `could not find driver` | `pdo_sqlite` eklentisi kapalı. `php -m` ile kontrol et. |
| Fotoğraf yüklenmiyor | `public/uploads/` izinleri, `upload_max_filesize`, dosya boyutu ve MIME türü. |
| Fotoğraf küçültülmüyor | `gd` eklentisi yok. Yükleme yine çalışır, yalnızca boyutlandırma atlanır. |
| Admin sayfası girişe atıyor | Oturum çerezi engelleniyor olabilir; alan adı ve HTTPS ayarlarını kontrol et. |
| Giriş “çok fazla deneme” diyor | 10 dakika bekle veya oturumu temizle. Geliştirmede `storage` dışında oturum dosyaları kullanılıyorsa PHP oturum dizinini temizle. |
| Rastgele seçim boş dönüyor | Seçili filtrede aktif mekan yok. Admin panelinden mekan ekle veya filtreyi değiştir. |
| “Şans makinesi dönüyor…”da kalıyor | Eski `reel.js` sürümünde arka plan sekmesinde `requestAnimationFrame` duruyordu. Güncel sürüm zaman aşımıyla kendini kapatır; dosyanın cache’lenmediğinden emin ol (`?v=` cache busting). |
| Gün planı 1 durakta kalıyor | Filtre çok dar veya tüm adaylar varış saatinde kapanmış olabilir. Modu/filreyi gevşet veya farklı saatte dene. |
| Plan saatleri geçmiş görünüyor | “Şimdi” seçiliyse plan o an başlar; ileri bir **Başlangıç** saati seç veya planı yenile. |
| Plan paylaşım linki boş açılıyor | Mekanlar silinmiş olabilir. `?plan=` yalnızca hâlâ yayında olan mekanları yükler. |
| Görseller görünmüyor | Seed’deki dış Unsplash URL’leri internet gerektirir; kart emoji/renkli arka plana düşer. |
| `.htaccess` etkisiz | Nginx kullanıyorsun; yukarıdaki Nginx bloğunu uygula. |

### Hızlı sağlık kontrolü

```bash
php -v
php -m | findstr /I "pdo_sqlite mbstring fileinfo gd"   # Windows
php -m | grep -Ei 'pdo_sqlite|mbstring|fileinfo|gd'      # Linux/macOS
php -l public/index.php
```

Tüm PHP dosyalarını sözdizimi açısından kontrol etmek için:

```bash
# Linux/macOS
find . -name "*.php" -not -path "./vendor/*" -print0 | xargs -0 -n1 php -l

# Windows PowerShell
Get-ChildItem -Recurse -Filter *.php | ForEach-Object { php -l $_.FullName }
```

---

## Tasarım ve kod yaklaşımı

- **Editoryal kimlik:** “Kireç taşı + deniz” paleti, Fraunces başlık serifi + DM Sans gövde, pusula/rota motifi. Arayüz jenerik 3B kartlar ve mor gradyanlar yerine basılı bilet/afiş hissi verir; bu dil kolayca kopyalanamaz.
- **Sadelik:** Ana ekranda yalnızca karar vermeye yarayan öğeler var: mod seçimi, dört filtre, zar ve sonuç bileti. Tanıtım kartları, algoritma panelleri ve gereksiz CTA’lar kaldırıldı.
- **Sunucu taraflı render:** İlk yükleme hızlıdır, SEO ve JavaScript kapalıyken bile temel içerik çalışır.
- **Framework yok:** Küçük bir proje için gereksiz bağımlılık ve bakım yükü oluşturmamak adına saf PHP tercih edildi.
- **Katmanlı yapı:** Controller → Service → Repository → View. SQL yalnızca repository’de, iş kuralı yalnızca service’te.
- **Tek ayar dosyası:** Şehir/kategori/mod/limit değişiklikleri `app/config.php` üzerinden yapılır.
- **Türkçe yorumlar:** Her dosyanın başında ne işe yaradığını anlatan blok yorum; kritik satırlarda kısa açıklamalar bulunur.
- **Erişilebilirlik:** Anlamlı `aria-label`, `aria-pressed`, `aria-live`, klavye ile kullanılabilir düğmeler, `prefers-reduced-motion` desteği.
- **Performans:** Tek SVG sprite (ikon başına istek yok), `loading="lazy"` görseller, cache-busting’li statik dosyalar, indeksli SQLite sorguları.
- **Bağımlılık yok:** CDN yalnızca isteğe bağlı Google Fonts’tur; font yüklenmezse sistem yazı tipine düşer.

### Geliştirme ipuçları

- Yeni bir sayfa eklerken `bootstrap.php`’yi dahil et, veriyi controller’da hazırla, `view()` ile bas.
- Yeni bir SQL sorgusu gerekiyorsa `PlaceRepository` veya `AdminRepository` içine ekle; controller’a SQL yazma.
- Yeni bir admin formu eklerken `csrf_field()` kullanmayı ve `PlaceValidator` benzeri doğrulamayı unutma.
- CSS değişkenleri `main.css` içindeki `:root` ve `html[data-theme='light']` bloklarında tanımlıdır; yeni renkleri oradan türet.
- JavaScript’te kullanıcı verisini `innerHTML` ile birleştirme; `textContent` kullan veya `escapeHtml()` benzeri bir yardımcıdan geçir.

---

## Lisans

Bu proje kişisel/ticari kullanım için serbesttir. Örnek mekan fotoğrafları Unsplash üzerinden dış bağlantı olarak kullanılır; canlıya alırken kendi fotoğraflarını yükleyerek değiştirmen önerilir.
