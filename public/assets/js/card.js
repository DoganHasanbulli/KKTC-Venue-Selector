/**
 * ============================================================================
 *  assets/js/card.js  —  SONUÇ KARTI + FAVORİLER
 * ============================================================================
 *  • render(place)        : API'den gelen mekanı sağdaki karta yazar
 *  • favorites            : localStorage'da favori listesi tutar
 *  • hasGoing / addGoing  : "Gidiyorum" tıklamalarını cihazda hatırlar
 *
 *  Not: Kullanıcıya ait hiçbir metin innerHTML ile basılmaz; textContent
 *  kullanılır. (XSS'e karşı ekstra güvenlik.)
 *
 *  BÖLÜM HARİTASI:
 *    • Kısayollar ..... $ (id ile eleman) ve localStorage anahtarları
 *    • Favoriler ...... readList / writeList / favorites nesnesi
 *    • Gidiyorum ...... hasGoing / addGoing (cihazda işaret)
 *    • Kart çizimi .... setText / render / syncFavButton
 *    • Son seçimler ... remember / renderRecent (oturum içi şerit)
 *    • Hatırlama ...... .recent__item tıklaması → kartı yeniden çiz
 *    • Dışa aktarma ... window.NereyeCard köprüsü
 * ============================================================================
 */
(function () {
    'use strict';

    // Favori listesinin localStorage anahtarı.
    var FAV_KEY = 'nereye-favorites';
    // "Gidiyorum" işaretlerinin localStorage anahtarı.
    var GOING_KEY = 'nereye-going';
    // Liste şişmesin diye tutulacak en fazla favori sayısı.
    var MAX_FAVS = 50;

    // Kısa yol: id ile DOM elemanı bulur (her yerde tekrar yazmamak için).
    var $ = function (id) {
        return document.getElementById(id);
    };

    /* ----------------------------- FAVORİLER ----------------------------- */
    // localStorage'daki JSON listesini güvenli biçimde okur.
    function readList(key) {
        try {
            // Kayıt yoksa boş dizi varsayılır; bozuk JSON catch'e düşer.
            var parsed = JSON.parse(localStorage.getItem(key) || '[]');
            // Dizi değilse (bozulmuş kayıt) boş liste döndürülür.
            return Array.isArray(parsed) ? parsed : [];
        } catch (e) {
            // Gizli mod, kota veya bozuk veri: uygulama çökmesin.
            return [];
        }
    }

    // Listeyi JSON olarak localStorage'a yazar ve dinleyicilere haber verir.
    function writeList(key, list) {
        try {
            localStorage.setItem(key, JSON.stringify(list));
        } catch (e) {
            /* Gizli mod / kota dolu: sessizce devam et */
        }
        // Aynı sayfadaki diğer modüller (ör. sayaç rozetleri) bu olayla tazelenir.
        document.dispatchEvent(new CustomEvent('nereye:storage'));
    }

    // Favori işlemlerini tek nesnede toplayan küçük API.
    var favorites = {
        // Tüm favorileri (en yeni başta) döndürür.
        all: function () {
            return readList(FAV_KEY);
        },

        // Verilen id favorilerde var mı? (id'ler sayıya çevrilerek karşılaştırılır.)
        has: function (id) {
            return this.all().some(function (item) {
                return Number(item.id) === Number(id);
            });
        },

        /**
         * Favoriye ekler/çıkarır.
         * @returns {boolean} true = eklendi, false = çıkarıldı
         */
        toggle: function (place) {
            // Mevcut liste alınır; üzerinde çalışıp yeniden yazılacak.
            var list = this.all();
            // Mekan zaten favorilerde mi?
            var exists = list.some(function (item) {
                return Number(item.id) === Number(place.id);
            });

            // Varsa çıkarma dalı: eşleşen kayıt süzülür.
            if (exists) {
                // Aynı id'li kayıtlar listeden atılır.
                list = list.filter(function (item) {
                    return Number(item.id) !== Number(place.id);
                });
                // Güncel liste kaydedilir (olay da yayılır).
                writeList(FAV_KEY, list);
                // Çağırana "çıkarıldı" bilgisi verilir.
                return false;
            }

            // Sadece kartı çizmek için gereken alanları sakla
            // Yeni favori listenin başına eklenir (en yeni önce görünsün).
            list.unshift({
                // Kimlik ve temel metin alanları.
                id: place.id,
                name: place.name,
                city: place.city,
                description: place.description,
                // Kategori görsel kimliği (rozet rengi/emoji/etiketi).
                category_label: place.category_label,
                category_emoji: place.category_emoji,
                category_color: place.category_color,
                // Görsel ve harita bağlantısı.
                image_url: place.image_url,
                map_href: place.map_href,
                // Yedek emoji ve fiyat etiketi.
                emoji: place.emoji,
                price_label: place.price_label
            });

            // Liste üst sınıra kırpılarak kaydedilir; çağırana "eklendi" denir.
            writeList(FAV_KEY, list.slice(0, MAX_FAVS));
            return true;
        },

        // Verilen id'yi favorilerden çıkarır (kayıt yoksa değişiklik olmaz).
        remove: function (id) {
            // Eşleşmeyen tüm kayıtlar korunur.
            var list = this.all().filter(function (item) {
                return Number(item.id) !== Number(id);
            });
            // Süzülmüş liste kaydedilir.
            writeList(FAV_KEY, list);
        },

        // Toplam favori sayısı (rozetler için).
        count: function () {
            return this.all().length;
        }
    };

    /* ---------------------------- GİDİYORUM ------------------------------ */
    // Bu cihazda bu mekana "Gidiyorum" denmiş mi?
    function hasGoing(id) {
        return readList(GOING_KEY).some(function (value) {
            return Number(value) === Number(id);
        });
    }

    // "Gidiyorum" işaretini ekler; aynı mekan iki kez yazılmaz.
    function addGoing(id) {
        // Mevcut işaret listesi okunur.
        var list = readList(GOING_KEY);
        // Zaten işaretli değilse listeye eklenir.
        if (!hasGoing(id)) {
            // Sayı olarak saklanır (JSON'da tip tutarlılığı).
            list.push(Number(id));
            // Bellek şişmesin diye yalnızca son 100 kayıt tutulur.
            writeList(GOING_KEY, list.slice(-100));
        }
    }

    /* --------------------------- KART ÇİZİMİ ----------------------------- */
    // Eleman varsa metnini güvenli biçimde yazar; null/undefined boş metne döner.
    function setText(id, value) {
        // Hedef eleman id ile bulunur.
        var el = $(id);
        // Eleman yoksa sessizce geçilir (kart iskeleti değişebilir).
        if (el) el.textContent = value == null ? '' : String(value);
    }

    // Sunucudan gelen mekan nesnesini kartın tüm alanlarına işler.
    function render(place) {
        // Kartın kök elemanı.
        var result = $('result');
        // Kart veya veri yoksa çizim yapılmaz.
        if (!result || !place) return;

        // Kartın kategori rengi CSS değişkenine yazılır (placeholder/çerçeve rengi)
        // Renk gelmezse sıcak bir turuncu varsayılan kullanılır.
        result.style.setProperty('--cat', place.category_color || '#ffb454');
        // Kartta hangi mekanın durduğu DOM'a işlenir (son seçimler bunu okur).
        result.dataset.placeId = place.id;

        // Görsel: varsa yükle, hata olursa emoji placeholder'a dön
        // Görsel ve yedek placeholder düğümleri.
        var image = $('resultImage');
        var placeholder = $('resultPlaceholder');
        // Önce kategori emojisi (yoksa mekan emojisi, o da yoksa pin) yazılır.
        setText('resultEmoji', place.category_emoji || place.emoji || '📍');

        // İki düğüm de varsa görsel akışı yönetilir.
        if (image && placeholder) {
            // Önceki görsel gizlenir ve kaynağı bırakılır (eski foto sızmasın).
            image.hidden = true;
            image.removeAttribute('src');
            // Eski görselin alt metni temizlenir.
            image.alt = '';
            // Placeholder hemen görünür: görsel yüklenene kadar boşluk kalmasın.
            placeholder.hidden = false;

            // Sunucu bir görsel adresi verdiyse yükleme denenir.
            if (place.image_url) {
                // Görsel gizliyken de indirilsin: lazy yükleme hidden img'de
                // hiç başlamaz ve onload tetiklenmez.
                image.loading = 'eager';

                // Yükleme başarılı: görsel gösterilir, placeholder gizlenir.
                image.onload = function () {
                    image.hidden = false;
                    placeholder.hidden = true;
                };
                // Yükleme hatası: görsel gizli kalır, emoji placeholder görünür.
                image.onerror = function () {
                    image.hidden = true;
                    placeholder.hidden = false;
                };
                // Erişilebilirlik: ekran okuyucu için anlamlı alt metin.
                image.alt = place.name + ' fotoğrafı';
                // Yükleme son olarak tetiklenir (onload/onerror hazır olsun diye).
                image.src = place.image_url;
            }
        }

        // Kategori rozeti: emoji, etiket ve fiyat aralığı.
        setText('resultCategoryEmoji', place.category_emoji || '📍');
        setText('resultCategoryLabel', place.category_label || '');
        setText('resultPrice', place.price_label || '₺₺');
        // Şehir, mekan adı ve açıklama.
        setText('resultCity', place.city || '');
        setText('resultName', place.name || '');
        setText('resultDesc', place.description || '');
        // Kaç kez önerildiği; sayaç yoksa satır boş kalır.
        setText('resultShown', place.shown_count ? place.shown_count + ' kez önerildi' : '');
        // "Gidiyorum" sayacı; değer yoksa 0 yazılır.
        setText('goingCount', place.go_count || 0);

        // Yakınımdaki mesafe: yalnızca kullanıcı konum verdiyse gelir.
        // Mesafe satırı (li) ve metni ayrı düğümlerdir.
        var distanceLi = $('resultDistance');
        if (distanceLi) {
            // Gelen değer metin de olabilir; sayıya çevrilir.
            var km = Number(place.distance_km);
            // null/undefined değil ve gerçekten sayıysa satır gösterilir.
            if (place.distance_km !== null && place.distance_km !== undefined && !isNaN(km)) {
                // Tek ondalık + Türkçe ondalık virgülü ile biçimlenir.
                setText(
                    'resultDistanceText',
                    'Yakınında · ' + km.toFixed(1).replace('.', ',') + ' km'
                );
                // Satır görünür yapılır.
                distanceLi.hidden = false;
            } else {
                // Konum yoksa satır tamamen gizlenir.
                distanceLi.hidden = true;
            }
        }

        // Kişi başı tahmini harcama: rakam yoksa satırı hiç gösterme.
        // Harcama satırı düğümü.
        var spendLi = $('resultSpend');
        if (spendLi) {
            // Değer sayıya çevrilir (0 veya geçersizse gösterilmez).
            var spend = Number(place.spend);
            if (place.spend !== null && place.spend !== undefined && spend > 0) {
                // Türkçe binlik ayırıcı ile "~₺1.200 / kişi" biçimi.
                setText(
                    'resultSpendText',
                    '~₺' + spend.toLocaleString('tr-TR') + ' / kişi'
                );
                // Satır görünür yapılır.
                spendLi.hidden = false;
            } else {
                // Tutar yoksa satır gizlenir.
                spendLi.hidden = true;
            }
        }

        // Açık/kapalı durumu: sunucu hesaplar, kart yalnızca gösterir.
        // Durum rozeti düğümü.
        var openPill = $('resultOpen');
        if (openPill) {
            // Öncelik sunucunun open_state alanında; yoksa is_open'dan türetilir.
            var openState = place.open_state || (
                place.is_open === true ? 'open' : (place.is_open === false ? 'closed' : 'unknown')
            );
            // Bilinmiyorsa rozet hiç gösterilmez.
            openPill.hidden = openState === 'unknown';
            // "Kapanmak üzere" de açık sayılır (aynı yeşil tonu alır).
            openPill.classList.toggle('is-open', openState === 'open' || openState === 'closing');
            // Kapanmak üzere: ayrıca sarı/uyarı görünümü.
            openPill.classList.toggle('is-closing', openState === 'closing');
            // Kapalı: kırmızı/gri görünüm.
            openPill.classList.toggle('is-closed', openState === 'closed');
            // Ayrıntı metni (ör. "23:00'e kadar açık"), yoksa kısa etiket.
            setText('resultOpenText', place.open_detail || place.open_label || '');
        }

        // Mod etiketleri: "sakin", "romantik"... küçük renkli rozetler.
        // Rozetlerin kapsayıcısı.
        var moodsBox = $('resultMoods');
        if (moodsBox) {
            // Önceki karttan kalan rozetler temizlenir.
            moodsBox.innerHTML = '';
            // Her mod için yeni bir span üretilir.
            (place.mood_tags || []).forEach(function (mood) {
                // Tek rozet düğümü.
                var tag = document.createElement('span');
                tag.className = 'mood-tag';
                // Rozetin kendi rengi CSS değişkeniyle verilir.
                tag.style.setProperty('--mood', mood.color || '#4f9d8a');
                // Emoji varsa etiketin başına eklenir.
                tag.textContent = (mood.emoji ? mood.emoji + ' ' : '') + mood.label;
                // Rozet kapsayıcıya eklenir.
                moodsBox.appendChild(tag);
            });
            // Hiç rozet yoksa kapsayıcı gizlenir (boş boşluk kalmasın).
            moodsBox.hidden = moodsBox.children.length === 0;
        }

        // "Neden bu?" gerekçeleri: filtrelere göre sunucudan gelir.
        // Kutu ve içindeki liste ayrı düğümlerdir.
        var whyBox = $('resultWhy');
        var whyList = $('resultWhyList');
        if (whyBox && whyList) {
            // Önceki gerekçeler temizlenir.
            whyList.innerHTML = '';
            // Her gerekçe metni küçük bir çip olarak basılır.
            (place.match_reasons || []).forEach(function (reason) {
                // Tek gerekçe çipi.
                var chip = document.createElement('span');
                chip.className = 'why-chip';
                // Gerekçe sunucudan düz metin gelir; textContent ile güvenli.
                chip.textContent = reason;
                // Çip listeye eklenir.
                whyList.appendChild(chip);
            });
            // Gerekçe yoksa tüm kutu gizlenir.
            whyBox.hidden = whyList.children.length === 0;
        }

        // Çalışma saati
        // Saat satırı ve metni; etiket yoksa satır gizlenir.
        var hoursLi = $('resultHours');
        setText('resultHoursText', place.hours_label || '');
        if (hoursLi) hoursLi.hidden = !place.hours_label;

        // Gizli hazine etiketi
        // 1 değeri "gizli hazine" demektir; diğer tüm değerlerde etiket gizli.
        var gem = $('resultGem');
        if (gem) gem.hidden = Number(place.is_hidden_gem) !== 1;

        // Adres
        // Adres satırı; adres yoksa gizlenir.
        var addressLi = $('resultAddress');
        setText('resultAddressText', place.address || '');
        if (addressLi) addressLi.hidden = !place.address;

        // Telefon
        // Telefon satırı; numara yoksa gizlenir.
        var phoneLi = $('resultPhone');
        setText('resultPhoneText', place.phone || '');
        if (phoneLi) phoneLi.hidden = !place.phone;

        // Harita
        // Harita düğmesi; bağlantı yoksa '#' ile etkisiz bırakılır.
        var mapBtn = $('resultMap');
        if (mapBtn) mapBtn.href = place.map_href || '#';

        // Instagram
        // Instagram bağlantısı yalnızca kullanıcı adı varsa gösterilir.
        var insta = $('resultInstagram');
        if (insta) {
            if (place.instagram) {
                // Kullanıcı adı URL parçası olarak kodlanır (özel karakter güvenliği).
                insta.href = 'https://instagram.com/' + encodeURIComponent(place.instagram);
                // Bağlantı görünür yapılır.
                insta.hidden = false;
            } else {
                // Hesap yoksa gizlenir ve eski href temizlenir.
                insta.hidden = true;
                insta.removeAttribute('href');
            }
        }

        // Favori düğmesi durumu
        // aria/title etiketleri mevcut favori durumuna göre güncellenir.
        syncFavButton(place);

        // Gidiyorum düğmesi durumu
        // Daha önce işaretlendiyse "yapıldı" görünümü verilir.
        var goingBtn = $('goingBtn');
        if (goingBtn) {
            goingBtn.classList.toggle('is-done', hasGoing(place.id));
            // Kart çizildiğinde düğme yeniden kullanılabilir olmalı.
            goingBtn.disabled = false;
        }

        // Kartı göster ve giriş animasyonunu yeniden başlat.
        // Sınıfı kaldırıp reflow zorluyoruz; aksi halde tarayıcı aynı
        // animasyonu ikinci kez çalıştırmaz.
        // Kart görünür yapılır.
        result.hidden = false;
        // "Henüz seçim yok" boş durumu varsa gizlenir.
        var empty = $('emptyState');
        if (empty) empty.hidden = true;

        // Giriş animasyonu sınıfı sökülür.
        result.classList.remove('is-enter');
        // offsetWidth okuması senkron reflow tetikler: animasyon sıfırlanır.
        void result.offsetWidth;
        // Sınıf yeniden eklenir: animasyon baştan oynar.
        result.classList.add('is-enter');

        // "Son seçimler" şeridi kartta duran mekanı göstermez.
        renderRecent();
    }

    // Favori düğmesinin erişilebilirlik etiketlerini mevcut duruma göre ayarlar.
    function syncFavButton(place) {
        // Düğme ve mekan verisi yoksa iş yapılmaz.
        var btn = $('favBtn');
        if (!btn || !place) return;

        // Mekan favorilerde mi?
        var isFav = favorites.has(place.id);
        // Ekran okuyucuya açık/kapalı durumu bildirilir.
        btn.setAttribute('aria-pressed', isFav ? 'true' : 'false');
        // Ekran okuyucu etiketi: yapılacak eylemi anlatır.
        btn.setAttribute('aria-label', isFav ? 'Favorilerden çıkar' : 'Favorilere ekle');
        // Fare üzerine gelince görünen ipucu metni.
        btn.setAttribute('title', isFav ? 'Favorilerden çıkar' : 'Favorilere ekle');
    }

    /* --------------------------- SON SEÇİMLER ---------------------------- */
    // Yalnızca bu oturumda gerçekten atılan zarlar burada tutulur. Sayfa
    // yenilenince liste sıfırlanır; kalıcı bir "geçmiş" izlenimi vermeyiz.
    // Bellekte tutulacak en fazla kayıt (karttaki 1 + şeritteki 3).
    var RECENT_KEEP = 4; // 1'i kartta göründüğü için 3 tanesi şeritte kalır
    // Oturum içi son seçimler (en yeni başta).
    var recentPlaces = [];

    // Yeni seçilen mekanı listenin başına alır, tekrarları temizler.
    function remember(place) {
        // Geçersiz kayıtlar yok sayılır.
        if (!place || place.id == null) return;

        // Aynı mekan daha önce eklendiyse önce çıkarılır (tekrar olmasın).
        recentPlaces = recentPlaces.filter(function (item) {
            return Number(item.id) !== Number(place.id);
        });
        // En yeni kayıt başa eklenir.
        recentPlaces.unshift(place);
        // Liste sabit uzunlukta tutulur.
        recentPlaces = recentPlaces.slice(0, RECENT_KEEP);

        // Şerit hemen güncellenir.
        renderRecent();
    }

    // "Son seçimler" şeridini (en fazla 3 düğme) yeniden çizer.
    function renderRecent() {
        // Şerit kutusu ve içindeki liste.
        var box = $('recent');
        var list = $('recentList');
        // İkisi de yoksa çizim yapılmaz.
        if (!box || !list) return;

        // Kartta duran mekanın id'si; kart yoksa 0 (hiçbir id ile eşleşmez).
        var currentId = $('result') ? Number($('result').dataset.placeId || 0) : 0;

        // Kartta duran mekan şeritte tekrar etmesin.
        // Kalanlardan ilk 3 tanesi gösterilir.
        var items = recentPlaces.filter(function (place) {
            return Number(place.id) !== currentId;
        }).slice(0, 3);

        // Önceki düğmeler temizlenir.
        list.innerHTML = '';
        // Gösterilecek kayıt yoksa şerit tamamen gizlenir.
        if (items.length === 0) {
            box.hidden = true;
            return;
        }

        // Her kayıt için tıklanabilir bir düğme üretilir.
        items.forEach(function (place) {
            // Düğme: klavye ile de erişilebilir olması için button kullanılır.
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'recent__item';
            // id, tıklama dinleyicisinin mekanı bulması için saklanır.
            btn.dataset.id = place.id;
            // İpucu metni: "X kartını göster".
            btn.title = place.name + ' kartını göster';

            // Kategori emojisi (renkli daire içinde).
            var emoji = document.createElement('span');
            emoji.className = 'recent__emoji';
            // Arka plan rengi kategori rengine bağlanır (yoksa CSS varsayılanı).
            emoji.style.setProperty('--cat', place.category_color || '');
            // Emoji sırası: kategori → mekan → pin.
            emoji.textContent = place.category_emoji || place.emoji || '📍';

            // Sağdaki metin bloğu (ad + şehir/fiyat).
            var copy = document.createElement('span');
            copy.className = 'recent__copy';

            // Mekan adı.
            var name = document.createElement('span');
            name.className = 'recent__name';
            name.textContent = place.name || '';

            // Alt bilgi: şehir ve fiyat etiketi " · " ile birleştirilir.
            var meta = document.createElement('span');
            meta.className = 'recent__meta';
            meta.textContent = [place.city, place.price_label]
                .filter(function (part) { return !!part; }) // boş parçalar atılır
                .join(' · ');

            // Parçalar DOM ağacına sırayla eklenir.
            copy.appendChild(name);
            copy.appendChild(meta);
            btn.appendChild(emoji);
            btn.appendChild(copy);
            list.appendChild(btn);
        });

        // En az bir düğme varsa şerit görünür yapılır.
        box.hidden = false;
    }

    // Şeritten bir mekana tıklanınca kart yeniden çizilir; sunucuya istek
    // gitmez, "kez önerildi" sayacı artmaz. main.js durumu bu olayla
    // günceller (paylaş / gidiyorum / favori doğru mekana bağlı kalsın).
    // Tek bir delege dinleyici: düğmeler her çizimde yeniden üretildiği için
    // her birine ayrı listener eklemek yerine document dinlenir.
    document.addEventListener('click', function (event) {
        // Tıklanan düğüm.
        var target = event.target;
        // Metin düğümü gibi closest'ı olmayan hedefler güvenle atlanır.
        if (!target || !target.closest) return;

        // Tıklama bir "son seçim" düğmesine mi denk geldi?
        var btn = target.closest('.recent__item');
        if (!btn) return;

        // Düğmedeki id sayıya çevrilir.
        var id = Number(btn.dataset.id);
        // Bellekteki kayıtlardan eşleşen mekan aranır.
        var place = null;
        for (var i = 0; i < recentPlaces.length; i++) {
            if (Number(recentPlaces[i].id) === id) {
                place = recentPlaces[i];
                break;
            }
        }
        // Kayıt bulunamadıysa (ör. liste bu arada değiştiyse) çıkılır.
        if (!place) return;

        // Kart, sunucuya gitmeden bu mekanla yeniden çizilir.
        render(place);

        // main.js'e "hatırlanan mekan seçildi" olayı yayılır; üst durum eşitlenir.
        document.dispatchEvent(new CustomEvent('nereye:recall', {
            detail: { place: place }
        }));

        // Alt durum satırına seçim bilgisi yazılır.
        var status = $('pickStatus');
        if (status) {
            status.textContent = place.name + ' seçildi · ' + (place.city || '');
        }

        // Dar ekranda kart yukarıda kalır: kullanıcıyı ona geri getir.
        if (window.innerWidth < 1024) {
            // Kaydırılacak kart.
            var result = $('result');
            if (result) {
                // Hareket azaltma tercihine göre yumuşak veya ani kaydırma.
                result.scrollIntoView({
                    behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches
                        ? 'auto'
                        : 'smooth',
                    // Mümkün olan en az kaydırma yapılır.
                    block: 'nearest'
                });
            }
        }
    });

    // Modülün genel yüzeyi: diğer scriptler yalnızca bunlara erişir.
    window.NereyeCard = {
        // Kartı çiz.
        render: render,
        // Favori düğmesini güncelle.
        syncFavButton: syncFavButton,
        // Favori API'si.
        favorites: favorites,
        // "Gidiyorum" sorgusu ve kaydı.
        hasGoing: hasGoing,
        addGoing: addGoing,
        // Son seçimlere ekleme.
        remember: remember
    };
})();
