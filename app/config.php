<?php
/**
 * ============================================================================
 *  app/config.php  —  UYGULAMANIN TEK AYAR DOSYASI
 * ============================================================================
 *  Burada sadece VERİ var, kod yok. Şehir/kategori listesini, uygulama adını
 *  ve yükleme limitlerini tek yerden değiştirebilirsin. Başka hiçbir dosyada
 *  sabit liste aramana gerek kalmaz.
 *
 *  Örnek kullanım (PHP içinde):  config('app_name')  veya  config('limits.image_mb')
 * ============================================================================
 */

// Dosya bir dizi DÖNDÜRÜR; bootstrap.php bunu require ile alıp config() içinde
// önbelleğe koyar. Burada çıktı basılmaz, sadece veri tanımlanır.
return [
    // Sitenin görünen adı (header, sekme başlığı, admin paneli...)
    'app_name'    => 'Nereye?',

    // Slogan / alt başlık
    'tagline'     => 'Kuzey Kıbrıs’ta bugün nereye gidelim?',

    // Yerel saat dilimi (istatistiklerin ve tarihlerin doğru görünmesi için)
    // PHP'nin date_default_timezone_set() çağrısında kullanılır.
    'timezone'    => 'Europe/Nicosia',

    // Hata detaylarını ekranda göster mi? Canlıya alırken false yap.
    // false iken hatalar yine raporlanır ama kullanıcıya gösterilmez.
    'debug'       => true,

    // ------------------------------------------------------------------
    // ŞEHİRLER: filtre butonları buradan üretilir.
    // Yeni şehir eklemek için listeye bir satır eklemen yeterli.
    // ------------------------------------------------------------------
    // Düz (anahtarsız) liste: her eleman ekranda görünen şehir adıdır.
    'cities' => [
        'Lefkoşa',
        'Girne',
        'Gazimağusa',
        'İskele',
        'Güzelyurt',
        'Lefke',
    ],

    // ------------------------------------------------------------------
    // KATEGORİLER: "slug" veritabanına yazılan değer,
    // label/emoji/color ise ekranda görünen tasarım bilgisidir.
    // Yeni kategori eklemek için buraya bir anahtar daha ekle.
    // ------------------------------------------------------------------
    // Anahtar (kafe/bar/yemek) = places.category alanındaki değer.
    'categories' => [
        'kafe' => [
            'label' => 'Kafe',        // filtre butonu ve kart üzerindeki ad
            'emoji' => '☕',           // metin yerine kullanılan simge
            'color' => '#f5a524', // amber
            'desc'  => 'Kahve, tatlı ve sakin köşeler', // kısa açıklama
        ],
        'bar' => [
            'label' => 'Bar',
            'emoji' => '🍸',
            'color' => '#a78bfa', // violet
            'desc'  => 'Akşamı uzatacak mekanlar',
        ],
        'yemek' => [
            'label' => 'Yemek',
            'emoji' => '🍽️',
            'color' => '#fb7185', // rose
            'desc'  => 'Kıbrıs mutfağı ve dünya lezzetleri',
        ],
    ],

    // ------------------------------------------------------------------
    // MODLAR: "Bugün nasıl bir gün?" sorusunun cevapları.
    // Kategori "ne yiyeyim" sorusuna, mod ise "nasıl bir gün istiyorum"
    // sorusuna cevap verir. Bu yüzden ikisi ayrı filtrelerdir.
    // Yeni bir mod eklemek için buraya bir satır ekle; admin formu ve
    // ana sayfa kendiliğinden güncellenir.
    // ------------------------------------------------------------------
    // Anahtar = places.moods alanında virgülle saklanan slug.
    // plan: gün planı başlığında kullanılan hazır ifade.
    'moods' => [
        'sakin' => [
            'label' => 'Sakin',
            'emoji' => '🌿',
            'color' => '#4f9d8a',
            'desc'  => 'Kalabalıktan uzak, yavaş bir gün',
            'plan'  => 'Sakin bir gün',
        ],
        'romantik' => [
            'label' => 'Romantik',
            'emoji' => '🌅',
            'color' => '#e07a5f',
            'desc'  => 'Manzara, mum ışığı, baş başa',
            'plan'  => 'Romantik bir akşam',
        ],
        'canli' => [
            'label' => 'Canlı',
            'emoji' => '🎶',
            'color' => '#d9a441',
            'desc'  => 'Müzik, kalabalık, hareket',
            'plan'  => 'Canlı bir gece',
        ],
        'lezzet' => [
            'label' => 'Lezzet',
            'emoji' => '🍴',
            'color' => '#c65b4a',
            'desc'  => 'İyi yemek, yerel tatlar',
            'plan'  => 'Lezzet rotası',
        ],
        'macera' => [
            'label' => 'Macera',
            'emoji' => '🧭',
            'color' => '#4f8fbf',
            'desc'  => 'Yeni bir köşe, keşif',
            'plan'  => 'Keşif rotası',
        ],
        'serin' => [
            'label' => 'Serinle',
            'emoji' => '🌊',
            'color' => '#3a9bb5',
            'desc'  => 'Deniz, sahil, açık hava',
            'plan'  => 'Sahil rotası',
        ],
    ],

    // ------------------------------------------------------------------
    // BÜTÇE: fiyat seviyesi etiketleri. Filtrede "en fazla" mantığıyla
    // çalışır; örneğin ₺₺ seçilirse 1 ve 2 seviyesindeki mekanlar gelir.
    // ------------------------------------------------------------------
    // Anahtar = places.price_level (1–3), değer = butonda görünen metin.
    'budgets' => [
        1 => '₺ · Uygun',
        2 => '₺₺ · Orta',
        3 => '₺₺₺ · Premium',
    ],

    // ------------------------------------------------------------------
    // TAHMİNİ KİŞİ BAŞI HARCAMA: fiyat seviyesine göre yaklaşık TL.
    // Amaç kesin hesap değil, "cebimde ne kadar olmalı?" fikri vermek.
    // Kategori/fiyat yoksa null döner ve arayüz tutar göstermez.
    // ------------------------------------------------------------------
    // Yapı: kategori → [fiyat seviyesi => TL]. place_spend() bu matrisi okur.
    'spend' => [
        'kafe'  => [1 => 120, 2 => 220, 3 => 350],
        'yemek' => [1 => 250, 2 => 450, 3 => 750],
        'bar'   => [1 => 200, 2 => 350, 3 => 550],
    ],

    // ------------------------------------------------------------------
    // YAKINIMDAKİ: konum izni verilirse bu yarıçaptaki mekanlar gösterilir.
    // ------------------------------------------------------------------
    // Kilometre cinsinden yarıçap; daha uzaktaki sonuçlar listelenmez.
    'near' => [
        'radius_km' => 15,
    ],

    // ------------------------------------------------------------------
    // LİMİTLER: güvenlik ve performans sınırları
    // ------------------------------------------------------------------
    'limits' => [
        'image_mb'     => 5,     // yüklenen fotoğrafın maksimum boyutu (MB)
        'image_side'   => 1600,  // fotoğrafın en uzun kenarı (piksel) - otomatik küçültülür
        'exclude_max'  => 30,    // "tekrar gösterme" listesinde tutulacak maksimum id
        'reel_names'   => 24,    // slot animasyonunda dönecek isim sayısı
        'admin_page'   => 12,    // admin listesinde sayfa başına kayıt
        'plan_stops'   => 3,     // "gün planı" en fazla kaç durak içersin
    ],

    // Giriş denemesi koruması (brute-force)
    // Aynı kullanıcı/IP için pencere içindeki hatalı deneme sayısı sınırlanır.
    'login' => [
        'max_attempts' => 5,     // 10 dakikada en fazla 5 hatalı deneme
        'window'       => 600,   // saniye (10 dakika)
    ],
];
