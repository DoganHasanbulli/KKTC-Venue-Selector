/**
 * ============================================================================
 *  assets/js/reel.js  —  SLOT MAKİNESİ ANİMASYONU (3B TAMBUR)
 * ============================================================================
 *  İsim şeridini gerçek bir slot makinesi gibi döndürür:
 *
 *    1. RÜZGÂR    : Şerit hafifçe yukarı çekilir (gerilme hissi).
 *    2. DÖNÜŞ     : requestAnimationFrame ile hızlanıp yavaşlar; her karede
 *                   hız CSS değişkenine (--reel-vel) yazılır. Işık çizgileri
 *                   bu değerle parlar, hız azaldıkça söner.
 *    3. TAMBUR    : Merkeze yakın isimler düz, uzaktakiler perspektifle
 *                   hem geriye (translateZ) hem yana yatıp küçülür ve
 *                   bulanıklaşır → gerçek silindir etkisi.
 *    4. TIK       : Son yavaşlamada şerit her isim sınırını geçtiğinde
 *                   kısa bir "tık" enerjisi (--reel-tick) yayılır; orta
 *                   hat ve ışıma bu enerjiyle nabız gibi atar.
 *    5. SEKME     : Şerit kazananın bir tık ötesine taşıp geri oturur
 *                   (yay etkisi). "Tak" hissi buradan gelir.
 *    6. IŞIMA     : Kazanan isim büyüyüp altın rengiyle parlar; pencere
 *                   flaş atar, orta çizgiler alev alır, üzerinden ışık
 *                   süpürmesi geçer.
 *
 *  Kullanım:
 *      await window.playReel(trackEl, isimler, kazananIsim);
 *
 *  ÖNEMLİ DAYANIKLILIK NOTU:
 *  Tarayıcı sekmesi arka plandaysa veya pencere küçültülmüşse
 *  requestAnimationFrame hiç çalışmaz. Eski sürümde bu durumda Promise
 *  asla çözülmüyor, arayüz "Şans makinesi dönüyor…" yazısında kilitli
 *  kalıyordu. Artık iki güvence var:
 *    1. Sayfa görünmüyorsa animasyon hiç başlatılmaz, sonuç anında basılır.
 *    2. Her durumda süre kadar bekleyen bir zamanlayıcı Promise'i kapatır.
 *
 *  BÖLÜM HARİTASI:
 *    • Sabitler ......... şerit adımı ve pencere yarısı (ölçü birimleri)
 *    • Yardımcılar ...... hareket tercihi, isim kutusu, yavaşlama eğrisi
 *    • Tambur boyama .... paintDrum / clearDrum (3B perspektif)
 *    • playReel ......... hazırlık → settle → güvence zamanlayıcısı →
 *                         frame (dönüş) → land (sekmeli duruş)
 *    • Dışa aktarma ..... window.playReel köprüsü
 *    • Boştaki tambur ... paintIdle (sayfa açılışında statik görünüm)
 *
 *  CSS ile sözleşme: her .reel__item 56px yüksekliğinde olmalı.
 * ============================================================================
 */
(function () {
    'use strict';

    // Bir ismin şerit üzerindeki dikey adımı (px). CSS'teki .reel__item
    // yüksekliğiyle birebir aynı olmak zorunda; hesap buna dayanır.
    var ITEM_HEIGHT = 56;
    // Görünür pencerenin merkezden yarı yüksekliği. Bu sınırın dışındaki
    // isimler 3B efektten muaf tutulur (ekranda zaten görünmezler).
    var WINDOW_HALF = 84; // .reel-window yüksekliğinin yarısı (168 / 2)

    // Hareket azaltma tercihi her çağrıda yeniden okunur; kullanıcı ayarı
    // sayfa açıkken de değiştirebilir.
    function prefersReducedMotion() {
        // İşletim sistemi/tarayıcı "hareketi azalt" ayarını sorgular.
        return window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    }

    // Şeritteki tek bir isim kutusunu üretir: sınıf + güvenli metin.
    function makeItem(name) {
        // Yeni bir div düğümü oluşturulur (henüz DOM'a eklenmez).
        var item = document.createElement('div');
        // CSS'teki tambur satırı görünümünü veren sınıf.
        item.className = 'reel__item';
        // textContent kullanılır: sunucudan gelen ad HTML olarak yorumlanmaz.
        item.textContent = name;
        return item;
    }

    // easeOutCubic: hızlı fırlar, son çeyrekte okunur bir tempoyla yavaşlar.
    // (Quint'in kuyruğu neredeyse duruyordu; şerit "takılmış" gibi
    // görünüyordu. Cubic daha dengeli bir slot ritmi verir.)
    function easeOutCubic(t) {
        // t: 0 → 1 ilerleme oranı; çıktı da 0 → 1 aralığında kalır.
        return 1 - Math.pow(1 - t, 3);
    }

    /**
     * Tambur boyaması.
     *
     * Her ismin pencere merkezine uzaklığı (d) hesaplanır. Merkezdekiler
     * düz durur; üsttekiler öne, alttakiler arkaya yatar. Uzaklaşan isim
     * küçülür, soluklaşır ve hafifçe bulanıklaşır. Böylece düz bir şerit
     * değil, dönen bir silindir görünür.
     *
     * Yalnızca görünen ~4 isme dokunulur; diğerleri bir kez sıfırlanır.
     * (Her karede 24 isme stil yazmak gereksiz maliyet olurdu.)
     *
     * @param {HTMLElement[]} items  Şeritteki isim kutuları
     * @param {number}        offset Şeridin anlık translateY değeri (negatif)
     */
    function paintDrum(items, offset) {
        // Tüm isimler taranır; sadece pencereye yakın olanlar biçimlendirilir.
        for (var i = 0; i < items.length; i++) {
            // Sıradaki isim kutusu.
            var item = items[i];
            // Merkeze göre dikey uzaklık: ismin taban konumu + şerit kayması.
            var d = i * ITEM_HEIGHT + offset;
            // Yön bilgisini atıp yalnızca büyüklükle çalışmak için mutlak değer.
            var abs = Math.abs(d);

            // Pencere sınırının epey dışında kalan isimler: efekt gerekmez.
            if (abs > WINDOW_HALF + 14) {
                // Daha önce boyanmışsa tek seferlik temizlik yapılır.
                if (item.dataset.drum === '1') {
                    // Satır içi stiller kaldırılır → CSS varsayılanına dönüş.
                    item.style.transform = '';
                    item.style.opacity = '';
                    item.style.filter = '';
                    // "Boyanmadı" işareti; sonraki karelerde tekrar temizlik olmasın.
                    item.dataset.drum = '0';
                }
                // Bu isim için yapılacak başka iş yok, sonrakine geçilir.
                continue;
            }

            // 0 → 1 arası etki oranı: merkezde 0, pencere kenarında 1.
            var k = Math.min(1, abs / WINDOW_HALF);
            // Silindir yatış açısı: uzaklaştıkça ±54°'ye kadar döner.
            var angle = (d / WINDOW_HALF) * 54;
            // Gerçek derinlik: merkezden uzaklaşan isim geriye gider, perspektif
            // onu kendiliğinden küçültür. scale() yalnızca perspektifin
            // desteklenmediği durumlar için küçük bir yedek.
            var depth = -k * 66;
            // Perspektif yedeği: en fazla %4 küçülme (abartısız).
            var scale = 1 - k * 0.04;

            // Üç dönüşüm tek transform'da birleştirilir (daha az stil yazımı).
            item.style.transform =
                'translateZ(' + depth.toFixed(1) + 'px) rotateX(' + angle.toFixed(2) + 'deg) scale(' + scale.toFixed(3) + ')';
            // Uzaklaşan isim soluklaşır (kenarda ~%42 opaklık).
            item.style.opacity = (1 - k * 0.58).toFixed(3);
            // Bulanıklık karesel artar: kenarlar yumuşak, merkez net kalır.
            item.style.filter = 'blur(' + (k * k * 1.2).toFixed(2) + 'px)';
            // "Bu isim boyandı" işareti; temizliğin gerekli olup olmadığını belirler.
            item.dataset.drum = '1';
        }
    }

    /** Dönüş bitince tüm satır içi stilleri temizler (kazanan düzgün dursun). */
    function clearDrum(items) {
        // Şeritteki her isim kontrol edilir.
        for (var i = 0; i < items.length; i++) {
            // Kontrol edilecek isim kutusu.
            var item = items[i];
            // Yalnızca paintDrum tarafından boyanmış olanlar temizlenir.
            if (item.dataset.drum === '1') {
                // Efekt kaynaklı satır içi stiller sıfırlanır.
                item.style.transform = '';
                item.style.opacity = '';
                item.style.filter = '';
                // İşaret sıfırlanır ki ileride yeniden boyanabilsin.
                item.dataset.drum = '0';
            }
        }
    }

    /**
     * @param {HTMLElement} track   İçine isimlerin basılacağı şerit
     * @param {string[]}    names   Sunucudan gelen isim havuzu
     * @param {string}      winner  Seçilen mekanın adı
     * @param {{count?:number,duration?:number}} [options]
     * @returns {Promise<void>} Her koşulda çözülür; arayüzü asla kilitlemez.
     */
    function playReel(track, names, winner, options) {
        // Dışarıya verilen söz: animasyon bitince ya da vazgeçilince çözülür.
        return new Promise(function (resolve) {
            // Şerit yoksa yapılacak animasyon da yok; hemen bitir.
            if (!track) {
                resolve();
                return;
            }

            // Seçenekler verilmediyse boş nesneyle devam edilir.
            options = options || {};
            // Kaç rastgele isim gösterileceği (varsayılan 24).
            var count = options.count || 24;
            // Toplam dönüş süresi (ms); varsayılan 1650 ms.
            var duration = options.duration || 1650;

            // Işık/flaş efektleri pencerede yaşar; şerit onun çocuğudur.
            var win = track.closest('.reel-window');

            // Havuzdan kazanan isim çıkarılır: aynı isim iki kez görünmesin.
            var pool = (names || []).filter(function (name) {
                return name && name !== winner;
            });

            // Önceki turdan kalan isimler ve dönüş durumu temizlenir.
            track.innerHTML = '';
            track.classList.remove('is-spinning');
            // Şerit başlangıç konumuna alınır (üstteki ilk isim görünür).
            track.style.transform = 'translate3d(0,0,0)';

            // Pencere varsa önceki iniş efektleri ve enerji değişkenleri sıfırlanır.
            if (win) {
                win.classList.remove('is-landed');
                win.style.setProperty('--reel-vel', '0');
                win.style.setProperty('--reel-tick', '0');
            }

            // Rastgele isimlerle şerit doldurulur (havuz boşsa kazanan yazılır).
            for (var i = 0; i < count; i++) {
                // Havuzdan rastgele bir isim; havuz boşsa kazanan kullanılır.
                var randomName = pool.length
                    ? pool[Math.floor(Math.random() * pool.length)]
                    : winner;
                // Üretilen kutu şeride eklenir.
                track.appendChild(makeItem(randomName));
            }
            // En sona kazanan isim eklenir: dönüş onun üzerinde durur.
            track.appendChild(makeItem(winner));

            // NodeList'i diziye çevirir; döngülerde indeksle erişim kolaylaşır.
            var items = Array.prototype.slice.call(track.children);
            // Son eleman = kazanan satırı (ışıma efekti buna uygulanır).
            var lastItem = items[items.length - 1];
            // Şeridin durması gereken nihai kayma değeri: kazanan merkeze gelir.
            var finalOffset = -count * ITEM_HEIGHT;

            // Aynı anda iki kez sonuçlanmayı önleyen kilit (rAF + güvence yarışı).
            var settled = false;
            // Animasyonu son durumuna getirip Promise'i kapatan ortak fonksiyon.
            function settle() {
                // Zaten sonuçlandıysa tekrar iş yapılmaz (idempotent).
                if (settled) return;
                // Kilidi hemen kapat: bundan sonraki çağrılar yok sayılır.
                settled = true;
                // Bekleyen güvence zamanlayıcısı artık gereksiz.
                window.clearTimeout(guard);

                // Şerit tam olarak kazananın hizasına oturtulur.
                track.style.transform = 'translate3d(0,' + finalOffset + 'px,0)';
                // Dönüş sınıfı kaldırılır (CSS yan efektleri durur).
                track.classList.remove('is-spinning');
                // Tambur perspektifi temizlenir; kazanan düz ve net görünür.
                clearDrum(items);

                // Pencereye iniş sınıfı eklenir, enerji değişkenleri sıfırlanır.
                if (win) {
                    win.style.setProperty('--reel-vel', '0');
                    win.style.setProperty('--reel-tick', '0');
                    win.classList.add('is-landed');
                }

                // Kazanan satır altın ışıma sınıfını alır.
                lastItem.classList.add('is-winner');
                // Kazanan adı DOM'a işaret olarak yazılır (dışarıdan okunabilsin).
                track.dataset.winner = winner;
                // Bekleyen çağrıya "bitti" bilgisi verilir.
                resolve();
            }

            // Güvence zamanlayıcısının kimliği; settle içinde iptal edilir.
            var guard = null;

            // Sekme görünmüyorsa veya hareket azaltma açıksa animasyon yok.
            if (prefersReducedMotion() || document.hidden) {
                // Sonuç doğrudan son konuma taşınır (animasyonsuz).
                track.style.transform = 'translate3d(0,' + finalOffset + 'px,0)';
                // Kazanan yine işaretlenir ki görsel sonuç aynı olsun.
                lastItem.classList.add('is-winner');
                // Pencereye iniş sınıfı verilir (ışıma CSS'i devreye girer).
                if (win) win.classList.add('is-landed');
                // Animasyon kurulmadığı için Promise burada kapatılır.
                resolve();
                return;
            }

            // Güvence zamanlayıcısı: rAF bir sebeple durursa bile Promise
            // en geç toplam süre + pay içinde kapanır ve sonuç görünür.
            guard = window.setTimeout(settle, duration + 900);

            // CSS'e "dönüyor" bilgisi: ışık çizgileri ve kenar efektleri açılır.
            track.classList.add('is-spinning');

            // İlk karenin zaman damgası; null iken animasyon saati kurulmamıştır.
            var startedAt = null;
            // Hız hesabı için önceki karenin zaman damgası.
            var lastNow = 0;
            // Hız hesabı için önceki karenin kayma değeri.
            var lastOffset = 0;
            // Son isim sınırı ve "tık" enerjisi: yalnızca yavaşlama fazında
            // üretilir; hızlı dönüşte sürekli parlama olmasın.
            var lastTickIndex = -1;
            // Son tık zamanı: iki tık arasında en az 100 ms bırakmak için.
            var lastTickAt = -1000;
            // Tık enerjisi 1'e fırlar, her karede sönerek 0'a iner.
            var tickEnergy = 0;

            // Ana dönüş döngüsü: tarayıcı her karede çağırır.
            function frame(now) {
                // Animasyon başka yoldan bittiyse döngü sessizce kesilir.
                if (settled) return;

                // İlk karede saat başlatılır; aksi halde geçen süre hesaplanamaz.
                if (startedAt === null) {
                    startedAt = now;
                    lastNow = now;
                }

                // 0 → 1 arası normalize edilmiş süre (dönüşün ilerlemesi).
                var t = (now - startedAt) / duration;
                // Şeridin o karedeki dikey kayma değeri.
                var offset;

                // İlk %9'luk dilim: rüzgâr/gerilme fazı.
                if (t < 0.09) {
                    // RÜZGÂR: şerit hafifçe yukarı gerilir ve geri bırakılır.
                    var w = t / 0.09;
                    // Sinüs yarım dalgası: 0'dan -12px'e çıkıp geri döner.
                    offset = -12 * Math.sin(Math.PI * w);
                } else {
                    // Kalan %91: hızlı açılış, sonra yavaşlayan esas dönüş.
                    var p = Math.min(1, (t - 0.09) / 0.91);
                    // Easing ile hedef konuma doğru ilerlenir.
                    offset = finalOffset * easeOutCubic(p);
                }

                // Şerit konumu GPU dostu translate3d ile yazılır.
                track.style.transform = 'translate3d(0,' + offset.toFixed(2) + 'px,0)';
                // Görünen isimlere silindir perspektifi uygulanır.
                paintDrum(items, offset);

                // Kare süresi (ms); sıfıra bölmeyi önlemek için en az 1.
                var dt = Math.max(1, now - lastNow);
                // Anlık hız: px/ms cinsinden kayma değişimi.
                var speed = Math.abs(offset - lastOffset) / dt;

                // İsim sınırı geçildi mi? Hızlıyken sürekli parlama olmasın diye
                // yalnızca ivme düştükten sonra ve en az 100 ms arayla tık üret.
                var tickIndex = Math.floor(Math.abs(offset) / ITEM_HEIGHT);
                // Yeni bir isim sınırına geçildiyse tık adayı doğar.
                if (tickIndex !== lastTickIndex) {
                    // Sınır indeksi güncellenir (aynı sınırda tekrar tık olmasın).
                    lastTickIndex = tickIndex;
                    // Yeterince yavaş ve son tıktan 100 ms geçtiyse tık verilir.
                    if (speed < 1 && now - lastTickAt > 100) {
                        lastTickAt = now;
                        // Enerji tepe değere çıkarılır; aşağıda söndürülür.
                        tickEnergy = 1;
                    }
                }
                // Enerji her karede azalır → ışıma kısa bir nabız gibi atar.
                tickEnergy = Math.max(0, tickEnergy - dt / 140);

                // Hız ve tık enerjisi CSS değişkenlerine yazılır (0..1 aralığı).
                if (win) {
                    // Hız 0.85 px/ms'de doyar; üstünde ışık tam parlak kalır.
                    win.style.setProperty('--reel-vel', Math.min(1, speed / 0.85).toFixed(3));
                    // Anlık tık enerjisi (orta hat ve ışıma bunu kullanır).
                    win.style.setProperty('--reel-tick', tickEnergy.toFixed(3));
                }

                // Bir sonraki karenin hız hesabı için değerler saklanır.
                lastOffset = offset;
                lastNow = now;

                // Süre dolmadıysa bir sonraki kare istenir.
                if (t < 1) {
                    requestAnimationFrame(frame);
                } else {
                    // Süre doldu: sekmeli duruş fazına geçilir.
                    land(now);
                }
            }

            // SEKMELİ DURUŞ: kazananın bir tık ötesine taşıp geri oturur.
            // Genlik zamanla söner; son karede tam olarak finalOffset'e iner.
            function land(now) {
                // Sekme animasyonunun başlangıç zamanı.
                var start = now;
                // Sekme süresi (ms): kısa, tek bir "tak" hissi.
                var span = 300;

                // Sekme döngüsü: sönümlü sinüs ile ileri-geri salınım.
                function bounce(stamp) {
                    // İniş başka yoldan tamamlandıysa döngü kesilir.
                    if (settled) return;

                    // 0 → 1 arası sekme ilerlemesi.
                    var t = Math.min(1, (stamp - start) / span);
                    // Sönüm katsayısı: kareli azalma, salınımı hızla bitirir.
                    var decay = Math.pow(1 - t, 2);
                    // 3 yarım dalga + azalan genlik → "tak-tak-tak" hissi.
                    var extra = -Math.sin(Math.PI * 3 * t) * 14 * decay;
                    // Nihai konum + sekme sapması.
                    var offset = finalOffset + extra;

                    // Şerit sekme konumuna taşınır.
                    track.style.transform = 'translate3d(0,' + offset.toFixed(2) + 'px,0)';
                    // Tambur perspektifi sekmeyle birlikte güncellenir.
                    paintDrum(items, offset);

                    // Pencere enerjileri sekme sönümüne bağlanır.
                    if (win) {
                        // Hız ışıması sönümle birlikte solar.
                        win.style.setProperty('--reel-vel', (decay * 0.55).toFixed(3));
                        // Sekmenin her tepe noktasında hat bir kez daha atar:
                        // makine yerine otururken "tak-tak-tak" hissi.
                        var tickPulse = Math.pow(1 - t, 1.6) * Math.abs(Math.sin(Math.PI * 3 * t));
                        // Nabız enerjisi CSS'e yazılır.
                        win.style.setProperty('--reel-tick', tickPulse.toFixed(3));
                    }

                    // Sekme bitmediyse devam edilir.
                    if (t < 1) {
                        requestAnimationFrame(bounce);
                    } else {
                        // Sekme tamamlandı: kesin sonuç uygulanır.
                        settle();
                    }
                }

                // Sekme döngüsü ilk kareden başlatılır.
                requestAnimationFrame(bounce);
            }

            // Ana dönüş döngüsü ilk kareden başlatılır.
            requestAnimationFrame(frame);
        });
    }

    // Modülün tek genel kapısı: main.js bu fonksiyonu çağırır.
    window.playReel = playReel;

    /* --------------------------- BOŞTAKİ TAMBUR --------------------------- */
    // Sunucudan gelen statik isimler düz bir liste gibi durmasın: sayfa
    // açılır açılmaz tambur perspektifi uygulanır. İlk isim tam merkezde,
    // altındaki isim yatık ve soluk görünür.
    function paintIdle() {
        // Statik şerit öğesi; yoksa yapılacak bir şey yok.
        var track = document.getElementById('reelTrack');
        // Şerit yoksa veya dönüş sürüyorsa karışmayız (animasyonun işi bozulmasın).
        if (!track || track.classList.contains('is-spinning')) return;
        // Kayma 0 kabul edilir: ilk isim merkezde, diğerleri uzaklaşarak yatar.
        paintDrum(Array.prototype.slice.call(track.children), 0);
    }

    // DOM hazır değilse bekle, hazırsa hemen boş tamburu boya.
    if (document.readyState === 'loading') {
        // HTML ayrıştırması bitince tek seferlik boyama yapılır.
        document.addEventListener('DOMContentLoaded', paintIdle);
    } else {
        // script sona eklendiğinde DOM zaten hazırdır: gecikmeden boya.
        paintIdle();
    }
})();
