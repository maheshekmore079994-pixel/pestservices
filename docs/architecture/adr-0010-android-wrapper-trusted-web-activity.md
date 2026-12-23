# ADR 0010: Android distribution through a Trusted Web Activity wrapper

- Status: accepted
- Date: 2026-12-24
- Amends: ADR 0001 (PWA first), ADR 0009 (duty sessions and location tracking)

## Context

The owner asked "where is the Android app?". The product is an installable PWA (ADR 0001): on Android it installs from Chrome's menu and runs full screen, offline, with location while on duty. That is the whole app; there is no second one.

Two things still argue for a package that looks like an ordinary app:

1. **Onboarding.** The technicians are non-technical and used to "download the app from Play". Finding _Add to Home screen_ in a browser menu is the single most fragile step in `docs/runbooks/install-on-phone.md`, and the office cannot push it remotely.
2. **Trust and management.** A Play Store listing (or a company-distributed APK) gives a stable icon, one-tap installation, update control, and later the option of managed devices.

ADR 0001 defers a "native or wrapped mobile client" until capability requirements exceed the PWA. Capability is not the problem here; distribution is. ADR 0009's position that background location is not adopted still stands.

## Decision

1. **Package the same PWA as a Trusted Web Activity (TWA).** The `android/` project contains no application code: it declares a launcher activity from `androidbrowserhelper` that opens `https://admin.naturepestservices.com/dashboard` in Chrome, full screen, with the site's own service worker, offline outbox, geolocation and camera access. The web app remains the only client codebase, and every feature ships to the wrapper the moment the site is deployed.

2. **The site vouches for the package.** Laravel serves `/.well-known/assetlinks.json` from `naturepest.android.package_name` and `naturepest.android.sha256_fingerprints` (environment-driven). Until a fingerprint is configured the statement is an empty list; the wrapper still works but shows Chrome's URL bar, which is the honest degraded state rather than a broken one.

3. **Builds are reproducible from the repository.** The `android` GitHub Actions workflow builds a debug APK on every change to `android/` and, when signing secrets are present, a signed release bundle for the Play Console. Nobody needs Android Studio on their own machine to get an installable file.

4. **What the wrapper deliberately does not do.** No background location service, no push notification plumbing, no native storage. If one of those becomes a validated requirement, it is a new ADR, not a quiet addition to this project.

## Consequences

- Technicians can be sent one link (an APK or a Play listing) and tap _Install_; the runbook gains that path alongside the browser path, which stays valid for iPhone and for anyone who prefers it.
- The wrapper requires Chrome (or another TWA-capable browser) on the phone; on devices without it the helper falls back to a WebView, which loses the installed-PWA integration and is flagged in the runbook.
- A signing key becomes an operational asset: it must be backed up like the database key material, because a lost key means a new package name for every phone.
- Version codes must be bumped per store upload; the number lives in `android/app/build.gradle` and is noted in the release checklist.
