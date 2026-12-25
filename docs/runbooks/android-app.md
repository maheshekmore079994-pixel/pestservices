# Runbook: the Android app

Owner: office administrator with access to the GitHub repository. Read `install-on-phone.md` first; this runbook adds the "install from a file or from Play" path (ADR 0010).

## What the Android app is

The Android app is the same web app, wrapped so it installs like any other app. The wrapper lives in the `android/` folder of the repository. It has no screens of its own: it opens `https://admin.naturepestservices.com` full screen in Chrome's engine, so every update to the website reaches the app immediately and nothing has to be re-published.

There are three ways to get it on a phone.

| Way                                 | Who it suits                                | What you need                                                        |
| ----------------------------------- | ------------------------------------------- | -------------------------------------------------------------------- |
| **A. Install from Chrome**          | Any phone, no files to send                 | Nothing. Follow `install-on-phone.md`.                               |
| **A2. Download from "Get the app"** | Any phone; the file comes from our own site | Nothing. The signed APK ships with every release (see below).        |
| **B. Test APK from GitHub**         | Trying a change to the wrapper itself       | Access to the repository's _Actions_ tab                             |
| **C. Signed release / Play Store**  | Publishing on Play                          | The signing key (exists) and a Play Console account (₹ one-time fee) |

## A2. The APK that ships with the website (current setup, 2026-12-25)

A signed release APK is committed at `public/downloads/naturepest-field.apk` (version code 1001, 703 KB), so every `bash deploy.sh` puts it on the server and the **Get the app** page shows **Download Android app** automatically: no GitHub secrets, no `.env` change. The signing-key fingerprint is the default in `config/naturepest.php`, so `/.well-known/assetlinks.json` is correct out of the box and the installed app opens full screen.

The wrapper almost never needs rebuilding: it only opens the website, so website changes reach it instantly. Rebuild it only when something under `android/` changes (icon, name, domain). To rebuild on this machine (JDK 17+, Android command-line tools with `platforms;android-34` and `build-tools;34.0.0`, Gradle 8.9):

```bash
cd android
export ANDROID_KEYSTORE_FILE=F:/Mahesh/naturepest-android-signing/naturepest-release.jks
export ANDROID_KEY_ALIAS=naturepest
export ANDROID_KEYSTORE_PASSWORD="$(cat F:/Mahesh/naturepest-android-signing/keystore-password.txt)"
export ANDROID_KEY_PASSWORD="$ANDROID_KEYSTORE_PASSWORD"
gradle assembleRelease -PversionCode=1002 -PversionName=1.0.2   # one higher than the current file
cp app/build/outputs/apk/release/app-release.apk ../public/downloads/naturepest-field.apk
```

Always raise the version code, otherwise phones refuse the update. Commit the file, push, and deploy as usual. CI builds (section C) use version codes 1000 + run number, so they also install over the committed file.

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

Every run raises the version automatically (the version code is 1000 + the workflow run number), so a newer APK always installs over an older one.

### 3. Tell the website about the key and the download

1. Nothing is needed for the key that exists today: its fingerprint is the default in `config/naturepest.php` and the APK is served from `/downloads/naturepest-field.apk`. Only override in `.env` when the key or the download location changes:

    ```
    NATUREPEST_ANDROID_PACKAGE=com.naturepestservices.field
    NATUREPEST_ANDROID_FINGERPRINTS=AB:CD:...          # comma separated when there are several keys
    NATUREPEST_ANDROID_APK_URL=https://...             # e.g. the GitHub release link above
    ```

    then `bash deploy.sh` (or `php artisan config:cache`).

2. Check `https://admin.naturepestservices.com/.well-known/assetlinks.json` in a browser: it must show the package name and the fingerprint. From then on the installed app opens full screen without a browser bar.
3. Open **Get the app** in the application (user menu, or the sidebar entry). The **Download Android app** button appears for everyone, with the install steps. It disappears only if neither `NATUREPEST_ANDROID_APK_URL` nor the committed file exists.

If you publish through Play **App Signing** (recommended), Google re-signs the bundle with its own key. Copy the **App signing key certificate** SHA-256 from Play Console → _Setup → App integrity_ and add it to `NATUREPEST_ANDROID_FINGERPRINTS`, comma separated after your upload key.

### 4. Publish

1. Play Console → **Create app** → name "Nature Pest Services", app, free.
2. Upload `app-release.aab` to **Internal testing** first and add the technicians' Google accounts as testers; they install from the link Play gives you.
3. When satisfied, promote to **Production**. The listing needs a short description, two screenshots (use the phone captures under `tmp/design-qa/review/`), the 512 px icon from `public/icons/icon-512.png`, and a privacy policy URL that states location is collected only while on duty (see ADR 0009).
4. Later uploads need no manual version bump: each workflow run has a higher version code. Website changes never need a new upload.

## Changing the domain

Edit `android/gradle.properties` (`twaHost`, `twaLaunchPath`) and the server's `NATUREPEST_ANDROID_*` values together; they must agree.

## If something does not work

| Problem                                          | What to do                                                                                                                                                                                                                                                                                                                                                            |
| ------------------------------------------------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| App shows a browser address bar                  | Normal for the test APK. For a signed build, open `https://admin.naturepestservices.com/.well-known/assetlinks.json`: it must list the package and the key fingerprint. If it was wrong and has just been fixed, Chrome on the phone keeps its old copy for up to five minutes (it was one hour before 2026-12-25); force-close the app and open it again after that. |
| "App not installed" when tapping the APK         | An older build with a different key is already installed. Uninstall **Nature Pest** first.                                                                                                                                                                                                                                                                            |
| Opens in a plain web view, offline does not work | Chrome is missing or disabled on the phone. Install or enable Chrome, then reopen the app.                                                                                                                                                                                                                                                                            |
| Location prompt never appears                    | Phone settings → Apps → Chrome → Permissions → Location must be allowed; the wrapper relies on Chrome's permission.                                                                                                                                                                                                                                                   |
