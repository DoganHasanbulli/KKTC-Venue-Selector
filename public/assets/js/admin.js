/**
 * ============================================================================
 *  assets/js/admin.js  —  YÖNETİM PANELİ DAVRANIŞLARI
 * ============================================================================
 *  Bu dosya yalnızca yönetim panelinde (ve giriş ekranında) çalışır.
 *  Ana sayfadaki main.js'ten bağımsızdır; bu yüzden ihtiyaç duyduğu her
 *  davranışı kendi içinde tanımlar.
 *
 *  Görevleri:
 *    1) Mobil menü (sidebar) aç/kapat
 *    2) Aydınlık / karanlık tema değişimi
 *    3) Silme gibi işlemlerde onay penceresi
 *    4) Uyarı kutularını kapatma ve otomatik gizleme
 *    5) Şifre göster / gizle
 *    6) Fotoğraf sürükle-bırak, önizleme ve boyut kontrolü
 *    7) Açıklama karakter sayacı
 *    8) Emoji seçici
 *    9) Listeden yayın durumunu anında değiştiren switch'ler (fetch + CSRF)
 *   10) İşlem sonuçlarını gösteren toast bildirimleri
 *
 *  Bağımlılık yoktur. CSRF token'ı <meta name="csrf-token"> etiketinden,
 *  uygulama kökü ise <body data-base="..."> özniteliğinden okunur.
 * ============================================================================
 */
(function () {
    'use strict';

    /* --------------------------- KÜÇÜK YARDIMCILAR ------------------------ */

    /** Tek eleman seçici. */
    function $(selector, scope) {
        return (scope || document).querySelector(selector);
    }

    /** Birden fazla elemanı gerçek dizi olarak döndürür. */
    function $$(selector, scope) {
        return Array.prototype.slice.call((scope || document).querySelectorAll(selector));
    }

    /** Uygulama kökü: "/altdizin" veya boş string. */
    function baseUrl() {
        var base = (document.body && document.body.dataset.base) || '';
        return base.replace(/\/+$/, '');
    }

    /** Panel içi bir yola tam URL üretir. */
    function adminUrl(path) {
        return baseUrl() + '/admin/' + String(path).replace(/^\/+/, '');
    }

    /** HTML kaçışı — kullanıcı verisini innerHTML'e koyarken gerekli. */
    function escapeHtml(value) {
        return String(value == null ? '' : value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    /* ------------------------------- TOAST -------------------------------- */

    var TOAST_ICONS = { success: 'check', error: 'alert', info: 'info' };

    /**
     * Sağ altta kısa süreli bildirim gösterir.
     * İkonlar sayfadaki SVG sprite'ından (#i-check vb.) alınır.
     */
    function toast(message, type) {
        type = type || 'info';

        var stack = $('#toasts');
        if (!stack) {
            // Giriş ekranında toast kutusu yok; gerektiğinde oluştur.
            stack = document.createElement('div');
            stack.className = 'toast-stack';
            stack.id = 'toasts';
            stack.setAttribute('aria-live', 'polite');
            document.body.appendChild(stack);
        }

        var box = document.createElement('div');
        box.className = 'toast toast--' + type;
        box.setAttribute('role', 'status');

        var svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        svg.setAttribute('class', 'icon');
        svg.setAttribute('aria-hidden', 'true');
        var use = document.createElementNS('http://www.w3.org/2000/svg', 'use');
        use.setAttribute('href', '#i-' + (TOAST_ICONS[type] || 'info'));
        svg.appendChild(use);

        var text = document.createElement('span');
        text.textContent = String(message == null ? '' : message);

        box.appendChild(svg);
        box.appendChild(text);
        stack.appendChild(box);

        window.setTimeout(function () {
            box.classList.add('is-leaving');
            window.setTimeout(function () {
                box.remove();
            }, 320);
        }, 3800);
    }

    // Diğer betikler de aynı bildirimi kullanabilsin.
    window.NereyeAdminToast = toast;

    /* --------------------------------- TEMA ------------------------------- */

    function currentTheme() {
        return document.documentElement.dataset.theme === 'light' ? 'light' : 'dark';
    }

    function applyTheme(theme, persist) {
        document.documentElement.dataset.theme = theme;

        if (persist) {
            try {
                localStorage.setItem('nereye-theme', theme);
            } catch (error) {
                /* Gizli mod / depolama kapalı olabilir; yoksay. */
            }
        }

        var meta = $('meta[name="theme-color"]');
        if (meta) {
            meta.setAttribute('content', theme === 'light' ? '#f4f0e9' : '#07090f');
        }
    }

    function initTheme() {
        // Sayfa açılışında kayıtlı temayı uygula (head içindeki küçük
        // betik zaten yapıyor; burası yine de güvenli bir tekrar).
        applyTheme(currentTheme(), false);

        var btn = $('#adminThemeToggle');
        if (!btn) return;

        btn.setAttribute('aria-pressed', currentTheme() === 'light' ? 'true' : 'false');

        btn.addEventListener('click', function () {
            var next = currentTheme() === 'light' ? 'dark' : 'light';
            applyTheme(next, true);
            btn.setAttribute('aria-pressed', next === 'light' ? 'true' : 'false');
        });
    }

    /* ------------------------------- SIDEBAR ------------------------------ */

    function initSidebar() {
        var shell = $('#adminShell');
        var toggle = $('#sidebarToggle');
        var overlay = $('#sidebarOverlay');

        if (!shell || !toggle) return;

        var mobile = window.matchMedia('(max-width: 1024px)');

        function setOpen(open) {
            shell.classList.toggle('is-open', open);
            if (overlay) overlay.classList.toggle('is-open', open);
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            toggle.setAttribute('aria-label', open ? 'Menüyü kapat' : 'Menüyü aç');
            document.body.style.overflow = open && mobile.matches ? 'hidden' : '';
        }

        toggle.addEventListener('click', function () {
            setOpen(!shell.classList.contains('is-open'));
        });

        if (overlay) {
            overlay.addEventListener('click', function () {
                setOpen(false);
            });
        }

        // Menüdeki bir bağlantıya tıklanınca mobil menüyü kapat.
        $$('.admin-nav__link', shell).forEach(function (link) {
            link.addEventListener('click', function () {
                if (mobile.matches) setOpen(false);
            });
        });

        // Escape tuşu ve masaüstüne geçiş menüyü kapatır.
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && shell.classList.contains('is-open')) {
                setOpen(false);
            }
        });

        var onBreakpoint = function () {
            if (!mobile.matches) setOpen(false);
        };

        if (typeof mobile.addEventListener === 'function') {
            mobile.addEventListener('change', onBreakpoint);
        } else if (typeof mobile.addListener === 'function') {
            mobile.addListener(onBreakpoint);
        }

        setOpen(false);
    }

    /* --------------------------- ONAY PENCERESİ --------------------------- */

    /**
     * data-confirm taşıyan formlar gönderilmeden önce kullanıcıdan onay ister.
     * Örnek: <form data-confirm="Silmek istediğine emin misin?">
     */
    function initConfirmations() {
        document.addEventListener('submit', function (event) {
            var form = event.target;
            if (!form || form.tagName !== 'FORM') return;

            var message = form.getAttribute('data-confirm');
            if (!message) return;

            if (!window.confirm(message)) {
                event.preventDefault();
                event.stopImmediatePropagation();
                return;
            }

            // Çift tıklama ile iki kez gönderimi engelle.
            var submitter = event.submitter || $('button[type="submit"], input[type="submit"]', form);
            if (submitter) {
                window.setTimeout(function () {
                    submitter.disabled = true;
                    submitter.classList.add('is-loading');
                }, 0);
            }
        });
    }

    /* ----------------------------- UYARILAR ------------------------------- */

    function initAlerts() {
        // Kapatma düğmeleri
        document.addEventListener('click', function (event) {
            var btn = event.target.closest ? event.target.closest('[data-dismiss]') : null;
            if (!btn) return;

            var alert = btn.closest('.admin-alert');
            if (!alert) return;

            alert.style.transition = 'opacity .2s ease, transform .2s ease';
            alert.style.opacity = '0';
            alert.style.transform = 'translateY(-4px)';

            window.setTimeout(function () {
                alert.remove();
            }, 200);
        });

        // Başarılı işlem mesajlarını bir süre sonra kendiliğinden gizle.
        $$('.admin-alert--success').forEach(function (alert) {
            window.setTimeout(function () {
                if (!alert.isConnected) return;
                alert.style.transition = 'opacity .3s ease, transform .3s ease';
                alert.style.opacity = '0';
                alert.style.transform = 'translateY(-4px)';
                window.setTimeout(function () {
                    alert.remove();
                }, 300);
            }, 7000);
        });
    }

    /* --------------------------- ŞİFRE GÖSTER ----------------------------- */

    /**
     * data-toggle-password="alanId" taşıyan düğme, hedef şifre alanının
     * görünürlüğünü değiştirir ve ikonunu günceller.
     */
    function initPasswordToggles() {
        $$('[data-toggle-password]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var input = document.getElementById(btn.getAttribute('data-toggle-password'));
                if (!input) return;

                var show = input.type === 'password';
                input.type = show ? 'text' : 'password';
                btn.setAttribute('aria-label', show ? 'Şifreyi gizle' : 'Şifreyi göster');
                btn.setAttribute('aria-pressed', show ? 'true' : 'false');
                btn.classList.toggle('is-active', show);

                var use = $('use', btn);
                if (use) use.setAttribute('href', show ? '#i-eye-off' : '#i-eye');

                // Kursor alanın sonuna gitsin.
                try {
                    input.focus({ preventScroll: true });
                    var length = input.value.length;
                    input.setSelectionRange(length, length);
                } catch (error) {
                    /* Bazı tarayıcılar desteklemez; yoksay. */
                }
            });
        });
    }

    /* ------------------------------ DROPZONE ------------------------------ */

    var MAX_IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

    function formatBytes(bytes) {
        if (!bytes) return '0 KB';
        if (bytes < 1024 * 1024) return Math.ceil(bytes / 1024) + ' KB';
        return (bytes / (1024 * 1024)).toFixed(1) + ' MB';
    }

    function initDropzone() {
        var zone = $('#dropzone');
        var input = $('#imageFile');
        if (!zone || !input) return;

        var img = $('#dropImage');
        var emoji = $('#dropEmoji');
        var filename = $('#dropFilename');
        var maxMb = Number(input.getAttribute('data-max-mb') || 5);
        var maxBytes = maxMb * 1024 * 1024;
        var objectUrl = null;

        function preview(file) {
            if (objectUrl) {
                URL.revokeObjectURL(objectUrl);
                objectUrl = null;
            }

            if (file) {
                objectUrl = URL.createObjectURL(file);
                if (img) {
                    img.src = objectUrl;
                    img.hidden = false;
                }
                if (emoji) emoji.hidden = true;
                if (filename) filename.textContent = file.name;
                zone.classList.remove('has-error');
            }
        }

        function reject(message) {
            zone.classList.add('has-error');
            toast(message, 'error');
            window.setTimeout(function () {
                zone.classList.remove('has-error');
            }, 3200);
        }

        function validate(file) {
            if (!file) return false;

            if (MAX_IMAGE_TYPES.indexOf(file.type) === -1) {
                reject('Sadece JPG, PNG, WEBP veya GIF yükleyebilirsin.');
                return false;
            }

            if (file.size > maxBytes) {
                reject('Fotoğraf en fazla ' + maxMb + ' MB olabilir. Seçilen: ' + formatBytes(file.size));
                return false;
            }

            return true;
        }

        function handleFile(file) {
            if (!validate(file)) {
                input.value = '';
                return;
            }
            preview(file);
            toast('Fotoğraf seçildi: ' + file.name, 'success');
        }

        input.addEventListener('change', function () {
            handleFile(input.files && input.files[0]);
        });

        ['dragenter', 'dragover'].forEach(function (name) {
            zone.addEventListener(name, function (event) {
                event.preventDefault();
                event.stopPropagation();
                zone.classList.add('is-dragover');
            });
        });

        ['dragleave', 'dragend'].forEach(function (name) {
            zone.addEventListener(name, function (event) {
                event.preventDefault();
                event.stopPropagation();
                // Alt elemana geçerken dragleave tetiklenebilir; yalnızca
                // tamamen dışarı çıkınca vurguyu kaldır.
                if (name === 'dragleave' && event.relatedTarget && zone.contains(event.relatedTarget)) {
                    return;
                }
                zone.classList.remove('is-dragover');
            });
        });

        zone.addEventListener('drop', function (event) {
            event.preventDefault();
            event.stopPropagation();
            zone.classList.remove('is-dragover');

            var files = event.dataTransfer && event.dataTransfer.files;
            if (!files || !files.length) return;

            var file = files[0];
            if (!validate(file)) return;

            // Dosyayı gerçek <input type="file"> alanına aktar; böylece
            // form normal şekilde multipart olarak gönderilir.
            try {
                var transfer = new DataTransfer();
                transfer.items.add(file);
                input.files = transfer.files;
            } catch (error) {
                toast('Bu tarayıcı sürükle-bırak yüklemeyi desteklemiyor. "Dosya seç" kullan.', 'error');
                return;
            }

            preview(file);
            toast('Fotoğraf seçildi: ' + file.name, 'success');
        });
    }

    /* --------------------------- KARAKTER SAYACI -------------------------- */

    function updateCounter(field) {
        var targetId = field.getAttribute('data-counter-target');
        var target = targetId ? document.getElementById(targetId) : null;
        if (!target) return;

        var max = Number(field.getAttribute('maxlength') || 0);
        var length = field.value.length;
        target.textContent = max > 0 ? length + ' / ' + max : String(length);
        target.classList.toggle('is-near', max > 0 && length > max * 0.9);
        target.classList.toggle('is-over', max > 0 && length > max);
    }

    function initCounters() {
        $$('[data-counter]').forEach(function (field) {
            updateCounter(field);
            field.addEventListener('input', function () {
                updateCounter(field);
            });
        });
    }

    /* ------------------------------ EMOJİ -------------------------------- */

    function initEmojiPicker() {
        var input = $('#emoji');
        if (!input) return;

        var dropEmoji = $('#dropEmoji');
        var dropImage = $('#dropImage');

        $$('[data-emoji]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var value = btn.getAttribute('data-emoji') || '';
                input.value = value;
                input.dispatchEvent(new Event('input', { bubbles: true }));

                // Fotoğraf önizlemesi yoksa büyük emojiyi de güncelle.
                if (dropEmoji && dropImage && dropImage.hidden) {
                    dropEmoji.textContent = value;
                }

                $$('[data-emoji]').forEach(function (item) {
                    var active = item === btn;
                    item.classList.toggle('is-active', active);
                    item.setAttribute('aria-pressed', active ? 'true' : 'false');
                });
            });
        });
    }

    /* --------------------------- DURUM SWITCH'LERİ ------------------------ */

    var FLAG_MESSAGES = {
        is_active: {
            on: 'Mekan yayına alındı.',
            off: 'Mekan yayından kaldırıldı.'
        },
        is_featured: {
            on: 'Mekan öne çıkarıldı.',
            off: 'Mekan öne çıkanlardan çıkarıldı.'
        },
        is_hidden_gem: {
            on: 'Mekan gizli hazine olarak işaretlendi.',
            off: 'Gizli hazine işareti kaldırıldı.'
        }
    };

    /**
     * Listede bulunan switch'ler sayfa yenilemeden sunucuya haber verir.
     * Sunucu yanıtı başarısız olursa anahtar eski hâline döndürülür.
     */
    function initSwitches() {
        $$('input[data-toggle]').forEach(function (input) {
            input.addEventListener('change', function () {
                var id = Number(input.getAttribute('data-id') || 0);
                var flag = input.getAttribute('data-flag') || '';
                var wanted = input.checked;

                if (id <= 0 || !flag) return;

                var tokenMeta = $('meta[name="csrf-token"]');
                var token = tokenMeta ? tokenMeta.getAttribute('content') : '';

                input.disabled = true;

                fetch(adminUrl('place-toggle.php'), {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-Token': token
                    },
                    body: JSON.stringify({ id: id, flag: flag })
                })
                    .then(function (response) {
                        return response.json().catch(function () {
                            throw new Error('Sunucu geçersiz yanıt döndü.');
                        }).then(function (data) {
                            if (!response.ok || !data.ok) {
                                throw new Error(data.error || 'Durum değiştirilemedi.');
                            }
                            return data;
                        });
                    })
                    .then(function (data) {
                        // Sunucudaki gerçek değeri esas al.
                        if (typeof data.value !== 'undefined') {
                            input.checked = Number(data.value) === 1;
                        }

                        var messages = FLAG_MESSAGES[flag];
                        var isOn = input.checked;
                        toast(
                            messages ? (isOn ? messages.on : messages.off) : 'Durum güncellendi.',
                            'success'
                        );
                    })
                    .catch(function (error) {
                        input.checked = !wanted;
                        toast(error.message || 'Bağlantı kurulamadı, tekrar dene.', 'error');
                    })
                    .then(function () {
                        input.disabled = false;
                    });
            });
        });
    }

    /* -------------------------------- INIT -------------------------------- */

    function init() {
        initTheme();
        initSidebar();
        initConfirmations();
        initAlerts();
        initPasswordToggles();
        initDropzone();
        initCounters();
        initEmojiPicker();
        initSwitches();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
