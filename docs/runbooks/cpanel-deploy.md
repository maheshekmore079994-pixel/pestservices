# Runbook: deploying from the cPanel Terminal with git

Owner: the product owner. One-time set-up takes about 20 minutes. After that, a release is `git push` on the laptop and one command in the browser Terminal. No zips, no file manager.

How it works: every push to `main` runs the tests on GitHub and, if they pass, publishes the code together with the built assets on a branch called `release`. The server never builds anything; `deploy.sh` pulls that branch and runs the migrations and caches. `.env`, uploaded photos and backups stay on the server and are never overwritten.

## One-time set-up

Open cPanel → **Terminal**. Replace `USER` with your cPanel username wherever it appears. Note: the GitHub repository is currently **public**; anyone can read the code (never the `.env`, photos or database, which are not in git). Make it private in GitHub → Settings → General → Danger zone when you prefer, then do step 2.

1. **Clone the release branch next to, not inside, `public_html`.** The repository is public, so no key or password is needed:

    ```bash
    git clone --branch release https://github.com/maheshekmore079994-pixel/pestservices.git ~/naturepest
    ```

2. **Only if the repository is ever made private:** create a key on the server and register it as a read-only deploy key.

    ```bash
    ssh-keygen -t ed25519 -N "" -f ~/.ssh/id_ed25519
    cat ~/.ssh/id_ed25519.pub
    ```

    GitHub → repo → Settings → Deploy keys → Add deploy key → paste the printed line, keep write access off. Then switch the remote: `cd ~/naturepest && git remote set-url origin git@github.com:maheshekmore079994-pixel/pestservices.git`. If outgoing SSH is blocked by the host, use a fine-grained personal access token in an HTTPS URL instead.

3. **Bring over the live settings and files.** Find where the current site lives (the folder that contains `artisan` and `.env`):

    ```bash
    find ~ -maxdepth 3 -name artisan -not -path "*/naturepest/*"
    ```

    With that folder as `OLD`:

    ```bash
    cp OLD/.env ~/naturepest/.env
    cp -a OLD/storage/app/. ~/naturepest/storage/app/
    ```

4. **Update `.env`** with `nano ~/naturepest/.env`: set `APP_URL=https://admin.naturepestservices.com`, `APP_ENV=production`, `APP_DEBUG=false`, and add the new keys listed in `deploy-release.md` section 2. Save with Ctrl+O, Enter, Ctrl+X.

5. **First deploy.** This installs PHP packages and applies the migrations against the live database, so do it at a quiet moment.

    ```bash
    cd ~/naturepest && bash deploy.sh
    ```

    The script finds PHP 8.3 by itself. If it says no PHP 8.3 was found, ask the host which path to use and run `PHP_BIN=/that/path bash deploy.sh`.

6. **Point the domain at the new folder.** cPanel → **Domains** → `admin.naturepestservices.com` → Manage → Document Root → `naturepest/public` → Update. The site now serves the git copy. The old folder can be deleted after a week of normal use.

7. **Cron.** cPanel → **Cron Jobs** → add, every minute (`* * * * *`):

    ```
    cd /home/USER/naturepest && /opt/cpanel/ea-php83/root/usr/bin/php artisan schedule:run >/dev/null 2>&1
    ```

    Use the PHP path `deploy.sh` printed in step 5. This one line delivers messages and prunes location data. Remove any older cron that pointed at the old folder.

8. **HTTPS.** cPanel → **SSL/TLS Status** → tick the subdomain → Run AutoSSL. Until this is green, phone install, offline mode and location sharing do not work.

## Every release after that

On the laptop:

```bash
git push origin main
```

Wait for the **release** workflow to go green on GitHub (Actions tab, two to four minutes). Then in cPanel → Terminal:

```bash
cd ~/naturepest && bash deploy.sh
```

The site is in maintenance mode for the few seconds the migrations and caches take. The script prints the commit it deployed. Finish with the smoke test in `deploy-release.md` section 6.

## If something goes wrong

- **The workflow is red.** Nothing was published; the server is untouched. Fix the failing test and push again.
- **`deploy.sh` stops with an error.** The site stays in maintenance mode so nobody writes data against a half-applied release. Read the message, fix it, run `bash deploy.sh` again. To go back to the previous code without fixing anything: `git reset --hard HEAD@{1} && php artisan up` is **not** enough once migrations ran; follow `deploy-release.md` section 7 instead.
- **"Permission denied (publickey)".** The deploy key was not added to GitHub, or was added to a different repo. Repeat step 1.
- **Pages show the old design after a deploy.** The document root still points at the old folder (step 6), or the browser cached the old service worker; reload twice.
