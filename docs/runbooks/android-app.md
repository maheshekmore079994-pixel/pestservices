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

A test APK is signed with a throwaway debug key, so Android shows a thin Chrome address bar at the top. That is expected; the signed release removes it.

## C. Signed release and the Play Store

### 1. Create the signing key once

On any computer with Java installed:

```
keytool -genkeypair -v -keystore naturepest-release.jks -alias naturepest -keyalg RSA -keysize 2048 -validity 10000
```

Keep `naturepest-release.jks` and its passwords with the database backups. If the key is lost, the app cannot be updated and every phone has to install a new package.

### 2. Put the key into GitHub

In the repository: **Settings → Secrets and variables → Actions → New repository secret**, four times:

| Secret                      | Value                                                                                                                                                                            |
| --------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `ANDROID_KEYSTORE_BASE64`   | the keystore file encoded as text: `base64 -w0 naturepest-release.jks` (Git Bash) or `[Convert]::ToBase64String([IO.File]::ReadAllBytes('naturepest-release.jks'))` (PowerShell) |
| `ANDROID_KEYSTORE_PASSWORD` | the keystore password                                                                                                                                                            |
| `ANDROID_KEY_ALIAS`         | `naturepest`                                                                                                                                                                     |
| `ANDROID_KEY_PASSWORD`      | the key password                                                                                                                                                                 |

Run the **android** workflow again. It now also uploads **naturepest-release** with `app-release.aab` (for Play) and `app-release.apk` (for direct installs).

### 3. Tell the website about the key

Android only shows the app full screen when the website confirms it trusts that signing key.

1. Read the key's fingerprint: `keytool -list -v -keystore naturepest-release.jks -alias naturepest` and copy the **SHA256** line (`AB:CD:…`).
2. On the server, set in `.env`:

    ```
    NATUREPEST_ANDROID_PACKAGE=com.naturepestservices.field
    NATUREPEST_ANDROID_FINGERPRINTS=AB:CD:...
    ```

    then `php artisan config:cache`.

3. Check `https://admin.naturepestservices.com/.well-known/assetlinks.json` in a browser: it must show the package name and the fingerprint.

If you publish through Play **App Signing** (recommended), Google re-signs the bundle with its own key. Copy the **App signing key certificate** SHA-256 from Play Console → _Setup → App integrity_ and add it to `NATUREPEST_ANDROID_FINGERPRINTS`, comma separated after your upload key.

### 4. Publish

1. Play Console → **Create app** → name "Nature Pest Services", app, free.
2. Upload `app-release.aab` to **Internal testing** first and add the technicians' Google accounts as testers; they install from the link Play gives you.
3. When satisfied, promote to **Production**. The listing needs a short description, two screenshots (use the phone captures under `tmp/design-qa/review/`), the 512 px icon from `public/icons/icon-512.png`, and a privacy policy URL that states location is collected only while on duty (see ADR 0009).
4. For every later upload, raise `versionCode` and `versionName` in `android/app/build.gradle`. Website changes never need a new upload.

## Changing the domain

Edit `android/gradle.properties` (`twaHost`, `twaLaunchPath`) and the server's `NATUREPEST_ANDROID_*` values together; they must agree.

## If something does not work

| Problem                                          | What to do                                                                                                                                   |
| ------------------------------------------------ | -------------------------------------------------------------------------------------------------------------------------------------------- |
| App shows a browser address bar                  | Normal for the test APK. For a signed build, check step C.3: the fingerprint on the server must match the key that signed the installed app. |
| "App not installed" when tapping the APK         | An older build with a different key is already installed. Uninstall **Nature Pest** first.                                                   |
| Opens in a plain web view, offline does not work | Chrome is missing or disabled on the phone. Install or enable Chrome, then reopen the app.                                                   |
| Location prompt never appears                    | Phone settings → Apps → Chrome → Permissions → Location must be allowed; the wrapper relies on Chrome's permission.                          |
