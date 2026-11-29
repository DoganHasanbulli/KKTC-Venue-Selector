/**
 * ============================================================================
 *  assets/js/main.js  —  ANA SAYFA DAVRANIŞLARI
 * ============================================================================
 *  Görevleri:
 *    • Mod / şehir / tür / bütçe / "şimdi açık" filtrelerini yönetmek
 *    • "Rastgele Seç" akışı: API → reel animasyonu → kart → konfeti
 *    • "Gün planı" akışı: 2-3 durak üret, çekmecede göster, paylaş
 *    • Favoriler çekmecesi, "Gidiyorum", tema ve klavye kısayolu
 *
 *  Tasarım kararı: filtreler URL'e yazılır. Böylece kullanıcı sayfayı
 *  yenilediğinde veya linki paylaştığında aynı seçimler açılır.
 *
 *  Bağımlılıklar: api.js, reel.js, card.js (defer sırasıyla yüklenir)
 *
 *  BÖLÜM HARİTASI (dosya yukarıdan aşağıya bu sırayla okunur):
 *    1.  Kabuk            : IIFE, $ kısayolu, hareket tercihi, state, els
 *    2.  TOAST            : sağ altta kısa ömürlü bildirim kutuları
 *    3.  TEMA             : karanlık/aydınlık geçişi + theme-color meta
 *    4.  FİLTRELER        : çip grupları, URL senkronu, havuz rozeti
 *    5.  YAKINIMDAKİ      : konum izni, yarıçap, düğme durumu
 *    6.  RASTGELE SEÇ     : API → reel → kart → konfeti akışı
 *    7.  GÜN PLANI        : plan üretimi, özet, .ics, paylaşım
 *    8.  ÇEKMECELER       : favori + plan çekmecesi, odak ve scroll kilidi
 *    9.  GİDİYORUM        : "gidiyorum" sayacı
 *    10. PAYLAŞ           : Web Share / panoya kopyalama
 *    11. FAVORİLER        : favori listesinin çizimi
 *    12. KONFETİ          : zar sonrası parçacık animasyonu
 *    13. INIT             : olay bağlama, kısayollar, paylaşılan plan
 * ============================================================================
 */
// Tüm dosya IIFE içinde: global isim kirliliği yok, 'use strict' sessiz hataları erken yakalatır.
(function () {
    'use strict';

    // Kısa DOM yardımcısı: id ile eleman bulur, yoksa null döner.
    var $ = function (id) {
        return document.getElementById(id);
    };

    // Kullanıcı işletim sistemi düzeyinde "hareketi azalt" dediyse animasyonları sadeleştiririz.
    var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    // Uygulamanın tek doğruluk kaynağı: filtreler, ekrandaki seçim ve istek durumları.
    var state = {
        // --- Filtre değerleri (URL ile senkron tutulur) ---
        city: '',        // seçili şehir ('' = tüm şehirler)
        category: '',    // seçili tür/kategori
        mood: '',        // seçili mod (romantik, sakin vb.)
        budget: 0,       // kişi başı bütçe üst sınırı (0 = sınırsız)
        open: false,     // yalnızca "şimdi açık" olan mekanlar
        near: false,   // "Yakınımdaki" filtresi açık mı?
        lat: null,     // kullanıcının enlem/boylamı (yalnızca izin verirse)
        lng: null,
        radius: 15,    // yakınımdaki yarıçapı (km)
        nearBusy: false, // konum isteği sürüyor mu? (çift tıklama kilidi)
        history: [],   // tekrar göstermemek için son seçilen id'ler
        current: null, // ekrandaki mekan
        plan: null,    // yüklü gün planı
        planStart: '', // planın seçilen başlangıç saati ('' = şimdi)
        busy: false,     // zar atma isteği sürüyor mu?
        planBusy: false, // plan üretme isteği sürüyor mu?
        planSeq: 0     // "Temizle" / yeni istek eski cevabı geçersiz kılar
    };

    // Sık kullanılan DOM düğümleri bir kez burada toplanır; her erişimde yeniden arama yapılmaz.
    var els = {
        // --- Zar / sonuç sahnesi ---
        pickBtn: $('pickBtn'),
        pickLabel: $('pickLabel'),
        pickStatus: $('pickStatus'),
        poolPill: $('poolPill'),
        reelTrack: $('reelTrack'),
        result: $('result'),
        emptyState: $('emptyState'),
        stage: $('stage'),
        // --- Filtre çipleri ve anahtarları ---
        moodChips: $('moodChips'),
        cityChips: $('cityChips'),
        categoryChips: $('categoryChips'),
        budgetChips: $('budgetChips'),
        openToggle: $('openToggle'),
        nearToggle: $('nearToggle'),
        nearToggleText: $('nearToggleText'),
        // --- Favoriler çekmecesi ---
        favDrawer: $('favDrawer'),
        favList: $('favList'),
        favCount: $('favCount'),
        // --- Gün planı çekmecesi ---
        planDrawer: $('planDrawer'),
        planList: $('planList'),
        planEmpty: $('planEmpty'),
        planSummary: $('planSummary'),
        planSummaryTitle: $('planSummaryTitle'),
        planSummaryMeta: $('planSummaryMeta'),
        planSummaryNote: $('planSummaryNote'),
        planStart: $('planStart'),
        planActions: $('planActions'),
        planMaps: $('planMaps'),
        planIcs: $('planIcs'),
        planCount: $('planCount'),
        // --- Bildirim kabı ---
        toasts: $('toasts')
    };

    /* ------------------------------- TOAST -------------------------------- */
    // Bildirim türü → sprite ikon adı eşlemesi (#i-check, #i-alert, #i-info).
    var TOAST_ICONS = { success: 'check', error: 'alert', info: 'info' };
    // SVG elemanlarını JavaScript ile üretirken namespace zorunludur.
    var SVG_NS = 'http://www.w3.org/2000/svg';

    /**
     * Sağ altta kısa ömürlü bir bildirim gösterir.
     * message: kullanıcıya görünecek metin; type: success | error | info.
     */
    function toast(message, type) {
        // Bildirim kabı sayfada yoksa sessizce çık; ana akış bozulmasın.
        if (!els.toasts) return;

        // Tür verilmezse nötr "info" kabul edilir.
        type = type || 'info';
        // Her bildirim kendi kutusunda: üst üste binenler CSS ile alt alta dizilir.
        var box = document.createElement('div');
        box.className = 'toast toast--' + type;
        // Ekran okuyucular mesajı duyursun diye canlı bölge rolü.
        box.setAttribute('role', 'status');

        // İkon sprite'tan <use> ile referanslanır; ayrı dosya isteği doğmaz.
        var svg = document.createElementNS(SVG_NS, 'svg');
        svg.setAttribute('class', 'icon');
        svg.setAttribute('aria-hidden', 'true'); // ikon dekoratif, metin zaten okunuyor
        var use = document.createElementNS(SVG_NS, 'use');
        use.setAttribute('href', '#i-' + (TOAST_ICONS[type] || 'info')); // bilinmeyen türde info'ya düş
        svg.appendChild(use);

        // Mesaj metni textContent ile yazılır: HTML enjeksiyonuna kapalı.
        var text = document.createElement('span');
        text.textContent = message;

        box.appendChild(svg);
        box.appendChild(text);
        els.toasts.appendChild(box);

        // 3.8 sn görünür kalır; ardından 320 ms'lik çıkış animasyonuyla DOM'dan silinir.
        setTimeout(function () {
            box.classList.add('is-leaving');
            setTimeout(function () {
                box.remove();
            }, 320);
        }, 3800);
    }

    // Diğer modüller (card.js vb.) da bildirim gösterebilsin diye global API.
    window.NereyeToast = toast;

    /* ------------------------------- TEMA --------------------------------- */
    // Mobil tarayıcının adres çubuğu rengini aktif temaya göre günceller.
    function updateThemeMeta() {
        var meta = document.querySelector('meta[name="theme-color"]');
        if (meta) {
            meta.setAttribute(
                'content',
                // Aydınlık temada krem, karanlıkta derin deniz yeşili tonu.
                document.documentElement.dataset.theme === 'light' ? '#f3ecdf' : '#0a1412'
            );
        }
    }

    // Tema düğmesini bağlar ve sayfa açılışında meta rengini mevcut temaya eşitler.
    function initTheme() {
        var btn = $('themeToggle');
        if (btn) {
            btn.addEventListener('click', function () {
                var root = document.documentElement;
                // Geçerli temanın tersine geç: light ↔ dark.
                var next = root.dataset.theme === 'light' ? 'dark' : 'light';

                // Tema geçişinde tüm renkler tek karede otursun: aksi halde
                // sayfa 300 ms boyunca eski paletten yenisine sürünür.
                root.classList.add('is-theme-swap');
                root.dataset.theme = next;

                // İki rAF: tarayıcı yeni paleti bir kez boyasın, sonra geçiş sınıfı kalksın.
                window.requestAnimationFrame(function () {
                    window.requestAnimationFrame(function () {
                        root.classList.remove('is-theme-swap');
                    });
                });
                // Sekme arka plandaysa rAF çalışmaz: emniyet kemeri.
                window.setTimeout(function () {
                    root.classList.remove('is-theme-swap');
                }, 400);

                // Seçim hatırlansın; gizli modda localStorage hata verebilir, yutulur.
                try {
                    localStorage.setItem('nereye-theme', next);
                } catch (e) { /* yoksay */ }
                updateThemeMeta();
                toast(next === 'light' ? 'Aydınlık tema açık.' : 'Karanlık tema açık.', 'info');
            });
        }
        // Sayfa ilk açıldığında da meta rengi doğru olsun.
        updateThemeMeta();
    }

    /* ------------------------------ FİLTRELER ------------------------------ */
    // Verilen grupta .is-active olan çipin data-* değerini okur; seçim yoksa '' döner.
    function activeValue(group, attr) {
        var chip = group ? group.querySelector('.is-active') : null;
        return chip ? (chip.getAttribute(attr) || '') : '';
    }

    // Zar düğmesinin altındaki durum satırını yazar; isError=true ise kırmızı varyant.
    function setStatus(message, isError) {
        if (!els.pickStatus) return;
        els.pickStatus.textContent = message || ''; // null/undefined doğrudan metne dönüşmesin
        els.pickStatus.classList.toggle('is-error', Boolean(isError));
    }

    /** Sunucuya gönderilecek filtre nesnesi. */
    function filters() {
        return {
            city: state.city,         // şehir filtresi
            category: state.category, // tür/kategori filtresi
            mood: state.mood,         // mod filtresi
            budget: state.budget,     // kişi başı üst bütçe (0 = sınırsız)
            open: state.open,         // yalnızca şimdi açık olanlar
            // Konum yalnızca filtre açıkken gönderilir; kapalıyken null kalır.
            near: state.near && state.lat !== null && state.lng !== null,
            lat: state.lat,           // enlem (near kapalıysa null)
            lng: state.lng,           // boylam (near kapalıysa null)
            radius: state.radius      // km cinsinden yarıçap
        };
    }

    var poolTimer = null; // hızlı çip tıklamalarını tek isteğe indiren debounce zamanlayıcısı
    var poolSeq = 0;      // geç dönen eski cevapları elemek için istek sayacı

    /**
     * Havuz rozetini sunucudan gelen gerçek aday sayısıyla günceller.
     * Kısa bir gecikme koyuyoruz: kullanıcı art arda çip tıklarsa
     * gereksiz istek yağmuru olmasın.
     */
    function refreshPool() {
        if (!els.poolPill) return;

        // Önceki bekleyen sayımı iptal et; yalnızca son seçim sayılsın.
        clearTimeout(poolTimer);
        var seq = ++poolSeq;

        poolTimer = setTimeout(async function () {
            try {
                var data = await window.NereyeAPI.countPlaces(filters());
                // Bu cevap gelene kadar yeni bir istek atıldıysa sonucu yok say.
                if (seq !== poolSeq) return;

                els.poolPill.textContent = data.pool + ' aday';
                els.poolPill.classList.toggle('is-empty', Number(data.pool) === 0); // 0 ise soluk stil
            } catch (error) {
                // Sayaç kritik değil: hata olursa son değer ekranda kalır.
            }
        }, 230);
    }

    // Aktif filtreleri adres çubuğuna yazar (sayfa yenilenince/paylaşınca korunur).
    function updateUrl() {
        var params = new URLSearchParams(window.location.search);
        // Seçim varsa parametreyi yaz, yoksa temizle: URL her zaman gerçeği yansıtsın.
        if (state.city) params.set('city', state.city); else params.delete('city');
        if (state.category) params.set('category', state.category); else params.delete('category');
        if (state.mood) params.set('mood', state.mood); else params.delete('mood');
        if (state.budget) params.set('budget', String(state.budget)); else params.delete('budget');
        if (state.open) params.set('open', '1'); else params.delete('open');

        // Konum URL'e yazılır: sayfa yenilenince filtre aynı yerden devam eder.
        // Paylaşılan plan linkine konum eklenmez; bu, kullanıcının konutunu
        // istemeden paylaşmasını önler.
        if (state.near && state.lat !== null && state.lng !== null) {
            params.set('near', '1');
            // 5 hane yeterli: gereksiz hassasiyet URL'i şişirmesin.
            params.set('lat', String(Number(Number(state.lat).toFixed(5))));
            params.set('lng', String(Number(Number(state.lng).toFixed(5))));
            params.set('radius', String(Math.round(state.radius)));
        } else {
            params.delete('near');
            params.delete('lat');
            params.delete('lng');
            params.delete('radius');
        }

        var query = params.toString();
        // replaceState: filtre değişimi tarayıcı geçmişine yeni adım eklemez.
        window.history.replaceState(
            null,
            '',
            window.location.pathname + (query ? '?' + query : '') + window.location.hash
        );
    }

    // Grupta yalnızca tıklanan çipi aktif bırakır (tek seçim davranışı).
    function selectChip(group, chip, selector) {
        group.querySelectorAll(selector || '.chip').forEach(function (item) {
            item.classList.toggle('is-active', item === chip);
            item.setAttribute('aria-pressed', item === chip ? 'true' : 'false'); // ekran okuyucu durumu
        });
    }

    // Her filtre değişiminde ortak yapılacaklar: geçmişi sıfırla, URL'i yaz, sayacı tazele.
    function onFilterChange() {
        // Filtre değişince eski havuzun geçmişi anlamsızlaşır
        state.history = [];
        updateUrl();
        refreshPool();
        setStatus('Filtre güncellendi. Zarı atmaya hazırsın.');
    }

    /* ---------------------------- YAKINIMDAKİ ----------------------------- */
    /**
     * Düğme metnini ve aktif rengini tek yerden yönetir.
     * Yarıçapı da yazar: "Yakınımdaki · 15 km" — filtre bir sürpriz değil.
     */
    function updateNearButton() {
        if (!els.nearToggle) return;

        // Görsel + erişilebilirlik durumunu state'e göre eşitle.
        els.nearToggle.classList.toggle('is-active', state.near);
        els.nearToggle.setAttribute('aria-pressed', state.near ? 'true' : 'false');

        // Kapalıyken sadece etiket, açıkken yarıçapla birlikte yazılır.
        if (els.nearToggleText) {
            els.nearToggleText.textContent = state.near
                ? 'Yakınımdaki · ' + Math.round(state.radius) + ' km'
                : 'Yakınımdaki';
        }
    }

    // Konum isteği sürerken düğmeye yükleniyor görünümü verir ve çift tıklamayı kilitler.
    function setNearBusy(busy) {
        state.nearBusy = busy;
        if (els.nearToggle) els.nearToggle.classList.toggle('is-busy', busy);
    }

    /** Tarayıcıdan konumu ister; hata/izin reddi promise'i reddeder. */
    function requestLocation() {
        return new Promise(function (resolve, reject) {
            // Eski tarayıcılarda Geolocation API hiç olmayabilir.
            if (!navigator.geolocation) {
                reject(new Error('Bu tarayıcı konumu desteklemiyor.'));
                return;
            }

            // getCurrentPosition callback tabanlıdır; promise'e sarıp await edilebilir yapıyoruz.
            navigator.geolocation.getCurrentPosition(resolve, reject, {
                enableHighAccuracy: false, // şehir içi 15 km için yeterli
                timeout: 10000,            // 10 sn'de cevap gelmezse hata
                maximumAge: 300000        // 5 dk önceki konum kabul edilebilir
            });
        });
    }

    /**
     * "Yakınımdaki" düğmesi: aç → konum iste, kapat → koordinatları sil.
     * İzin reddedilirse filtre açık kalmaz; kullanıcı tüm adaya düştüğünü
     * sanmasın diye durum açıkça söylenir.
     */
    async function toggleNear() {
        // İstek sürerken ikinci tıklama yok sayılır.
        if (state.nearBusy) return;

        // --- Kapatma yolu: koordinatları unut, URL'i ve rozeti güncelle. ---
        if (state.near) {
            state.near = false;
            state.lat = null;
            state.lng = null;
            updateNearButton();
            onFilterChange();
            toast('Yakınımdaki filtresi kapandı.', 'info');
            return;
        }

        // --- Açma yolu: önce konum izni, sonra filtre. ---
        setNearBusy(true);
        setStatus('Konum izni bekleniyor…');

        try {
            var position = await requestLocation();

            // Sunucuya 5 haneli koordinat yeter; gereksiz hassasiyet taşınmaz.
            state.lat = Number(Number(position.coords.latitude).toFixed(5));
            state.lng = Number(Number(position.coords.longitude).toFixed(5));
            // Yarıçap HTML'den (data-radius) okunur; yoksa 15 km varsayılan.
            state.radius = Number(els.nearToggle && els.nearToggle.dataset.radius) || 15;
            state.near = true;

            updateNearButton();
            onFilterChange();
            toast('Yakınındaki mekanlar hazır.', 'success');
        } catch (error) {
            // İzin reddi veya zaman aşımı: filtre kapalı kalır, kullanıcıya nedeni söylenir.
            state.near = false;
            state.lat = null;
            state.lng = null;
            updateNearButton();

            // code === 1: kullanıcı izni reddetti (diğer kodlar konum alınamadı).
            var message = error && error.code === 1
                ? 'Konum izni verilmedi. Tarayıcı ayarlarından izin verebilirsin.'
                : 'Konum alınamadı. Biraz sonra tekrar dene.';
            setStatus(message, true);
            toast(message, 'error');
        } finally {
            // Hangi yoldan çıkılırsa çıkılsın yükleniyor durumu kapanır.
            setNearBusy(false);
        }
    }

    /**
     * Tek seçimli düğme grubu kurar.
     * selector: gruptaki tıklanabilir öğe (varsayılan .chip; modlar .mood-btn).
     * allowToggle=true ise seçili öğeye tekrar basmak seçimi kaldırır.
     */
    function initChipGroup(group, attr, applyValue, allowToggle, selector) {
        if (!group) return;
        selector = selector || '.chip'; // çoğu grupta öğeler .chip sınıfında

        // Tek bir dinleyici tüm gruba bağlanır: her çipe ayrı listener eklenmez.
        group.addEventListener('click', function (event) {
            var chip = event.target.closest(selector); // tıklama ikon/metne denk gelse de çipi bulur
            if (!chip || chip.disabled || state.busy) return; // zar atılırken filtre değişmesin

            var already = chip.classList.contains('is-active');
            // Modlarda izin verilen davranış: seçili çipe tekrar basınca seçimi kaldır.
            if (allowToggle && already) {
                chip.classList.remove('is-active');
                chip.setAttribute('aria-pressed', 'false');
                applyValue('');
                onFilterChange();
                return;
            }

            // Normal yol: yalnızca bu çipi aktif yap, değeri state'e işle.
            selectChip(group, chip, selector);
            applyValue(chip.getAttribute(attr) || '');
            onFilterChange();
        });
    }

    // Sayfa açılışında HTML'de işaretli filtreleri state'e alır ve dinleyicileri bağlar.
    function initFilters() {
        // Sunucu, URL'den gelen filtreye göre çipleri "is-active" basmış olabilir.
        state.city = activeValue(els.cityChips, 'data-city');
        state.category = activeValue(els.categoryChips, 'data-category');
        state.mood = activeValue(els.moodChips, 'data-mood');
        state.budget = Number(activeValue(els.budgetChips, 'data-budget') || 0);
        state.open = Boolean(els.openToggle && els.openToggle.classList.contains('is-active'));

        // Modlar: seçime tekrar basınca kaldırılabilir (allowToggle = true).
        initChipGroup(els.moodChips, 'data-mood', function (value) {
            state.mood = value;
        }, true, '.mood-btn');

        // Şehir: tek seçim, tekrar basınca kaldırılamaz.
        initChipGroup(els.cityChips, 'data-city', function (value) {
            state.city = value;
        }, false);

        // Tür/kategori: tek seçim.
        initChipGroup(els.categoryChips, 'data-category', function (value) {
            state.category = value;
        }, false);

        // Bütçe: data-budget sayıya çevrilir; boş/geçersiz değer 0 (sınırsız) olur.
        initChipGroup(els.budgetChips, 'data-budget', function (value) {
            state.budget = Number(value) || 0;
        }, false);

        // "Şimdi açık" bağımsız bir anahtar: her tıklamada tersine döner.
        if (els.openToggle) {
            els.openToggle.addEventListener('click', function () {
                state.open = !state.open;
                els.openToggle.classList.toggle('is-active', state.open);
                els.openToggle.setAttribute('aria-pressed', state.open ? 'true' : 'false');
                onFilterChange();
            });
        }

        // Sunucu, URL'de geçerli konum varsa düğmeyi "aktif" basar.
        // Koordinatları buradan okuyoruz; yoksa filtre kapalı kalır.
        state.near = Boolean(els.nearToggle && els.nearToggle.classList.contains('is-active'));
        state.radius = Number(els.nearToggle && els.nearToggle.dataset.radius) || 15;

        // Filtre HTML'de aktif görünüyorsa koordinatları URL'den tamamla.
        if (state.near) {
            var nearParams = new URLSearchParams(window.location.search);
            var lat = parseFloat(nearParams.get('lat') || '');
            var lng = parseFloat(nearParams.get('lng') || '');
            var radius = parseFloat(nearParams.get('radius') || '');

            // Geçerli işaret + sonlu sayılar yoksa filtreyi kapat: yarım durum bırakma.
            if (nearParams.get('near') === '1' && isFinite(lat) && isFinite(lng)) {
                state.lat = lat;
                state.lng = lng;
                // Yarıçapı 1-50 km aralığına sıkıştır (bozuk URL'ye karşı).
                if (isFinite(radius)) {
                    state.radius = Math.min(50, Math.max(1, radius));
                }
            } else {
                state.near = false;
                state.lat = null;
                state.lng = null;
            }
        }

        // Konum düğmesi: aç/kapat akışının tamamı toggleNear'da.
        if (els.nearToggle) {
            els.nearToggle.addEventListener('click', toggleNear);
        }
        updateNearButton();

        // Açılışta havuz rozeti gerçek aday sayısıyla dolsun.
        refreshPool();
    }

    /* ---------------------------- RASTGELE SEÇ ---------------------------- */
    // Zar akışı: filtreleri yolla → reel animasyonu → kartı çiz → konfeti.
    async function pick() {
        // Önceki istek bitmeden ikinci zar atılmaz.
        if (state.busy) return;

        // Hiç mekan yoksa API'ye boşuna gitme; kullanıcıyı admin paneline yönlendir.
        if (Number(document.body.dataset.total || 0) === 0) {
            setStatus('Henüz hiç mekan yok. Admin panelinden ekleyebilirsin.', true);
            toast('Önce admin panelinden birkaç mekan ekle.', 'error');
            return;
        }

        // --- İstek başlarken arayüzü kilitle ve "dönüyor" geri bildirimi ver. ---
        state.busy = true;
        els.pickBtn.disabled = true;
        els.pickBtn.classList.add('is-busy');
        els.pickBtn.setAttribute('aria-busy', 'true');
        setStatus('Şans makinesi dönüyor…');
        if (els.poolPill) els.poolPill.textContent = '…';

        try {
            var params = filters();
            params.exclude = state.history; // son görülenler tekrar gelmesin

            var data = await window.NereyeAPI.pickPlace(params);

            // Sunucu uygun mekan bulamadıysa nedeni göster ve erken çık.
            if (!data.place) {
                var message = data.message || 'Bu filtrede uygun mekan bulunamadı.';
                setStatus(message, true);
                toast(message, 'error');
                if (els.poolPill) els.poolPill.textContent = '0 aday';
                return;
            }

            // Havuzun tamamı tükendiyse sunucu reset=true döner; geçmişi sıfırla.
            if (data.reset && state.history.length > 0) {
                state.history = [];
                toast('Havuzun tamamını gördün, baştan başlıyoruz.', 'info');
            }

            // Reel, hedef isme kadar rastgele isimler gösterir; tek isim varsa da çalışır.
            var names = (data.names && data.names.length) ? data.names : [data.place.name];
            await window.playReel(els.reelTrack, names, data.place.name);

            // Animasyon bitti: seçilen mekanın kartını çiz.
            window.NereyeCard.render(data.place);

            // "Son seçimler" şeridine yalnızca gerçek zar sonuçları girer.
            if (window.NereyeCard.remember) {
                window.NereyeCard.remember(data.place);
            }

            // Paylaş / gidiyorum / favori düğmeleri bu mekana bağlansın.
            state.current = data.place;

            // Geçmişe ekle; en fazla son 25 id tutulur (bellek ve URL şişmesin).
            state.history.push(data.place.id);
            if (state.history.length > 25) {
                state.history = state.history.slice(-25);
            }

            // Rozet, etiket ve durum satırını sonuçla güncelle.
            if (els.poolPill) els.poolPill.textContent = data.pool + ' aday arasından';
            if (els.pickLabel) els.pickLabel.textContent = 'Tekrar Şansını Dene';
            setStatus(data.place.name + ' seçildi · ' + data.place.city + (data.place.is_open ? ' · şimdi açık' : ''));

            // Kutlama efekti (hareket azaltma tercihine burstConfetti içinde uyulur).
            burstConfetti();

            // Mobilde sonuç kartı ekranın altında kalmasın
            if (window.innerWidth < 1024 && els.result) {
                setTimeout(function () {
                    els.result.scrollIntoView({
                        behavior: reduceMotion ? 'auto' : 'smooth',
                        block: 'nearest'
                    });
                }, 140);
            }
        } catch (error) {
            // Ağ/sunucu hatası: teknik ayrıntı konsola, kullanıcıya sade mesaj.
            console.error(error);
            setStatus('Bağlantı kurulamadı, tekrar dene.', true);
            toast('Sunucuya ulaşılamadı. Tekrar dene.', 'error');
            refreshPool();
        } finally {
            // Başarılı da olsa hatalı da olsa kilit açılır.
            state.busy = false;
            els.pickBtn.disabled = false;
            els.pickBtn.classList.remove('is-busy');
            els.pickBtn.removeAttribute('aria-busy');
        }
    }

    /* ------------------------------ GÜN PLANI ----------------------------- */
    // URL'deki ?plan=3,7,12 değerini id dizisine çevirir (en fazla 3 durak).
    function planIdsFromUrl() {
        var raw = new URLSearchParams(window.location.search).get('plan') || '';
        return raw.split(',')
            .map(function (part) { return Number(part.trim()); }) // metni sayıya çevir
            .filter(function (id) { return id > 0; })             // geçersiz/sıfır id'leri at
            .slice(0, 3);                                          // planda en çok 3 durak
    }

    /** Paylaşılan plandaki başlangıç saatini okur (varsa). */
    function planStartFromUrl() {
        var raw = new URLSearchParams(window.location.search).get('start') || '';
        // Yalnızca 00:00–23:59 biçimindeki saat kabul edilir; başka her şey '' olur.
        return /^([01]\d|2[0-3]):[0-5]\d$/.test(raw) ? raw : '';
    }

    // Planı URL'e yazar: link kopyalanınca aynı durak listesi açılsın.
    function setPlanInUrl(ids, start, mood) {
        var params = new URLSearchParams(window.location.search);
        if (ids && ids.length) {
            params.set('plan', ids.join(',')); // duraklar virgülle tek parametrede
            // Saati de yaz: linki açan kişi aynı zaman çizelgesini görsün.
            if (start) {
                params.set('start', start);
            } else {
                params.delete('start');
            }
            if (mood) {
                params.set('mood', mood); // mod, planın tonunu korur
            }
        } else {
            // Plan temizlendiyse ilgili parametreler URL'den silinir.
            params.delete('plan');
            params.delete('start');
        }

        var query = params.toString();
        // Filtre URL'i gibi bu da geçmişe adım eklemez.
        window.history.replaceState(
            null,
            '',
            window.location.pathname + (query ? '?' + query : '') + window.location.hash
        );
    }

    /**
     * Başlangıç saati seçeneklerini kurar: "Şimdi" + önümüzdeki 2,5 saat.
     * Sabit saatler yerine "şimdi"den türetmek, gece 23:00'te de anlamlı
     * seçenekler sunar.
     */
    function buildPlanStartOptions(selected) {
        if (!els.planStart) return;

        // Argüman verilmediyse state'teki mevcut seçim korunur (undefined kontrolü).
        var current = selected !== undefined ? selected : state.planStart;
        els.planStart.innerHTML = ''; // eski seçenekleri temizle
        els.planStart.add(new Option('Şimdi', '')); // '' değeri "şimdi başla" demek

        // Şimdiki zamanı yarım saatlik dilime yukarı yuvarla (örn. 14:07 → 14:30).
        var at = new Date();
        at.setSeconds(0, 0);
        at.setMinutes(Math.ceil((at.getMinutes() + 1) / 30) * 30);

        // Önümüzdeki 2,5 saat: her adımda 30 dk ekleyerek 5 seçenek üret.
        for (var i = 0; i < 5; i++) {
            var value = String(at.getHours()).padStart(2, '0')
                + ':' + String(at.getMinutes()).padStart(2, '0'); // SS:DD biçimi
            els.planStart.add(new Option(value, value));
            at.setMinutes(at.getMinutes() + 30);
        }

        // Seçili saat listede varsa seç; yoksa "Şimdi"ye dön.
        if (current) {
            syncPlanStart(current);
        } else {
            els.planStart.value = '';
        }
    }

    /** Seçili saat listede yoksa (paylaşılan plan) ekler ve seçer. */
    function syncPlanStart(value) {
        if (!els.planStart || !value) return;

        // Seçeneklerin arasında bu saat var mı?
        var exists = Array.prototype.some.call(els.planStart.options, function (option) {
            return option.value === value;
        });
        if (!exists) {
            els.planStart.add(new Option(value, value)); // paylaşılan saat listeye eklenir
        }
        els.planStart.value = value;
    }

    // Çekmece başlığındaki durak sayısı rozetini günceller.
    function updatePlanBadge() {
        if (!els.planCount) return;
        var count = state.plan && state.plan.stops ? state.plan.stops.length : 0;
        els.planCount.textContent = String(count);
        els.planCount.hidden = count === 0; // plan yoksa rozet görünmez
    }

    // Tek bir plan durağını (<li>) DOM olarak üretir; metinler textContent ile güvenli yazılır.
    function makePlanStop(stop, index) {
        var item = document.createElement('li');
        item.className = 'plan-stop';

        // Sıra numarası: 1 → "01", 2 → "02".
        var no = document.createElement('span');
        no.className = 'plan-stop__no';
        no.textContent = String(index + 1).padStart(2, '0');

        var card = document.createElement('div');
        card.className = 'plan-stop__card';

        var top = document.createElement('div');
        top.className = 'plan-stop__top';

        // Sunucu her durağa gün içindeki rolünü verir: "Kahve molası" gibi.
        var role = document.createElement('span');
        role.className = 'plan-stop__role';
        role.textContent = stop.step_label || stop.category_label || 'Durak';

        // Açık/kapalı rozeti: sunucunun hazır metni varsa o, yoksa is_open'dan türetilir.
        var open = document.createElement('span');
        var openState = stop.open_state
            || (stop.is_open === true ? 'open' : (stop.is_open === false ? 'closed' : 'unknown'));
        open.className = 'plan-stop__open is-' + openState; // CSS rengi duruma göre
        open.textContent = stop.open_label || '';

        top.appendChild(role);
        if (open.textContent) top.appendChild(open); // metin yoksa boş rozet gösterilmez

        // Durak adı ve kısa açıklaması.
        var title = document.createElement('h3');
        title.textContent = stop.name || 'Mekan';

        var desc = document.createElement('p');
        desc.textContent = stop.description || '';

        var meta = document.createElement('div');
        meta.className = 'plan-stop__meta';

        // Varış saati: planın "gerçek bir gün" olduğunu gösteren en somut bilgi.
        if (stop.arrive_at) {
            var time = document.createElement('span');
            time.className = 'plan-stop__time';
            // Saat + varsa kalış süresi: "🕒 14:30 · 45 dk".
            time.textContent = '🕒 ' + stop.arrive_at
                + (stop.stay_min ? ' · ' + stop.stay_min + ' dk' : '');
            meta.appendChild(time);
        }

        // Kategori + şehir bağlamı
        var context = document.createElement('span');
        context.className = 'plan-stop__context';
        // Boş alanlar filtrelenir; araya " · " konur (emoji yoksa da bozulmaz).
        context.textContent = [stop.category_emoji, stop.category_label, stop.city]
            .filter(Boolean)
            .join(' · ');
        if (context.textContent) meta.appendChild(context);

        // Kişi başı tahmini harcama: planın "cebe etkisi" durağın yanında.
        if (Number(stop.spend) > 0) {
            var spend = document.createElement('span');
            spend.className = 'plan-stop__spend';
            spend.textContent = '~₺' + Number(stop.spend).toLocaleString('tr-TR') + ' / kişi';
            meta.appendChild(spend);
        }

        // Çalışma saatleri etiketi (varsa).
        if (stop.hours_label) {
            var hours = document.createElement('span');
            hours.textContent = '🕘 ' + stop.hours_label;
            meta.appendChild(hours);
        }

        // Harita bağlantısı: yeni sekmede açılır, opener erişimi kapatılır.
        if (stop.map_href) {
            var map = document.createElement('a');
            map.href = stop.map_href;
            map.target = '_blank';
            map.rel = 'noopener';
            map.textContent = 'Yol tarifi →';
            meta.appendChild(map);
        }

        card.appendChild(top);
        card.appendChild(title);
        card.appendChild(desc);
        card.appendChild(meta);

        // "Sıkışık" zamanlama uyarısı: varışta kapanmaya az kaldıysa söyle.
        if (stop.timing === 'tight' && stop.timing_note) {
            var warn = document.createElement('p');
            warn.className = 'plan-stop__warn';
            warn.textContent = '⏳ ' + stop.timing_note;
            card.appendChild(warn);
        }

        item.appendChild(no);
        item.appendChild(card);

        return item;
    }

    // Sunucudan gelen planı çekmeceye basar. shared=true ise linkten gelen plan.
    function renderPlan(plan, shared) {
        state.plan = plan;
        updatePlanBadge();

        // Liste kapsayıcısı yoksa yalnızca state güncellenmiş olur.
        if (!els.planList) return;

        // Editoryal başlık + zaman aralığı + mesafe özeti
        if (els.planSummary) {
            var metaParts = [];
            // Özet satırı parçaları: yalnızca dolu olanlar eklenir.
            if (plan.start_at && plan.ends_at) {
                metaParts.push(plan.start_at + ' → ' + plan.ends_at);
            }
            if (plan.summary) metaParts.push(plan.summary);
            if (Number(plan.total_km) > 0) metaParts.push('~' + plan.total_km + ' km');
            if (Number(plan.spend_per_person) > 0) {
                metaParts.push('~₺' + Number(plan.spend_per_person).toLocaleString('tr-TR') + ' / kişi');
            }
            if (Number(plan.total_min) > 0) metaParts.push('~' + plan.total_min + ' dk yol');

            // Başlık: sunucunun editoryal başlığı, yoksa nötr varsayılan.
            if (els.planSummaryTitle) {
                els.planSummaryTitle.textContent = plan.title || 'Günün rotası';
            }
            if (els.planSummaryMeta) {
                els.planSummaryMeta.textContent = metaParts.join(' · ');
            }

            // Tek durak kaldıysa bunu saklamıyoruz: filtre + saat dar demektir.
            if (els.planSummaryNote) {
                if (Number(plan.stop_count) === 1) {
                    els.planSummaryNote.textContent = 'Bu saatte filtrene uyan ikinci durak yok; tek duraklı kısa bir rota hazırladık.';
                    els.planSummaryNote.hidden = false;
                } else {
                    els.planSummaryNote.hidden = true;
                    els.planSummaryNote.textContent = '';
                }
            }
            els.planSummary.hidden = false;
        }

        // Durak listesini baştan çiz: plan yeniden üretildiğinde eskiler kalmasın.
        els.planList.innerHTML = '';
        (plan.stops || []).forEach(function (stop, index) {
            els.planList.appendChild(makePlanStop(stop, index));
        });

        // Liste ve aksiyon düğmeleri görünür, boş durum gizlenir.
        els.planList.hidden = false;
        if (els.planEmpty) els.planEmpty.hidden = true;
        if (els.planActions) els.planActions.hidden = false;

        // "Haritada aç": sunucu rota linki (route_href) verdiyse göster.
        if (els.planMaps) {
            if (plan.route_href) {
                els.planMaps.href = plan.route_href;
                els.planMaps.hidden = false;
            } else {
                els.planMaps.hidden = true;
            }
        }

        // "Takvime ekle": planı .ics dosyası olarak indirir. Sunucu, durakların
        // gerçek varış saatlerini ve adreslerini takvim etkinliğine yazar.
        if (els.planIcs) {
            // Durak id'lerini "3,7,12" biçiminde topla; boş olanlar atlanır.
            var ids = (plan.stops || [])
                .map(function (stop) { return stop.id; })
                .filter(Boolean)
                .join(',');

            if (ids) {
                // Saat ve mod varsa sorguya eklenir; tüm değerler encode edilir.
                els.planIcs.href = 'api/plan-ics.php?ids=' + encodeURIComponent(ids)
                    + (plan.start_at ? '&start=' + encodeURIComponent(plan.start_at) : '')
                    + (plan.mood ? '&mood=' + encodeURIComponent(plan.mood) : '');
                els.planIcs.hidden = false;
            } else {
                els.planIcs.hidden = true;
            }
        }

        // Planı URL'e yaz: sayfa yenilenince aynı rota geri yüklenir.
        setPlanInUrl(
            (plan.stops || []).map(function (stop) { return stop.id; }),
            plan.start_at,
            plan.mood
        );

        // Paylaşılan linkten geldiyse saat kutusunu senkronla ve bilgi ver.
        if (shared) {
            state.planStart = plan.start_at || '';
            syncPlanStart(state.planStart);
            toast('Paylaşılan gün planı yüklendi.', 'success');
        }
    }

    // Planı sıfırlar: state, liste, özet, rozet ve URL temizlenir.
    function showPlanEmpty() {
        state.planSeq++;         // bekleyen isteklerin cevabını geçersiz kıl
        state.plan = null;
        state.planStart = '';
        updatePlanBadge();
        if (els.planStart) els.planStart.value = '';
        if (els.planSummary) els.planSummary.hidden = true;
        if (els.planList) {
            els.planList.innerHTML = '';
            els.planList.hidden = true;
        }
        if (els.planEmpty) els.planEmpty.hidden = false;   // boş durum mesajı görünür
        if (els.planActions) els.planActions.hidden = true; // paylaş/takvim düğmeleri gizlenir
        setPlanInUrl([]);                                    // URL'den plan parametreleri silinir
    }

    // Gün planı üretir: filtreleri + başlangıç saatini sunucuya yollar, sonucu çizer.
    async function handleCreatePlan() {
        // Aynı anda iki plan isteği olmasın.
        if (state.planBusy) return;

        // Çekmece hemen açılır: kullanıcı yükleniyor durumunu görsün.
        openPlanDrawer();
        state.planBusy = true;
        var seq = ++state.planSeq; // bu isteğin kimliği

        // Önceki plan/özet/aksiyonlar gizlenir, yerine "kuruluyor" satırı konur.
        if (els.planEmpty) els.planEmpty.hidden = true;
        if (els.planSummary) els.planSummary.hidden = true;
        if (els.planActions) els.planActions.hidden = true;
        if (els.planList) {
            els.planList.hidden = false;
            els.planList.innerHTML = '';
            var loading = document.createElement('li');
            loading.className = 'plan-loading';
            loading.textContent = 'Rota kuruluyor…';
            els.planList.appendChild(loading);
        }

        try {
            var params = filters();
            // Saat seçilmişse isteğe ekle; '' ise sunucu "şimdi" varsayar.
            if (state.planStart) {
                params.start = state.planStart;
            }

            var data = await window.NereyeAPI.createPlan(params);

            // Bu istekten sonra "Temizle" veya yeni bir plan istendi mi?
            if (seq !== state.planSeq) return;

            // Durak yoksa boş duruma dön ve nedenini söyle.
            if (!data.plan || !data.plan.stops || !data.plan.stops.length) {
                showPlanEmpty();
                toast(data.message || 'Bu filtrede plan kurulacak mekan yok.', 'error');
                return;
            }

            renderPlan(data.plan, false);
            // Özet bildirim: durak sayısı + varsa toplam mesafe.
            toast(
                data.plan.stop_count + ' duraklı plan hazır'
                + (Number(data.plan.total_km) > 0 ? ' · ~' + data.plan.total_km + ' km' : '') + '.',
                'success'
            );
        } catch (error) {
            console.error(error);
            // İstek eskiyse hata mesajı gösterme (kullanıcı zaten yeni plan istedi).
            if (seq !== state.planSeq) return;
            showPlanEmpty();
            toast('Plan oluşturulamadı. Tekrar dene.', 'error');
        } finally {
            state.planBusy = false;
        }
    }

    // Paylaşılan linkteki (?plan=...) durakları sunucudan getirir ve çekmeceyi açar.
    async function loadSharedPlan(ids, start, mood) {
        try {
            var data = await window.NereyeAPI.getPlan(ids, start, mood);
            // Duraklar artık yoksa (silinmiş mekan) kullanıcıya bilgi ver.
            if (!data.plan || !data.plan.stops || !data.plan.stops.length) {
                showPlanEmpty();
                toast('Paylaşılan plan artık bulunamıyor.', 'error');
                return;
            }
            renderPlan(data.plan, true); // shared=true: saat kutusu senkronlanır
            openPlanDrawer();
        } catch (error) {
            console.error(error);
            showPlanEmpty();
        }
    }

    // Plan paylaşımı: önce Web Share, desteklenmezse panoya kopyalama.
    async function handlePlanShare() {
        // Paylaşılacak plan yoksa kullanıcıyı uyar.
        if (!state.plan || !state.plan.stops || !state.plan.stops.length) {
            toast('Önce bir gün planı oluştur.', 'info');
            return;
        }

        // Sunucunun verdiği göreli share_url'yi mutlak adrese çevir.
        var url = new URL(state.plan.share_url, window.location.href).href;
        // Paylaşım metni: "Gün planım: A → B → C".
        var text = 'Gün planım: ' + state.plan.stops.map(function (stop) {
            return stop.name;
        }).join(' → ');

        // Mobilde yerel paylaşım sayfası varsa onu kullan.
        if (navigator.share) {
            try {
                await navigator.share({ title: 'Gün planım · nereye?', text: text, url: url });
                return;
            } catch (error) {
                // Kullanıcı paylaşımı iptal ettiyse sessizce çık.
                if (error && error.name === 'AbortError') return;
            }
        }

        // Yedek yol: panoya metin + bağlantı yaz.
        try {
            await navigator.clipboard.writeText(text + ' ' + url);
            toast('Plan bağlantısı panoya kopyalandı.', 'success');
        } catch (error) {
            toast('Paylaşım bu tarayıcıda desteklenmiyor.', 'error');
        }
    }

    /* ------------------------------- ÇEKMECELER --------------------------- */
    var lastFocused = null; // çekmece kapanınca odağın döneceği öğe

    // Çekmece açıkken sayfanın arkası kaymasın diye body scroll'unu kilitler.
    function lockScroll(lock) {
        document.body.style.overflow = lock ? 'hidden' : '';
    }

    // Plan çekmecesini açar; aynı anda favori çekmecesi açıksa onu kapatır.
    function openPlanDrawer() {
        if (!els.planDrawer) return;
        if (els.favDrawer) closeFavDrawer();

        // Saat seçenekleri zamanla eskir; çekmece her açılışta tazelenir.
        buildPlanStartOptions();

        // Odağı çekmeceye taşı; kapanınca eski yere geri döneceğiz.
        lastFocused = document.activeElement;
        els.planDrawer.classList.add('is-open');
        els.planDrawer.setAttribute('aria-hidden', 'false');
        lockScroll(true);

        // Klavye kullanıcısı doğrudan kapatma düğmesine gelsin.
        var closeBtn = els.planDrawer.querySelector('[data-close-plan]');
        if (closeBtn) closeBtn.focus();
    }

    // Plan çekmecesini kapatır, scroll kilidini açar ve odağı geri verir.
    function closePlanDrawer() {
        if (!els.planDrawer) return;
        els.planDrawer.classList.remove('is-open');
        els.planDrawer.setAttribute('aria-hidden', 'true');
        lockScroll(false);

        if (lastFocused && typeof lastFocused.focus === 'function') {
            lastFocused.focus();
        }
    }

    // Favori çekmecesini açar; plan çekmecesi açıksa önce onu kapatır.
    function openFavDrawer() {
        if (!els.favDrawer) return;
        if (els.planDrawer) closePlanDrawer();

        lastFocused = document.activeElement;
        renderFavorites(); // her açılışta liste tazelenir (başka sekmede değişmiş olabilir)
        els.favDrawer.classList.add('is-open');
        els.favDrawer.setAttribute('aria-hidden', 'false');
        lockScroll(true);

        var closeBtn = els.favDrawer.querySelector('[data-close-fav]');
        if (closeBtn) closeBtn.focus();
    }

    // Favori çekmecesini kapatır ve odağı tetikleyen öğeye döndürür.
    function closeFavDrawer() {
        if (!els.favDrawer) return;
        els.favDrawer.classList.remove('is-open');
        els.favDrawer.setAttribute('aria-hidden', 'true');
        lockScroll(false);

        if (lastFocused && typeof lastFocused.focus === 'function') {
            lastFocused.focus();
        }
    }

    /* ----------------------------- GİDİYORUM ------------------------------ */
    // "Gidiyorum" sayacını bir artırır; aynı mekana ikinci kez basılamaz.
    async function handleGoing() {
        var place = state.current;
        if (!place) return;

        // Daha önce işaretlendiyse sunucuya boşuna istek atma.
        if (window.NereyeCard.hasGoing(place.id)) {
            toast('Bu mekana zaten “gidiyorum” dedin.', 'info');
            return;
        }

        var btn = $('goingBtn');
        if (btn) btn.disabled = true; // çift tıklama koruması

        try {
            var data = await window.NereyeAPI.markGoing(place.id);
            window.NereyeCard.addGoing(place.id); // yerel listeye işle (tekrar basılmasın)

            // Sayacı hem state'e hem ekrana yansıt.
            place.go_count = data.go_count;
            var count = $('goingCount');
            if (count) count.textContent = data.go_count;
            if (btn) btn.classList.add('is-done');

            toast('Harika! ' + place.name + ' için not aldık.', 'success');
        } catch (error) {
            // Sunucunun mesajı varsa onu, yoksa genel metni göster.
            toast(error.message || 'Sayaç güncellenemedi.', 'error');
        } finally {
            if (btn) btn.disabled = false;
        }
    }

    /* -------------------------------- PAYLAŞ ------------------------------ */
    // Seçili mekanı paylaşır: Web Share → panoya kopyalama yedeği.
    async function handleShare() {
        var place = state.current;
        if (!place) return;

        // Paylaşım metni ve adres: harita linki varsa o, yoksa sayfanın kendisi.
        var text = place.name + ' · ' + place.city + ' — ' + place.description;
        var url = place.map_href || window.location.href;

        if (navigator.share) {
            try {
                await navigator.share({ title: place.name, text: text, url: url });
                return;
            } catch (error) {
                // Kullanıcı vazgeçtiyse panoya kopyalamaya zorlama.
                if (error && error.name === 'AbortError') return;
            }
        }

        try {
            await navigator.clipboard.writeText(text + ' ' + url);
            toast('Bağlantı panoya kopyalandı.', 'success');
        } catch (error) {
            toast('Paylaşım bu tarayıcıda desteklenmiyor.', 'error');
        }
    }

    /* ------------------------------ FAVORİLER ----------------------------- */
    // Tek bir favori satırı üretir: görsel + ad/bağlam + harita/kaldır düğmeleri.
    function makeFavItem(place) {
        var item = document.createElement('div');
        item.className = 'fav-item';
        // Kategori rengi CSS değişkeni olarak verilir; renk yoksa marka yeşili.
        item.style.setProperty('--cat', place.category_color || '#4f9d8a');

        var media = document.createElement('div');
        media.className = 'fav-item__media';

        // Önce emoji gösterilir; görsel varsa üstüne biner (yüklenemezse emoji kalır).
        var emoji = document.createElement('span');
        emoji.textContent = place.category_emoji || place.emoji || '📍';
        media.appendChild(emoji);

        if (place.image_url) {
            var img = document.createElement('img');
            img.loading = 'lazy';   // ekranda görünene kadar indirme
            img.alt = '';           // başlık zaten okunuyor: dekoratif görsel
            img.src = place.image_url;
            img.addEventListener('error', function () {
                img.remove();        // bozuk görsel simgesi yerine sadece emoji kalsın
            });
            media.appendChild(img);
        }

        var body = document.createElement('div');
        body.className = 'fav-item__body';

        var title = document.createElement('h4');
        title.textContent = place.name || 'Mekan';

        // Bağlam satırı: "Kafe · İzmir" gibi; boş alanlar atlanır.
        var meta = document.createElement('span');
        meta.textContent = [place.category_label, place.city].filter(Boolean).join(' · ');

        body.appendChild(title);
        body.appendChild(meta);

        var actions = document.createElement('div');
        actions.className = 'fav-item__actions';

        // Haritada aç: yalnızca map_href varsa düğme eklenir.
        if (place.map_href) {
            var map = document.createElement('a');
            map.className = 'icon-btn';
            map.href = place.map_href;
            map.target = '_blank';
            map.rel = 'noopener';
            map.setAttribute('aria-label', 'Haritada aç');
            map.innerHTML = '<svg class="icon" aria-hidden="true"><use href="#i-map"></use></svg>';
            actions.appendChild(map);
        }

        // Favoriden çıkar düğmesi: liste ve kart durumu birlikte güncellenir.
        var remove = document.createElement('button');
        remove.className = 'icon-btn';
        remove.type = 'button';
        remove.setAttribute('aria-label', 'Favoriden çıkar');
        remove.innerHTML = '<svg class="icon" aria-hidden="true"><use href="#i-trash"></use></svg>';
        remove.addEventListener('click', function () {
            window.NereyeCard.favorites.remove(place.id);
            // Kaldırılan mekan ekranda açıksa karttaki kalp ikonu da sıfırlanır.
            if (state.current && Number(state.current.id) === Number(place.id)) {
                window.NereyeCard.syncFavButton(state.current);
            }
            renderFavorites();
            toast('Favorilerden çıkarıldı.', 'info');
        });
        actions.appendChild(remove);

        item.appendChild(media);
        item.appendChild(body);
        item.appendChild(actions);

        return item;
    }

    // Favori listesini (ve sayaç rozetini) yeniden çizer.
    function renderFavorites() {
        if (!els.favList) return;

        var list = window.NereyeCard.favorites.all(); // localStorage'daki kayıtlar

        // Sayaç: 0 ise rozet gizlenir.
        if (els.favCount) {
            els.favCount.textContent = String(list.length);
            els.favCount.hidden = list.length === 0;
        }

        els.favList.innerHTML = '';

        // Boş durum: kullanıcıyı ilk favorisini eklemeye davet eder.
        if (list.length === 0) {
            var empty = document.createElement('div');
            empty.className = 'drawer__empty';

            var orb = document.createElement('div');
            orb.className = 'empty-state__orb';
            orb.innerHTML = '<span>🤍</span>';

            var text = document.createElement('p');
            text.textContent = 'Henüz favorin yok. Beğendiğin mekanlarda kalbe dokun.';

            empty.appendChild(orb);
            empty.appendChild(text);
            els.favList.appendChild(empty);
            return;
        }

        // Dolu liste: her favori için bir satır.
        list.forEach(function (place) {
            els.favList.appendChild(makeFavItem(place));
        });
    }

    /* ------------------------------- KONFETİ ------------------------------ */
    // Zar sonrası kısa bir konfeti yağmuru; hareket azaltma tercihinde hiç çalışmaz.
    function burstConfetti() {
        if (reduceMotion || !els.stage) return;

        // Yeni palet: deniz yeşili, mercan, kum ve kireçtaşı.
        var colors = ['#4f9d8a', '#e07a5f', '#d9a441', '#f3ecdf', '#3a9bb5'];

        // 20 parça: her biri rastgele yön, dönüş ve yatay konum alır.
        for (var i = 0; i < 20; i++) {
            var piece = document.createElement('span');
            piece.className = 'confetti-piece';
            piece.style.setProperty('--color', colors[i % colors.length]); // renkler sırayla döner
            piece.style.setProperty('--dx', (Math.random() * 320 - 160).toFixed(0) + 'px');  // -160..160 px
            piece.style.setProperty('--dy', (Math.random() * 260 - 200).toFixed(0) + 'px');  // -200..60 px
            piece.style.setProperty('--rot', (Math.random() * 560 - 280).toFixed(0) + 'deg'); // -280..280 derece
            piece.style.left = (30 + Math.random() * 40) + '%'; // sahnenin ortasından fışkırsın
            els.stage.appendChild(piece);

            // Animasyon bitince DOM'da çöp bırakma.
            setTimeout(piece.remove.bind(piece), 1300);
        }
    }

    /* -------------------------------- INIT -------------------------------- */
    function init() {
        initTheme();
        initFilters();
        buildPlanStartOptions();
        renderFavorites();
        updatePlanBadge();

        if (els.pickBtn) {
            els.pickBtn.addEventListener('click', pick);
        }

        var favBtn = $('favBtn');
        if (favBtn) {
            favBtn.addEventListener('click', function () {
                if (!state.current) return;
                var added = window.NereyeCard.favorites.toggle(state.current);
                window.NereyeCard.syncFavButton(state.current);
                renderFavorites();
                toast(
                    added
                        ? state.current.name + ' favorilere eklendi.'
                        : 'Favorilerden çıkarıldı.',
                    added ? 'success' : 'info'
                );
            });
        }

        var goingBtn = $('goingBtn');
        if (goingBtn) goingBtn.addEventListener('click', handleGoing);

        var shareBtn = $('shareBtn');
        if (shareBtn) shareBtn.addEventListener('click', handleShare);

        document.querySelectorAll('[data-open-favorites]').forEach(function (btn) {
            btn.addEventListener('click', openFavDrawer);
        });

        // Header ikonu, menü linki, hero ve alt bilgi aynı davranışı paylaşır.
        document.querySelectorAll('[data-open-plan]').forEach(function (btn) {
            btn.addEventListener('click', openPlanDrawer);
        });

        document.querySelectorAll('[data-close-fav]').forEach(function (btn) {
            btn.addEventListener('click', closeFavDrawer);
        });
        document.querySelectorAll('[data-close-plan]').forEach(function (btn) {
            btn.addEventListener('click', closePlanDrawer);
        });

        var planCreate = $('planCreate');
        if (planCreate) planCreate.addEventListener('click', handleCreatePlan);

        var planEmptyCreate = $('planEmptyCreate');
        if (planEmptyCreate) planEmptyCreate.addEventListener('click', handleCreatePlan);

        var planRegen = $('planRegen');
        if (planRegen) planRegen.addEventListener('click', handleCreatePlan);

        var planShare = $('planShare');
        if (planShare) planShare.addEventListener('click', handlePlanShare);

        if (els.planStart) {
            els.planStart.addEventListener('change', function () {
                state.planStart = els.planStart.value;
                if (state.plan) {
                    handleCreatePlan();
                }
            });
        }

        var planClear = $('planClear');
        if (planClear) {
            planClear.addEventListener('click', function () {
                showPlanEmpty();
                toast('Gün planı temizlendi.', 'info');
            });
        }

        document.addEventListener('nereye:storage', renderFavorites);

        // "Son seçimler" şeridinden bir kart yeniden açıldığında paylaş /
        // gidiyorum / favori işlemleri doğru mekana bağlı kalsın.
        document.addEventListener('nereye:recall', function (event) {
            if (event.detail && event.detail.place) {
                state.current = event.detail.place;
            }
        });

        // Klavye: boşluk tuşu zarı atar (form alanlarında değilken)
        document.addEventListener('keydown', function (event) {
            if (event.code !== 'Space' || event.repeat) return;
            if (els.favDrawer && els.favDrawer.classList.contains('is-open')) return;
            if (els.planDrawer && els.planDrawer.classList.contains('is-open')) return;

            var active = document.activeElement;
            var tag = active ? String(active.tagName).toLowerCase() : '';
            if (['input', 'textarea', 'select', 'button', 'a'].indexOf(tag) !== -1) return;
            if (active && active.isContentEditable) return;

            event.preventDefault();
            pick();
        });

        // Escape: açık çekmeceyi kapat
        document.addEventListener('keydown', function (event) {
            if (event.key !== 'Escape') return;
            if (els.favDrawer && els.favDrawer.classList.contains('is-open')) closeFavDrawer();
            if (els.planDrawer && els.planDrawer.classList.contains('is-open')) closePlanDrawer();
        });

        // Toplam mekan yoksa butonu baştan devre dışı bırak
        if (Number(document.body.dataset.total || 0) === 0) {
            if (els.pickBtn) els.pickBtn.disabled = true;
            setStatus('Henüz mekan yok. Admin panelinden ekleyebilirsin.', true);
        }

        // Paylaşılan plan linki: ?plan=3,7,12&start=19:30&mood=romantik
        var sharedIds = planIdsFromUrl();
        if (sharedIds.length) {
            var sharedStart = planStartFromUrl();
            state.planStart = sharedStart;
            buildPlanStartOptions(sharedStart);
            loadSharedPlan(sharedIds, sharedStart, state.mood);
        }
    }

    init();
})();
