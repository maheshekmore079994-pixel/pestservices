# Runbook: putting the app on a technician's phone

Owner: office administrator. Takes about three minutes per phone. Written so it can be read aloud to a technician.

The app is a web app that installs from the browser (ADR 0001). Updates arrive automatically the next time the phone is online. If you would rather send technicians an app file or a Play Store link, see `android-app.md`; it installs the same app with an ordinary **Install** button (ADR 0010).

## Before you start

1. Create the technician's account under **Team & access → Employees** with their **mobile number**, the **Technician** role, their branch, and the language they prefer (English, Hindi or Marathi).
2. Give them the temporary password in person. They can change it later under **Settings → Password**.
3. Make sure the phone has a browser that is up to date: **Chrome** on Android, **Safari** on iPhone.

## Android (Chrome)

1. Open `https://admin.naturepestservices.com` in Chrome.
2. Tap the **⋮** menu (top right) and choose **Add to Home screen** (on some phones it says **Install app**).
3. Tap **Install**. An icon named **Nature Pest** appears on the home screen.
4. Open it from the icon, choose the language, sign in with the mobile number and password, and keep **Keep me signed in** ticked.
5. When the phone asks **Allow location?**, choose **While using the app**. Location is shared only while the technician has tapped **Start duty**.

## iPhone (Safari)

1. Open `https://admin.naturepestservices.com` in Safari (it must be Safari, not Chrome).
2. Tap the **Share** button (the square with an arrow) at the bottom.
3. Scroll and tap **Add to Home Screen**, then **Add**.
4. Open it from the new icon, choose the language, sign in with the mobile number and password.
5. When asked for location, choose **Allow While Using App**. iPhones stop sharing location when the screen is locked; the office view shows the last known position and marks it stale after 15 minutes.

## What the technician sees

- **My day**: today's visits in order, with one big button per visit (**Start visit**, then **Finish & submit report**).
- **Start duty / End duty** at the top: start when the day begins, end when it is over. The office sees location only in between.
- **Materials**: the chemicals issued for each visit, to record what was used, returned or lost.
- No signal? Starting a visit and submitting a report still work; they are saved on the phone and sent when the signal returns. Photos and material records need a signal.

## If something does not work

| Problem                          | What to do                                                                                                                                                              |
| -------------------------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| "These credentials do not match" | Check the mobile number saved on the Employees page; any format works (`98765 43210`, `+91…`). Reset the password from the Employees page if needed.                    |
| No **Add to Home screen** option | On Android, update Chrome. On iPhone, make sure the page is open in Safari.                                                                                             |
| Office cannot see the technician | Ask them to tap **Start duty**, and to allow location when asked. Check that the phone's Location is switched on in system settings.                                    |
| App looks old after an update    | Close the app fully and open it again; it refreshes itself when online.                                                                                                 |
| Phone lost or changed            | Under **Team & access → Employees**, change the password; under **Settings → Security**, revoke the lost phone's offline device so queued commands from it are refused. |

## Why not a store app yet

The installed web app already gives one-tap work, offline saving, photos and duty-time location. A store app would add always-on background tracking at the cost of a second codebase and a heavier consent burden. The decision is recorded in ADR 0001 and ADR 0009 and is revisited if duty-time presence proves insufficient in the field.
