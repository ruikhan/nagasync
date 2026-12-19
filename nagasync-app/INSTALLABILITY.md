# Installing NagaSync Across Devices

This repository is wired for two install targets from one Laravel + Inertia codebase:

1. **Staff & Admins (Desktop)** — Installable Desktop PWA (`NagaSync Ops`) using `public/manifest-ops.webmanifest` and `CommandLayout.vue`.
2. **Citizens (Mobile / Google Play)** — Android `.aab` (Google Play) and `.apk` (direct test install) via Trusted Web Activity (TWA) wrapping `public/manifest.webmanifest`.

---

## 1. Prerequisites
- Deploy `nagasync-app` behind **HTTPS** with a real domain (required for Service Worker, Camera/QR `getUserMedia`, Geolocation, Desktop PWA installability, and Android TWA).
- Set `APP_URL=https://your-domain` in `.env`.
- Build frontend assets:
  ```bash
  npm run build
  ```

---

## 2. Staff & Admins: Install on Desktop (Windows / macOS / Linux)
1. Open `https://your-domain/login` in **Google Chrome** or **Microsoft Edge**.
2. Sign in with a staff or admin account (`admin`, `city_staff`, `barangay_staff`, `treasury`).
   - `app.blade.php` and `CommandLayout.vue` switch the active manifest to `/manifest-ops.webmanifest` (`NagaSync Ops`, dark `#0c1122` theme).
3. Click the **Install app** button in the top command bar (or the browser address bar install icon).
4. Launching the installed desktop shortcut opens `/app`, which jumps straight to the staff desk (`/dashboard` / `/staff` / `/staff/documents`).

---

## 3. Citizens: Build Android APK & Google Play AAB (Bubblewrap TWA)

### Step A — Initialize & build with Bubblewrap
Requires **Node.js**, **JDK 17**, and **Android SDK** (Bubblewrap can install the JDK/SDK automatically on first run):

```bash
npm install -g @bubblewrap/cli
mkdir nagasync-android && cd nagasync-android
bubblewrap init --manifest="https://your-domain/manifest.webmanifest"
bubblewrap build
```

`bubblewrap build` outputs:
- `app-release-signed.apk` — for direct sideload testing on Android phones.
- `app-release-bundle.aab` — **upload this file to Google Play Console**.

*(You can also copy `twa/twa-manifest.template.json` to `twa-manifest.json`, replace `REPLACE_WITH_PRODUCTION_DOMAIN`, and run `bubblewrap update && bubblewrap build`.)*

### Step B — Verify Digital Asset Links (remove the Chrome URL bar)
1. Print your signing key SHA-256 fingerprint:
   ```bash
   keytool -list -v -keystore android.keystore -alias nagasync
   ```
2. Add the SHA-256 fingerprint to `public/.well-known/assetlinks.json`.
   - Once uploaded to Google Play with Play App Signing enabled, also add the **App signing key certificate SHA-256** from **Play Console → Setup / Test and release → App integrity**.
3. Confirm `https://your-domain/.well-known/assetlinks.json` returns `200 OK` with `Content-Type: application/json`.

---

## 4. Pre-Submission Checklist for Google Play Console
- [ ] Replace placeholder `[LGU name]`, `[name, email, phone]`, and `[Payment provider]` in `resources/js/Pages/Privacy.vue` (served at `/privacy`).
- [ ] Verify `/app` launches cleanly into `/login` (guest) or `/dashboard` / `/guide` (signed-in citizen).
- [ ] Test **CameraCapture** (1×1 photo), **QrScanner**, **Emergency GPS**, and **Certificate PDF** download on a physical Android device using `app-release-signed.apk`.
- [ ] Add a pre-verified demo citizen account under **Play Console → App content → App access** so Google Play reviewers can inspect `/documents` and `/polls`.
