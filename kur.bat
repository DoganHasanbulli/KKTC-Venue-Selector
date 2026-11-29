@echo off
rem ============================================================================
rem  kur.bat  -  NEREYE? TEK TIK KURULUM BETIGI (WINDOWS)
rem ----------------------------------------------------------------------------
rem  Ne yapar:
rem    1) PHP ve zorunlu eklentileri kontrol eder.
rem    2) storage ve public/uploads klasorlerinin varligini saglar.
rem    3) php database/migrate.php ile veritabanini kurar veya gunceller.
rem    4) Istersen gelistirme sunucusunu yeni bir pencerede baslatir.
rem
rem  Guvenlik notu:
rem    Bu betik ASLA --fresh kullanmaz. Yani mevcut app.db dosyasini, mekanlari
rem    ve admin sifrelerini SILMEZ. Ilk kurulumda eksik olanlari olusturur;
rem    sonraki calistirmalarda yalnizca eksik sutun/sema guncellemesi yapar.
rem    Verileri tamamen sifirlamak gerekiyorsa bu betik disinda, bilecek sekilde
rem    "php database/migrate.php --fresh" calistirilmalidir.
rem
rem  Kullanim: dosyaya cift tikla veya cmd icinde "kur.bat" yaz.
rem ============================================================================

rem Turkce karakterlerin dogru gorunmesi icin konsolu UTF-8'e gecir.
rem Ciktiyi gorunmez kiliyoruz; alt satirlarda sadece mesajlar gorunur.
chcp 65001 >nul

rem Pencere basligi: birden fazla terminal aciksa hangisinin kurulum oldugu belli olsun.
title Nereye - Kurulum

rem Gecikmeli degisken acma: if/for bloklari icinde set edilen Degiskenleri okumak icin.
setlocal EnableExtensions EnableDelayedExpansion

rem Script'in bulundugu klasor her zaman proje kokudur.
rem Boylece betik masaustunden veya baska bir dizinden cagirilsa da dogru yerde calisir.
set "ROOT=%~dp0"
cd /d "%ROOT%" || goto :klasor_hata

echo.
echo   Nereye - Kurulum basliyor
echo   ------------------------------------------------
echo   Proje klasoru: %ROOT%
echo.

rem ----------------------------------------------------------------------------
rem 1) PHP kontrolu
rem "where php" PATH icinde php.exe arar. Bulunamazsa kurulumu hemen durdururuz.
rem ----------------------------------------------------------------------------
where php >nul 2>&1
if errorlevel 1 goto :php_yok

rem PHP surumunu tek satirda alip degiskene yaz.
rem 2^>nul: surum sorgusunun hata ciktisini gizler (^ ile > kaçirildi).
set "PHP_SURUM="
for /f "tokens=*" %%V in ('php -r "echo PHP_VERSION;" 2^>nul') do set "PHP_SURUM=%%V"
if not defined PHP_SURUM goto :php_yok

rem Surum "8.3.4" gibi gelir; ilk iki parca (ana.alt) karaktersayiyla ayrilir.
for /f "tokens=1,2 delims=." %%A in ("%PHP_SURUM%") do (
    set /a PHP_ANA=%%A
    set /a PHP_ALT=%%B
)
if not defined PHP_ANA goto :php_yok
if not defined PHP_ALT goto :php_yok

rem Proje PHP 8.1+ istiyor. 8.0 ve alti surecek sekilde erken cikilir.
if %PHP_ANA% LSS 8 goto :php_eski
if %PHP_ANA% EQU 8 if %PHP_ALT% LSS 1 goto :php_eski
echo   PHP       : %PHP_SURUM%  [tamam]

rem ----------------------------------------------------------------------------
rem 2) Zorunlu PHP eklentileri
rem pdo_sqlite: veritabani, mbstring: Turkce metin, fileinfo: yuklenen dosya turu.
rem Her kontrol ayri altprogramda yapilir; eksik olanlar listelenir, kurulum durur.
rem ----------------------------------------------------------------------------
set "EKSIK="
call :eklenti_kontrol pdo_sqlite
call :eklenti_kontrol mbstring
call :eklenti_kontrol fileinfo
if defined EKSIK goto :eklenti_hata

rem GD zorunlu degil: yoksa fotoğraf kucultme atlanir, yukleme yine calisir.
php -r "exit(extension_loaded('gd') ? 0 : 1);" >nul 2>&1
if errorlevel 1 (
    echo   GD        : yok - fotograf kucultme atlanir, yukleme calisir
) else (
    echo   GD        : var  [tamam]
)

rem ----------------------------------------------------------------------------
rem 3) Yazilabilir klasorler
rem SQLite veritabani storage icinde, kullanici fotograflari public/uploads icinde.
rem Klasorler yoksa olusturulur; .gitkeep ve .htaccess dosyalarina dokunulmaz.
rem ----------------------------------------------------------------------------
if not exist "%ROOT%storage" mkdir "%ROOT%storage" 2>nul
if not exist "%ROOT%public\uploads" mkdir "%ROOT%public\uploads" 2>nul

rem Gercek yazma izni var mi? Kucuk bir deneme dosyasi yazip hemen siliyoruz.
echo. > "%ROOT%storage\.yazma-testi" 2>nul
if errorlevel 1 goto :yazma_hata
del /q "%ROOT%storage\.yazma-testi" >nul 2>&1
echo   Klasorler : storage ve public/uploads yazilabilir  [tamam]

rem ----------------------------------------------------------------------------
rem 4) Veritabani kurulumu / guncelleme
rem app.db yoksa Installer sema + ornek mekanlar + varsayilan admin olusturur.
rem app.db varsa hicbiri silinmez; yalnizca eksik sutunlar eklenir.
rem ----------------------------------------------------------------------------
if exist "%ROOT%storage\app.db" (
    set "DURUM=Mevcut veritabani korunacak"
) else (
    set "DURUM=Ilk kurulum: veritabani, ornek mekanlar ve admin olusturulacak"
)
echo   Veritabani: !DURUM!
echo.
echo   [1/1] Veritabani hazirlaniyor...
echo.

rem migrate.php kendi basinda detayli durum raporu yazdirir (mekan/admin sayisi).
rem --fresh parametresi bilincli olarak VERILMIYOR.
php database\migrate.php
if errorlevel 1 goto :migrate_hata

rem ----------------------------------------------------------------------------
rem 5) Sonuc ve istege bagli gelistirme sunucusu
rem Sunucu ayni terminali kilitlemesin diye yeni bir cmd penceresinde acilir.
rem ----------------------------------------------------------------------------
echo.
echo   Kurulum tamam.
echo   ------------------------------------------------
echo   Site  : http://localhost:8000
echo   Panel : http://localhost:8000/admin/
echo   Giris : admin / admin123
echo   Giris yaptiktan sonra Profil sayfasindan sifreyi degistirmeyi unutma.
echo.
echo   8000 portu doluysa baska port deneyebilirsin, ornegin:
echo   php -S 127.0.0.1:8125 -t public
echo.

set "BASLAT="
set /p "BASLAT=Gelistirme sunucusunu simdi baslatayim mi? (E/H, varsayilan H): "
if /i "!BASLAT!"=="E" goto :sunucu
goto :bitti

:sunucu
rem /d ile yeni pencerenin calisma dizinini proje koku yapar; boylece -t public dogru calisir.
echo   Sunucu yeni bir pencerede aciliyor...
start "Nereye Gelistirme Sunucusu" /d "%ROOT%" cmd /k "php -S 127.0.0.1:8000 -t public"
echo   Tarayici: http://127.0.0.1:8000
echo   Sunucuyu kapatmak icin acilan pencerede Ctrl+C tusuna bas.
goto :bitti

rem ----------------------------------------------------------------------------
rem Hata durumlari
rem Her hata kolu kullaniciya neyin yanlis gittigini soyler ve pencereyi acik tutar.
rem ----------------------------------------------------------------------------
:eklenti_kontrol
rem Parametre olarak gelen eklentinin yuklu olup olmadigini PHP'ye sorar.
php -r "exit(extension_loaded('%~1') ? 0 : 1);" >nul 2>&1
if errorlevel 1 (
    echo   %~1 : YOK  [eksik]
    set "EKSIK=1"
) else (
    echo   %~1 : var   [tamam]
)
exit /b

:php_yok
echo   HATA: PATH icinde php.exe bulunamadi.
echo   PHP'yi kurup "php -v" komutunun calistigindan emin ol, sonra yeniden dene.
goto :hata_sonu

:php_eski
echo   HATA: PHP %PHP_SURUM% surumu cok eski.
echo   Bu proje PHP 8.1 veya uzerini gerektiriyor.
goto :hata_sonu

:eklenti_hata
echo.
echo   HATA: Zorunlu PHP eklentileri eksik.
echo   php.ini icinde pdo_sqlite, mbstring ve fileinfo satirlarinin
echo   yorumlu olmadigindan emin olup PHP'yi yeniden baslat.
goto :hata_sonu

:yazma_hata
echo   HATA: storage klasorune yazilamiyor.
echo   Klasorun salt okunur olmadigindan ve izinlerinin yeterli oldugundan emin ol.
goto :hata_sonu

:klasor_hata
echo   HATA: Proje klasorune gecilemedi: %ROOT%
goto :hata_sonu

:migrate_hata
echo.
echo   HATA: Veritabani kurulumu basarisiz.
echo   Yukaridaki PHP hata mesajini kontrol et. Veritabanin silinmedi.
goto :hata_sonu

:hata_sonu
echo.
echo   Kurulum tamamlanamadi.
echo.
pause
endlocal
exit /b 1

:bitti
echo.
pause
endlocal
exit /b 0
