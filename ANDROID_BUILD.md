# Panduan Build APK Android (Capacitor) untuk POS Kios

Dokumen ini menjelaskan cara menyiapkan alamat server, izin `AndroidManifest.xml`, sinkronisasi Capacitor, membuka proyek di Android Studio, dan menghasilkan file `.apk` release.

## 1. Atur Alamat Server di `capacitor.config.json`

POS Kios menggunakan Laravel + Inertia.js sehingga aplikasi Android memuat antarmuka dari server aktif melalui `server.url` (dengan cache offline Dexie.js dan service worker).

- **Produksi (disarankan, wajib HTTPS agar kamera barcode dan service worker bekerja penuh):**

```json
{
    "appId": "id.poskios.app",
    "appName": "POS Kios",
    "webDir": "public/capacitor-web",
    "server": {
        "url": "https://pos.domainkiosanda.com/pos",
        "androidScheme": "https",
        "cleartext": false
    },
    "android": {
        "allowMixedContent": false,
        "captureInput": true,
        "webContentsDebuggingEnabled": false
    }
}
```

- **Uji coba Wi-Fi lokal (sementara saat development):**
  Ganti `server.url` ke IP komputer Laragon (misalnya `"http://192.168.1.10:8000/pos"`) dan ubah `"cleartext": true` hanya selama pengujian lokal.

## 2. Izin Lengkap di `android/app/src/main/AndroidManifest.xml`

Izin kamera dan Bluetooth sudah ditambahkan pada `android/app/src/main/AndroidManifest.xml`. Pastikan bagian `<manifest>` memuat `xmlns:tools` serta izin berikut:

```xml
<manifest xmlns:android="http://schemas.android.com/apk/res/android"
    xmlns:tools="http://schemas.android.com/tools">

    <!-- Jaringan dan status koneksi -->
    <uses-permission android:name="android.permission.INTERNET" />
    <uses-permission android:name="android.permission.ACCESS_NETWORK_STATE" />

    <!-- Kamera untuk scan barcode (html5-qrcode) -->
    <uses-permission android:name="android.permission.CAMERA" />

    <!-- Bluetooth untuk printer thermal (Android 11 / API 30 ke bawah) -->
    <uses-permission
        android:name="android.permission.BLUETOOTH"
        android:maxSdkVersion="30" />
    <uses-permission
        android:name="android.permission.BLUETOOTH_ADMIN"
        android:maxSdkVersion="30" />
    <uses-permission
        android:name="android.permission.ACCESS_FINE_LOCATION"
        android:maxSdkVersion="30" />

    <!-- Bluetooth untuk printer thermal (Android 12 / API 31 ke atas) -->
    <uses-permission
        android:name="android.permission.BLUETOOTH_SCAN"
        android:usesPermissionFlags="neverForLocation"
        tools:targetApi="s" />
    <uses-permission android:name="android.permission.BLUETOOTH_CONNECT" />

    <!-- Fitur hardware opsional agar tetap bisa diinstal di tablet tanpa kamera/BLE -->
    <uses-feature android:name="android.hardware.camera" android:required="false" />
    <uses-feature android:name="android.hardware.camera.autofocus" android:required="false" />
    <uses-feature android:name="android.hardware.bluetooth" android:required="false" />
    <uses-feature android:name="android.hardware.bluetooth_le" android:required="false" />

    <!-- ... blok <application> tetap seperti hasil generate Capacitor ... -->
</manifest>
```

### Catatan Penting WebView Android
- **Kamera (`html5-qrcode`)**: membutuhkan asal `HTTPS` atau `localhost`. Pada server lokal `HTTP`, kamera tidak akan diberi izin oleh WebView.
- **Bluetooth (`navigator.bluetooth`)**: Android System WebView belum mendukung Web Bluetooth API secara bawaan seperti Google Chrome Android. Untuk mencetak langsung ke printer thermal Bluetooth dari dalam `.apk`, tambahkan plugin native seperti `@capacitor-community/bluetooth-le` (atau gunakan aplikasi sebagai PWA yang diinstal melalui Google Chrome Android agar Web Bluetooth API aktif).

## 3. Sinkronisasi Proyek (Sync)

Setiap kali mengubah aset frontend atau `capacitor.config.json`, jalankan dari folder `C:\laragon\www\pos-kios`:

```powershell
npm run cap:sync
```

Perintah tersebut menjalankan `npm run build` lalu `npx cap sync android`.

## 4. Membuka Proyek di Android Studio

```powershell
npm run cap:open
```

Tunggu sampai proses **Gradle Sync** selesai di Android Studio.

## 5. Menghasilkan File APK Release

### Opsi A: Melalui Android Studio (disarankan)
1. Buka menu **Build > Generate Signed Bundle / APK...**.
2. Pilih **APK**, lalu klik **Next**.
3. Jika belum punya keystore, klik **Create new...**, tentukan lokasi file `.jks`, kata sandi, dan alias kunci, lalu simpan cadangannya di tempat aman.
4. Pilih build variant **release**, centang **V1 (Jar Signature)** dan **V2 (Full APK Signature)**, lalu klik **Create**.
5. File `.apk` release tersedia di `android/app/release/app-release.apk`.

### Opsi B: Melalui Command Line (Gradle)
Setelah signing config diisi di `android/app/build.gradle`:

```powershell
cd android
.\gradlew.bat assembleRelease
```

Hasil unsigned/signed APK berada di `android/app/build/outputs/apk/release/`.
