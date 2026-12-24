# Runbook: deploying from the cPanel Terminal with git

Owner: the product owner. One-time set-up takes about 15 minutes. After that, a release is `git push` on the laptop and one command in the browser Terminal. No zips, no file manager.

Facts this runbook is written for (confirmed 2026-12-25): the whole Laravel app was uploaded by hand to `~/admin.naturepestservices.com`; the subdomain's document root is `~/admin.naturepestservices.com/public`; the GitHub repository is public; the host offers the cPanel Terminal.

How it works: every push to `main` runs the tests on GitHub and, if they pass, publishes the code together with the built assets on a branch called `release`. The server never builds anything. `deploy.sh` pulls that branch into the existing folder and runs the migrations and caches. `.env`, uploaded photos (`storage/app`) and `vendor/` are not in git, so git never touches them.

## One-time set-up: turn the existing folder into a git checkout

No new folder and no document-root change. The existing folder becomes a git checkout in place.

1. **Back up first.** cPanel → Backup → Download a Home Directory Backup, and Download a MySQL Database Backup for the app's database. Keep both until the new flow has run for a week.

2. **Check the PHP version.** cPanel → MultiPHP Manager → the row for `admin.naturepestservices.com`. It must be 8.4. If it is lower, change it there; if 8.4 is not offered, ask the host before going on.

3. **Connect the folder to GitHub.** cPanel → Terminal, then exactly these lines. The second to fourth lines create git bookkeeping inside the folder and download the release; nothing is replaced yet.

    ```bash
    cd ~/admin.naturepestservices.com
    git init
    git remote add origin https://github.com/maheshekmore079994-pixel/pestservices.git
    git fetch origin release
    ```

4. **Switch the files to the release.** This replaces the app's PHP, JavaScript and CSS files with the released versions. It leaves `.env`, `storage/`, `vendor/` and anything else not in git exactly as they are.

    ```bash
    git reset --hard origin/release
    ```

5. **Add the new settings.** `nano .env`, go to the end, add the lines below, then Ctrl+O, Enter, Ctrl+X. Also set `APP_DEBUG=false`, and set `APP_URL` to the https address once HTTPS is on (step 8).

    ```dotenv
    NATUREPEST_MESSAGING_DRIVER=log
    NATUREPEST_MESSAGING_COUNTRY_CODE=91
    NATUREPEST_ANDROID_PACKAGE=com.naturepestservices.field
    NATUREPEST_ANDROID_FINGERPRINTS=
    ```

6. **First deploy.** Puts the site in maintenance mode, installs PHP packages (downloads Composer once if the host has none), applies the migrations to the live database, checks ledger integrity, rebuilds caches, brings the site back. Do it at a quiet moment.

    ```bash
    bash deploy.sh
    ```

    The script finds PHP 8.4 by itself and prints the path it used. If it says no PHP 8.4 was found, the Terminal's PHP differs from the website's; run `PHP_BIN=/opt/cpanel/ea-php84/root/usr/bin/php bash deploy.sh`.

7. **Cron.** cPanel → Cron Jobs → add, every minute (`* * * * *`), using the PHP path the script printed and your cPanel username in place of `USER`:

    ```
    cd /home/USER/admin.naturepestservices.com && /opt/cpanel/ea-php84/root/usr/bin/php artisan schedule:run >/dev/null 2>&1
    ```

    This one line delivers messages and prunes location data.

8. **HTTPS.** AutoSSL is disabled on this GoDaddy account (`uapi SSL start_autossl_check` answers "You do not have the feature autossl"), so the certificate comes from Let's Encrypt through acme.sh, installed with cPanel's own SSL installer. Done once on 2026-12-24; acme.sh added its own cron and renews and re-installs the certificate every 60 days by itself.

    ```bash
    curl -s https://get.acme.sh | sh -s email=office@naturepestservices.com
    ~/.acme.sh/acme.sh --set-default-ca --server letsencrypt
    ~/.acme.sh/acme.sh --issue -d admin.naturepestservices.com -w ~/admin.naturepestservices.com/public
    export DEPLOY_cpanel_user=yr00vbzma6jd
    ~/.acme.sh/acme.sh --deploy -d admin.naturepestservices.com --deploy-hook cpanel_uapi
    ```

    Two `warn [uapi] ... hooks2 ... exit 255` lines during deploy are a cPanel hook script failing after the install; the certificate is installed regardless (`Successfully deployed certificate to 1 of 1 sites`). Then set `APP_URL=https://admin.naturepestservices.com` in `.env`, run `bash deploy.sh`, and turn on **Force HTTPS Redirect** for the subdomain under cPanel → Domains. To check renewal later: `~/.acme.sh/acme.sh --list`.

## Every release after that

On the laptop:

```bash
git push origin main
```

Wait for the **release** workflow to go green on GitHub (Actions tab, three to five minutes). Then in cPanel → Terminal:

```bash
cd ~/admin.naturepestservices.com && bash deploy.sh
```

The site is in maintenance mode for the few seconds the migrations and caches take. The script prints the commit it deployed. Finish with the smoke test in `deploy-release.md` section 6.

## If something goes wrong

- **The workflow is red.** Nothing was published; the server is untouched. Fix the failing test and push again.
- **`deploy.sh` stops with an error.** The site stays in maintenance mode so nobody writes data against a half-applied release. Read the message, fix it, run `bash deploy.sh` again. For a full rollback follow `deploy-release.md` section 7.
- **`git reset --hard` complains about untracked files that would be overwritten.** Those are hand-uploaded copies of files git now owns. Move them aside (`mkdir ~/old-copies && mv <file> ~/old-copies/`) and run the command again.
- **Pages show the old design after a deploy.** The browser cached the old service worker; reload twice, or clear site data.
- **The repository is made private later.** Create a key on the server (`ssh-keygen -t ed25519 -N "" -f ~/.ssh/id_ed25519`, then `cat ~/.ssh/id_ed25519.pub`), add it under GitHub → repo → Settings → Deploy keys (read-only), and run `git remote set-url origin git@github.com:maheshekmore079994-pixel/pestservices.git`.
