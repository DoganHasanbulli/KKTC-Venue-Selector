-- ============================================================================
--  database/schema.sql  —  VERİTABANI ŞEMASI (SQLite)
-- ============================================================================
--  Bu dosya sadece tabloları tanımlar. Çalıştırmak için:
--      php database/migrate.php
--  "IF NOT EXISTS" sayesinde tekrar çalıştırmak güvenlidir (veriyi silmez).
--
--  NOT: Eski sürümdeki "İNTEGER / PRİMARY" gibi Türkçe karakterli anahtar
--  kelimeler geçersizdi; bu dosya tamamen düzeltilmiş halidir.
-- ============================================================================

-- Ayarlar / kurulum işaretleri (örnek veri bir kez eklensin diye)
CREATE TABLE IF NOT EXISTS settings (
    key   TEXT PRIMARY KEY,
    value TEXT NOT NULL
);

-- ---------------------------------------------------------------------------
-- ADMİN KULLANICILARI
-- Şifre asla düz metin tutulmaz; password_hash() çıktısı saklanır.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS admins (
    id            INTEGER PRIMARY KEY AUTOINCREMENT,
    username      TEXT    NOT NULL UNIQUE,
    password_hash TEXT    NOT NULL,
    created_at    TEXT    NOT NULL DEFAULT (datetime('now'))
);

-- ---------------------------------------------------------------------------
-- MEKANLAR
-- Uygulamanın önerdiği kafe / bar / yemek yerleri.
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS places (
    id            INTEGER PRIMARY KEY AUTOINCREMENT,
    name          TEXT    NOT NULL,
    description   TEXT    NOT NULL,                    -- "neden gitmelisin" metni
    category      TEXT    NOT NULL,                    -- kafe | bar | yemek
    city          TEXT    NOT NULL,                    -- Girne, Lefkoşa...
    address       TEXT,                                -- açık adres (opsiyonel)
    price_level   INTEGER NOT NULL DEFAULT 2 CHECK (price_level BETWEEN 1 AND 3),
    lat           REAL,                                -- enlem  (harita için)
    lng           REAL,                                -- boylam (harita için)
    map_url       TEXT,                                -- özel Google Maps linki
    instagram     TEXT,                                -- @kullaniciadi
    phone         TEXT,
    emoji         TEXT    NOT NULL DEFAULT '📍',       -- fotoğraf yoksa kartta görünür
    image         TEXT,                                -- uploads/xxx.jpg veya https://...
    moods         TEXT    NOT NULL DEFAULT '',         -- virgüllü mod listesi: "sakin,romantik"
    opens_at      TEXT,                                -- açılış saati "HH:MM" (opsiyonel)
    closes_at     TEXT,                                -- kapanış saati "HH:MM" (gece yarısını aşabilir)
    is_hidden_gem INTEGER NOT NULL DEFAULT 0 CHECK (is_hidden_gem IN (0, 1)),
    is_featured   INTEGER NOT NULL DEFAULT 0 CHECK (is_featured IN (0, 1)),
    is_active     INTEGER NOT NULL DEFAULT 1 CHECK (is_active IN (0, 1)),
    created_at    TEXT    NOT NULL DEFAULT (datetime('now')),
    updated_at    TEXT    NOT NULL DEFAULT (datetime('now'))
);

-- Filtre sorgularını hızlandıran indeksler
CREATE INDEX IF NOT EXISTS idx_places_city     ON places (city);
CREATE INDEX IF NOT EXISTS idx_places_category ON places (category);
CREATE INDEX IF NOT EXISTS idx_places_active   ON places (is_active);
CREATE INDEX IF NOT EXISTS idx_places_price    ON places (price_level);
CREATE INDEX IF NOT EXISTS idx_places_featured ON places (is_featured);

-- ---------------------------------------------------------------------------
-- İSTATİSTİKLER
-- Her mekan için kaç kez önerildi ve kaç kişi "Gidiyorum" dedi.
-- Mekan silinince istatistiği de silinir (ON DELETE CASCADE).
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS place_stats (
    place_id      INTEGER PRIMARY KEY REFERENCES places (id) ON DELETE CASCADE,
    shown_count   INTEGER NOT NULL DEFAULT 0,
    go_count      INTEGER NOT NULL DEFAULT 0,
    last_shown_at TEXT
);
