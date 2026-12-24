# Runbook: the Android app

Owner: office administrator with access to the GitHub repository. Read `install-on-phone.md` first; this runbook adds the "install from a file or from Play" path (ADR 0010).

## What the Android app is

The Android app is the same web app, wrapped so it installs like any other app. The wrapper lives in the `android/` folder of the repository. It has no screens of its own: it opens `https://admin.naturepestservices.com` full screen in Chrome's engine, so every update to the website reaches the app immediately and nothing has to be re-published.

There are three ways to get it on a phone. Use the first until you have a signing key.

| Way                                | Who it suits                                | What you need                                                    |
| ---------------------------------- | ------------------------------------------- | ---------------------------------------------------------------- |
| **A. Install from Chrome** (today) | Any phone, no files to send                 | Nothing. Follow `install-on-phone.md`.                           |
| **B. Test APK from GitHub**        | Trying the app icon on a few company phones | Access to the repository's _Actions_ tab                         |
| **C. Signed release / Play Store** | Rolling out to the whole team               | A signing key (once) and a Play Console account (₹ one-time fee) |

## B. Get a test APK

1. Open the repository on GitHub, click **Actions**, then the **android** workflow, then **Run workflow** (or wait for the run that starts after any change under `android/`).
2. When the run is green, open it and download the artifact **naturepest-debug-apk**. Unzip it; inside is `app-debug.apk`.
3. Send the file to the phone (WhatsApp, Drive, USB). Tap it. Android asks to allow installs from that source once; allow it, then **Install**.
4. Open **Nature Pest** from the home screen and sign in with the mobile number.

A test APK is signed with a throwaway debug key, so Android shows a thin Chrome address bar at the top, and a newer test build cannot be installed over an older one without uninstalling first. The signed release (section C) removes both limits.

Building on this machine instead of GitHub: the SDK and Gradle were downloaded under the session scratchpad on 2026-12-25; the only requirements are JDK 17+, the Android command-line tools with `platforms;android-34` and `build-tools;34.0.0`, and Gradle 8.9. Then `gradle assembleDebug` inside `android/` produces `app/build/outputs/apk/debug/app-debug.apk`.

## C. Signed release, the in-app download, and the Play Store

### 1. The signing key

Created on 2026-12-25 and kept **outside the repository** at `F:\Mahesh\naturepest-android-signing\` on the owner's computer: `naturepest-release.jks`, its password, the base64 copy for GitHub, the SHA-256 fingerprint, and a README that lists exactly where each value goes. Back that folder up with the database backups. If the key is lost, the app cannot be updated and every phone has to uninstall and install a new package.

To create a new one elsewhere: `keytool -genkeypair -v -keystore naturepest-release.jks -alias naturepest -keyalg RSA -keysize 2048 -validity 10000`.

### 2. Put the key into GitHub

In the repository: **Settings → Secrets and variables → Actions → New repository secret**, four times:

| Secret                      | Value                                                   |
| --------------------------- | ------------------------------------------------------- |
| `ANDROID_KEYSTORE_BASE64`   | contents of `keystore-base64.txt` (one long line)       |
| `ANDROID_KEYSTORE_PASSWORD` | contents of `keystore-password.txt`                     |
| `ANDROID_KEY_ALIAS`         | `naturepest`                                            |
| `ANDROID_KEY_PASSWORD`      | contents of `keystore-password.txt` (same as the store) |

Run the **android** workflow again (Actions → android → Run workflow). With the secrets present it builds `app-release.aab` (for Play) and `app-release.apk`, and publishes the APK as the GitHub release **android-latest**, which gives a permanent download address:

`https://github.com/maheshekmore079994-pixel/pestservices/releases/latest/download/naturepest-field.apk`

Every run raises the version automatically (the version code is the workflow run number), so a newer APK always installs over an older one.

### 3. Tell the website about the key and the download

1. On the server, set in `.env` (the fingerprint is in `sha256-fingerprint.txt` in the signing folder):

    ```
    NATUREPEST_ANDROID_PACKAGE=com.naturepestservices.field
    NATUREPEST_ANDROID_FINGERPRINTS=AB:CD:...
    NATUREPEST_ANDROID_APK_URL=https://github.com/maheshekmore079994-pixel/pestservices/releases/latest/download/naturepest-field.apk
    ```

    then `bash deploy.sh` (or `php artisan config:cache`).

2. Check `https://admin.naturepestservices.com/.well-known/assetlinks.json` in a browser: it must show the package name and the fingerprint. From then on the installed app opens full screen without a browser bar.
3. Open **Get the app** in the application (user menu, or the sidebar entry). The **Download Android app** button now appears for everyone, with the install steps. Without `NATUREPEST_ANDROID_APK_URL` the page shows only the browser install, which is the same app.

If you publish through Play **App Signing** (recommended), Google re-signs the bundle with its own key. Copy the **App signing key certificate** SHA-256 from Play Console → _Setup → App integrity_ and add it to `NATUREPEST_ANDROID_FINGERPRINTS`, comma separated after your upload key.

### 4. Publish

1. Play Console → **Create app** → name "Nature Pest Services", app, free.
2. Upload `app-release.aab` to **Internal testing** first and add the technicians' Google accounts as testers; they install from the link Play gives you.
3. When satisfied, promote to **Production**. The listing needs a short description, two screenshots (use the phone captures under `tmp/design-qa/review/`), the 512 px icon from `public/icons/icon-512.png`, and a privacy policy URL that states location is collected only while on duty (see ADR 0009).
4. Later uploads need no manual version bump: each workflow run has a higher version code. Website changes never need a new upload.

## Changing the domain

Edit `android/gradle.properties` (`twaHost`, `twaLaunchPath`) and the server's `NATUREPEST_ANDROID_*` values together; they must agree.

## If something does not work

| Problem                                          | What to do                                                                                                                                   |
| ------------------------------------------------ | -------------------------------------------------------------------------------------------------------------------------------------------- |
| App shows a browser address bar                  | Normal for the test APK. For a signed build, check step C.3: the fingerprint on the server must match the key that signed the installed app. |
| "App not installed" when tapping the APK         | An older build with a different key is already installed. Uninstall **Nature Pest** first.                                                   |
| Opens in a plain web view, offline does not work | Chrome is missing or disabled on the phone. Install or enable Chrome, then reopen the app.                                                   |
| Location prompt never appears                    | Phone settings → Apps → Chrome → Permissions → Location must be allowed; the wrapper relies on Chrome's permission.                          |
