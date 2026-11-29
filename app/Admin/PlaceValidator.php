<?php
declare(strict_types=1);

/**
 * ============================================================================
 *  app/Admin/PlaceValidator.php  —  FORM DOĞRULAMA
 * ============================================================================
 *  Admin formundan gelen veriyi temizler ve kurallara uyuyor mu diye bakar.
 *  Hiçbir zaman ham veriyi doğrudan veritabanına yazmayız.
 *
 *  Kullanım:
 *      $result = (new PlaceValidator())->validate($_POST);
 *      $result['data']   → temizlenmiş, kaydedilmeye hazır veri
 *      $result['errors'] → ['alan' => 'hata mesajı', ...]
 *
 *  Not: Görsel dosyası burada işlenmez; ImageUploader'ın işi.
 * ============================================================================
 */
final class PlaceValidator
{
    /** @return array{data:array<string,mixed>,errors:array<string,string>} */
    public function validate(array $input): array
    {
        $data   = [];
        $errors = [];

        // ---------------------------- AD ----------------------------
        $name = trim((string) ($input['name'] ?? ''));
        if (mb_strlen($name) < 2) {
            $errors['name'] = 'Mekan adı en az 2 karakter olmalı.';
        } elseif (mb_strlen($name) > 120) {
            $errors['name'] = 'Mekan adı en fazla 120 karakter olabilir.';
        }
        $data['name'] = $name;

        // ------------------------- AÇIKLAMA -------------------------
        $description = trim((string) ($input['description'] ?? ''));
        if (mb_strlen($description) < 10) {
            $errors['description'] = 'Açıklama en az 10 karakter olmalı (neden gitmelisin?).';
        } elseif (mb_strlen($description) > 800) {
            $errors['description'] = 'Açıklama en fazla 800 karakter olabilir.';
        }
        $data['description'] = $description;

        // ------------------------- KATEGORİ -------------------------
        $category = (string) ($input['category'] ?? '');
        if (!array_key_exists($category, category_list())) {
            $errors['category'] = 'Geçerli bir kategori seç.';
        }
        $data['category'] = $category;

        // --------------------------- ŞEHİR ---------------------------
        $city = (string) ($input['city'] ?? '');
        if (!in_array($city, city_list(), true)) {
            $errors['city'] = 'Geçerli bir şehir seç.';
        }
        $data['city'] = $city;

        // -------------------------- ADRES ---------------------------
        $address = trim((string) ($input['address'] ?? ''));
        if (mb_strlen($address) > 200) {
            $errors['address'] = 'Adres en fazla 200 karakter olabilir.';
        }
        $data['address'] = $address === '' ? null : $address;

        // ------------------------ FİYAT SEVİYESİ --------------------
        $price = (int) ($input['price_level'] ?? 2);
        if ($price < 1 || $price > 3) {
            $errors['price_level'] = 'Fiyat seviyesi 1 ile 3 arasında olmalı.';
            $price = 2;
        }
        $data['price_level'] = $price;

        // ------------------------ KOORDİNATLAR ----------------------
        $lat = $this->coordinate($input['lat'] ?? '', -90, 90, 'lat', 'Enlem', $errors);
        $lng = $this->coordinate($input['lng'] ?? '', -180, 180, 'lng', 'Boylam', $errors);
        $data['lat'] = $lat;
        $data['lng'] = $lng;

        // ------------------------- HARİTA LİNKİ ---------------------
        $mapUrl = trim((string) ($input['map_url'] ?? ''));
        if ($mapUrl !== '' && !$this->isHttpUrl($mapUrl)) {
            $errors['map_url'] = 'Harita linki http:// veya https:// ile başlamalı.';
        }
        $data['map_url'] = $mapUrl === '' ? null : $mapUrl;

        // -------------------------- INSTAGRAM -----------------------
        $instagram = trim((string) ($input['instagram'] ?? ''));
        $instagram = ltrim($instagram, '@');
        if ($instagram !== '' && !preg_match('/^[A-Za-z0-9._]{2,60}$/', $instagram)) {
            $errors['instagram'] = 'Geçerli bir Instagram kullanıcı adı yaz (ör. mekanadi).';
        }
        $data['instagram'] = $instagram === '' ? null : $instagram;

        // ---------------------------- TELEFON -----------------------
        $phone = trim((string) ($input['phone'] ?? ''));
        if (mb_strlen($phone) > 30) {
            $errors['phone'] = 'Telefon en fazla 30 karakter olabilir.';
        }
        $data['phone'] = $phone === '' ? null : $phone;

        // ----------------------------- EMOJİ ------------------------
        $emoji = trim((string) ($input['emoji'] ?? ''));
        if ($emoji === '') {
            $emoji = '📍';
        }
        if (mb_strlen($emoji) > 8) {
            $errors['emoji'] = 'Emoji alanı çok uzun.';
        }
        $data['emoji'] = $emoji;

        // ----------------------------- MODLAR ------------------------
        // Formdan dizi olarak gelir (moods[]). En az bir mod seçilmelidir;
        // aksi halde mekan "moda göre keşif" ekranında görünmez.
        $moodInput = $input['moods'] ?? [];
        if (!is_array($moodInput)) {
            $moodInput = [$moodInput];
        }

        $validMoods = [];
        foreach ($moodInput as $mood) {
            $mood = trim((string) $mood);
            if (array_key_exists($mood, mood_list())) {
                $validMoods[$mood] = $mood;
            }
        }

        if ($validMoods === []) {
            $errors['moods'] = 'En az bir mod seç (Sakin, Romantik, Canlı...).';
        }
        $data['moods'] = implode(',', array_values($validMoods));

        // ------------------------ ÇALIŞMA SAATLERİ -------------------
        // İki alan birlikte doldurulmalı veya ikisi de boş bırakılmalı.
        $timePattern = '/^([01]\d|2[0-3]):[0-5]\d$/';
        $opensAt  = trim((string) ($input['opens_at'] ?? ''));
        $closesAt = trim((string) ($input['closes_at'] ?? ''));

        if (($opensAt === '') !== ($closesAt === '')) {
            $errors['opens_at'] = 'Açılış ve kapanış saatini birlikte gir.';
        } elseif ($opensAt !== '' && (!preg_match($timePattern, $opensAt) || !preg_match($timePattern, $closesAt))) {
            $errors['opens_at'] = 'Saatler SS:DD biçiminde olmalı (ör. 09:00).';
        }

        $data['opens_at']  = $opensAt === '' ? null : $opensAt;
        $data['closes_at'] = $closesAt === '' ? null : $closesAt;

        // ------------------------ DIŞ FOTOĞRAF URL ------------------
        $imageUrl = trim((string) ($input['image_url'] ?? ''));
        if ($imageUrl !== '' && !$this->isHttpUrl($imageUrl)) {
            $errors['image_url'] = 'Fotoğraf adresi http:// veya https:// ile başlamalı.';
        }
        $data['image_url'] = $imageUrl;

        // --------------------------- DURUMLAR -----------------------
        // Formda hidden 0 + checkbox 1 aynı isimle gönderilir.
        $data['is_active']     = !empty($input['is_active']) ? 1 : 0;
        $data['is_featured']   = !empty($input['is_featured']) ? 1 : 0;
        $data['is_hidden_gem'] = !empty($input['is_hidden_gem']) ? 1 : 0;

        return ['data' => $data, 'errors' => $errors];
    }

    /** Enlem/boylam alanı: boş olabilir, doluysa sayı ve aralıkta olmalı. */
    private function coordinate(mixed $value, float $min, float $max, string $key, string $label, array &$errors): ?float
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        if (!is_numeric($value)) {
            $errors[$key] = "$label sayı olmalı (ör. 35.3414).";
            return null;
        }

        $number = (float) $value;
        if ($number < $min || $number > $max) {
            $errors[$key] = "$label $min ile $max arasında olmalı.";
            return null;
        }

        return $number;
    }

    private function isHttpUrl(string $value): bool
    {
        if (filter_var($value, FILTER_VALIDATE_URL) === false) {
            return false;
        }
        $scheme = strtolower((string) parse_url($value, PHP_URL_SCHEME));
        return in_array($scheme, ['http', 'https'], true);
    }
}
