/**
 * ============================================================================
 *  assets/js/api.js  —  SUNUCU İLE KONUŞAN TEK KATMAN
 * ============================================================================
 *  Tüm fetch çağrıları burada toplanır. Böylece:
 *    • Adresler tek yerde durur (BASE_URL alt klasörde de çalışır)
 *    • CSRF token'ı her POST'a otomatik eklenir
 *    • Filtre adları (city, mood, budget, open, exclude) tek yerde üretilir
 *    • Hata mesajları tek biçimde ele alınır
 *
 *  Dışarıya açılanlar:
 *    NereyeAPI.pickPlace()  → rastgele mekan
 *    NereyeAPI.markGoing()  → "Gidiyorum" sayacı
 *    NereyeAPI.countPlaces()→ filtreye uyan aday sayısı
 *    NereyeAPI.createPlan() → yeni gün planı
 *    NereyeAPI.getPlan()    → paylaşılan planı yükle
 *
 *  BÖLÜM HARİTASI:
 *    • Yapılandırma .... base / CSRF token / endpoint adresi
 *    • toQuery() ....... filtre nesnesi → URLSearchParams
 *    • getJson() ....... ortak GET + hata kontrolü + JSON ayrıştırma
 *    • GET uçları ...... pickPlace / countPlaces / createPlan / getPlan
 *    • POST ucu ........ markGoing (CSRF başlığı ile)
 *    • Dışa aktarma .... window.NereyeAPI köprüsü
 * ============================================================================
 */
(function () {
    'use strict';

    // Sunucunun <body data-base="..."> değeri: alt klasör kurulumlarında
    // adreslerin doğru kökten üretilmesini sağlar (yoksa boş = kök).
    var base = document.body.dataset.base || '';
    // Sayfadaki CSRF meta etiketi; POST isteklerinde başlık olarak kullanılır.
    var csrfMeta = document.querySelector('meta[name="csrf-token"]');
    // Token bulunamazsa boş string: istek yine gider, sunucu reddederse hata döner.
    var csrf = csrfMeta ? csrfMeta.getAttribute('content') : '';
    // Tüm uçlar aynı PHP dosyasına gider; işlem "action" parametresiyle seçilir.
    var endpoint = base + '/api/random.php';

    /**
     * Filtre nesnesini sorgu parametrelerine çevirir.
     * Boş değerler gönderilmez; böylece URL kısa ve okunaklı kalır.
     */
    function toQuery(params) {
        // Parametre verilmediyse boş nesne kabul edilir.
        params = params || {};
        // Sonuç: tarayıcının otomatik kodladığı sorgu parametreleri.
        var query = new URLSearchParams();

        // Şehir, kategori, mod gibi tekil filtreler yalnızca doluysa eklenir.
        if (params.city) query.set('city', params.city);
        if (params.category) query.set('category', params.category);
        if (params.mood) query.set('mood', params.mood);
        // Bütçe ve başlangıç saati metne çevrilerek yazılır.
        if (params.budget) query.set('budget', String(params.budget));
        // "Şu an açık olanlar" bayrağı: değer varsa '1' gönderilir.
        if (params.open) query.set('open', '1');
        if (params.start) query.set('start', String(params.start));

        // Yakınımdaki: yalnızca geçerli koordinat varsa gönderilir.
        // near açık olmalı ve lat/lng null/undefined olmamalı.
        if (params.near && params.lat !== null && params.lat !== undefined
            && params.lng !== null && params.lng !== undefined) {
            query.set('near', '1');
            query.set('lat', String(params.lat));
            query.set('lng', String(params.lng));
            // Yarıçap verilmişse (km) isteğe eklenir.
            if (params.radius) query.set('radius', String(params.radius));
        }

        // Daha önce gösterilen mekanlar virgülle birleştirilip dışlanır.
        if (params.exclude && params.exclude.length) {
            query.set('exclude', params.exclude.join(','));
        }

        // Oluşan sorgu nesnesi çağırana döndürülür.
        return query;
    }

    // Ortak GET yardımcısı: isteği atar, hata varsa fırlatır, JSON döndürür.
    async function getJson(query) {
        // endpoint + "?city=..." biçiminde tam adres kurulur.
        var response = await fetch(endpoint + '?' + query.toString(), {
            // Tüm okuma uçları GET kullanır.
            method: 'GET',
            // Sunucudan JSON bekleniyor (içerik anlaşması).
            headers: { 'Accept': 'application/json' },
            // Aynı kökende çerez/oturum bilgisi gönderilir.
            credentials: 'same-origin'
        });

        // HTTP 2xx dışındaki yanıtlar hata kabul edilir.
        if (!response.ok) {
            // Durum kodu mesaja eklenir: kullanıcıya anlamlı bilgi verir.
            throw new Error('Sunucu ' + response.status + ' döndürdü.');
        }

        // Gövde JSON olarak ayrıştırılıp Promise'e aktarılır.
        return response.json();
    }

    /** GET: filtreye uygun rastgele bir mekan ister. */
    async function pickPlace(params) {
        // Filtreler sorguya çevrilir; ek "action" gerekmez (varsayılan işlem).
        return getJson(toQuery(params));
    }

    /** GET: filtreye uyan aday sayısı (havuz rozeti için). */
    async function countPlaces(params) {
        // Aynı filtreler kullanılır; yalnızca işlem türü "count" yapılır.
        var query = toQuery(params);
        query.set('action', 'count');
        return getJson(query);
    }

    /** GET: yeni bir gün planı ister. */
    async function createPlan(params) {
        // Filtreler sorguya çevrilir, işlem türü "plan" olarak işaretlenir.
        var query = toQuery(params);
        query.set('action', 'plan');
        return getJson(query);
    }

    /** GET: paylaşılan plan linkindeki id'leri (saati ve modu) yeniden yükler. */
    async function getPlan(ids, start, mood) {
        // Plan yükleme için ayrı sorgu kurulur (filtreler değil, id listesi).
        var query = new URLSearchParams();
        // İstenen işlem: plan.
        query.set('action', 'plan');
        // Mekan id'leri virgülle birleştirilir; liste yoksa boş string gider.
        query.set('ids', (ids || []).join(','));
        // Başlangıç saati verilmişse plan o saatten dizilir.
        if (start) {
            query.set('start', String(start));
        }
        // Mod (ör. "romantik") verilmişse plan bu moda göre süzülür.
        if (mood) {
            query.set('mood', String(mood));
        }
        // Hazır sorgu ortak GET yardımcısına verilir.
        return getJson(query);
    }

    /** POST: "Gidiyorum" sayacını artırır. */
    async function markGoing(id) {
        // POST gövdesi JSON olduğu için ayrı fetch yapılandırması kullanılır.
        var response = await fetch(endpoint, {
            // Sayaç artırma işlemi durum değiştirir: POST.
            method: 'POST',
            // Oturum çerezi aynı kökende gönderilir.
            credentials: 'same-origin',
            headers: {
                // Gövdenin tipi sunucuya bildirilir.
                'Content-Type': 'application/json',
                // Yanıtın JSON olduğu belirtilir.
                'Accept': 'application/json',
                // CSRF koruması: meta etiketinden okunan token başlığa konur.
                'X-CSRF-Token': csrf
            },
            // Gövde: işlem türü + mekan id'si.
            body: JSON.stringify({ action: 'go', id: id })
        });

        // Gövde JSON değilse (ör. HTML hata sayfası) uygulama çökmesin:
        // okunamayan yanıt standart bir hata nesnesine dönüştürülür.
        var data = await response.json().catch(function () {
            return { ok: false, error: 'Sunucu cevabı okunamadı.' };
        });

        // HTTP hatasında sunucunun mesajı (varsa) fırlatılır.
        if (!response.ok) {
            throw new Error(data.error || 'İşlem tamamlanamadı.');
        }

        // Başarılı yanıt (güncel sayaç değeri vb.) çağırana döndürülür.
        return data;
    }

    // Modülün genel yüzeyi: main.js yalnızca bu nesneyi kullanır.
    window.NereyeAPI = {
        // GET uçları.
        pickPlace: pickPlace,
        markGoing: markGoing,
        countPlaces: countPlaces,
        createPlan: createPlan,
        getPlan: getPlan,
        // Alt klasör tabanı; başka bağlantılar kurarken gerekebilir.
        base: base
    };
})();
