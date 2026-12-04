# Magento 2 on Windows (WSL2) with markshust/docker-magento

Tested path: Magento Open Source **2.4.8**, domain `magento.test`, project in `~/sites/magento.test`.

---

## 1. Install WSL2 + Ubuntu

PowerShell (admin):

```powershell
wsl --install -d Ubuntu
```

Restart if asked, then create your Linux user when Ubuntu first launches.

## 2. Give WSL enough resources

Create `C:\Users\<you>\.wslconfig`:

```ini
[wsl2]
memory=8GB
processors=4
swap=4GB
```

Apply it (PowerShell), then reopen Ubuntu:

```powershell
wsl --shutdown
```

## 3. Install Docker Desktop

- Install Docker Desktop for Windows.
- Settings → General → enable **Use the WSL 2 based engine**.
- Settings → Resources → WSL Integration → enable your Ubuntu distro → Apply & restart.

## 4. Fix Docker permissions in Ubuntu (avoids `permission denied ... docker.sock`)

```bash
sudo apt update && sudo apt install -y curl git bc unzip rsync libnss3-tools
sudo usermod -aG docker $USER
```

Then fully restart WSL (PowerShell: `wsl --shutdown`), reopen Ubuntu, and verify:

```bash
docker ps          # must print a table (empty is fine), no permission error
docker compose version
```

If it still fails, make sure Docker Desktop is running and WSL Integration is on for Ubuntu.

## 5. Get Magento Marketplace keys

1. Sign in at https://commercemarketplace.adobe.com
2. My Profile → Access Keys → Create A New Access Key
3. Composer will ask for them during download:
   - **Username = Public Key**
   - **Password = Private Key** (input is hidden, just paste and press Enter)

## 6. Create the project (work in the Linux filesystem, never `/mnt/c`)

```bash
mkdir -p ~/sites/magento.test && cd ~/sites/magento.test
curl -s https://raw.githubusercontent.com/markshust/docker-magento/master/lib/template | bash
```

### Pin MariaDB to a version Magento 2.4.8 supports

The template's default database image is MariaDB 11.8, which Magento 2.4.8 rejects at install time
(`Current version of RDBMS is not supported`). Supported: MySQL 5.7 / 8.0 / 8.4, MariaDB 10.2-10.6 and 11.4.
Create this file **before** the first start:

```bash
cat > compose.override.yaml <<'EOF'
services:
  db:
    image: mariadb:11.4
EOF
```

`compose.override.yaml` loads last and survives `bin/update`.

## 7. Download Magento

Do **not** run `bin/start` first. It fails while `src/` is empty (`Failed to start docker for missing volume files`).

```bash
bin/download community 2.4.8
```

- Starts the containers it needs, then runs `composer create-project`.
- Takes several minutes. Enter your Marketplace keys when asked.

Note: `src/pub` will **not** necessarily exist on the host, because most files live in a Docker volume. Check inside the container instead:

```bash
bin/clinotty ls /var/www/html/pub     # should list index.php
```

## 8. Install Magento

```bash
bin/setup magento.test
```

This installs Magento and configures OpenSearch, Redis, SSL, and the base URL. It may ask for your sudo password to edit `/etc/hosts`.

## 9. Windows hosts file

Your browser runs on Windows, so edit `C:\Windows\System32\drivers\etc\hosts` as administrator and add:

```
127.0.0.1 magento.test
```

Open https://magento.test (accept the self-signed certificate warning).

## 10. Admin login and 2FA

- Admin URL: `bin/magento info:adminuri`
- Default login: `john.smith` / `password123`
- To disable 2FA locally:

```bash
bin/magento module:disable Magento_AdminAdobeImsTwoFactorAuth Magento_TwoFactorAuth
bin/magento cache:flush
```

(This modifies `app/etc/config.php`. Don't commit that change to shared repos.)

Alternative: keep 2FA on and read the code in Mailcatcher at http://magento.test:1080 (email goes to `john.smith@gmail.com`).

Recommended after install:

```bash
bin/magento deploy:mode:set developer
bin/magento cache:flush
```

---

# 11. Add Sample data

You can simply run:

```bash
bin/init
```

## Daily commands (run from `~/sites/magento.test`)

```bash
bin/start        # start containers
bin/stop         # stop containers
bin/restart
bin/status
bin/cli          # shell in the PHP container
bin/magento ...  # Magento CLI
bin/composer ... # Composer
bin/log          # tail Magento logs
bin/fixperms && bin/fixowns   # if you hit permission problems
```

---

## Testing the Charla Widget extension (`Charla_Widget`)

Extension repo: https://github.com/yehiasalam/charla-plugin-magento2
Module name: `Charla_Widget` (installed at `src/app/code/Charla/Widget/`).

### Repo layout

The repo is laid out as an `app/code` tree, so the real module is nested inside it at `Charla/Widget/` (that is where `registration.php` lives). It also contains docs and screenshots (`readme-internal.md`, `server-sandbox.md`, `userguide.pdf`, ...) that must **not** end up inside Magento's `app/code`. Keep the repo as a separate working copy and copy only the module into Magento.

### 1. Clone the repo and copy the module in

Run from `~/sites/magento.test`:

```bash
git clone https://github.com/yehiasalam/charla-plugin-magento2 ~/charla-plugin-magento2
mkdir -p src/app/code/Charla
cp -r ~/charla-plugin-magento2/Charla/Widget src/app/code/Charla/Widget
find src/app/code/Charla/Widget -name registration.php
```

The last command must print `src/app/code/Charla/Widget/registration.php`. If it prints a doubled path like `.../Widget/Charla/Widget/registration.php`, you cloned straight into `app/code`. Fix it:

```bash
mv src/app/code/Charla/Widget ~/charla-plugin-magento2
cp -r ~/charla-plugin-magento2/Charla/Widget src/app/code/Charla/Widget
```

Read the repo's `readme-internal.md` and `server-sandbox.md` before testing, in case they describe sandbox or test settings.

### 2. Check the container sees it

```bash
bin/clinotty ls /var/www/html/app/code/Charla/Widget
```

If the folder is missing, sync it and check again:

```bash
bin/copytocontainer app/code
```

### 3. Enable the module

```bash
bin/magento deploy:mode:set developer
bin/magento module:enable Charla_Widget
bin/magento setup:upgrade
bin/magento cache:flush
bin/magento module:status Charla_Widget
```

`module:status` should list `Charla_Widget` as enabled.

### 4. Expose the store to the internet with ngrok (for the "Connect with Charla" flow)

The "Connect with Charla" button calls Charla's servers, which then call back into your store to
verify the integration credentials (see `Connector::connect()` in `Charla/Widget/Model/Connector.php`).
`https://magento.test` alone isn't reachable from there — it only resolves on your own machine. Use a
tunnel, and point Magento's Base URL at the tunnel's public domain, since that's the URL the module
reports back to Charla as `store_base_url`. Skip this section if you only need to test the widget
script/CSP/storefront behavior against `magento.test` directly.

**a) Start the tunnel** (run on Windows, not WSL, since that's where the `magento.test` hosts entry and
Docker Desktop's port forwarding live):

```powershell
ngrok http https://magento.test:443
```

Do **not** add `--host-header=magento.test`. Magento's admin area enforces that the request's actual
Host header matches the configured Base URL's host
(`Magento\Backend\App\Area\FrontNameResolver::isHostBackend()`); forcing the Host header to
`magento.test` while Base URL points at the tunnel breaks `/admin` with a themed 404 (storefront pages
still work fine, since only the admin area enforces this check).

Copy the public URL ngrok prints, e.g. `https://ff04-197-42-230-137.ngrok-free.app`.

**b) Point Magento at the tunnel URL** (from `~/sites/magento.test` in WSL):

```bash
bin/magento config:set web/unsecure/base_url "https://<ngrok-domain>/"
bin/magento config:set web/secure/base_url "https://<ngrok-domain>/"
bin/magento config:set web/cookie/cookie_domain "<ngrok-domain>"
bin/magento cache:flush
```

(Trailing slash required on the base URLs.) From now on, browse the admin and storefront through
`https://<ngrok-domain>/...` instead of `https://magento.test/...` — the two are mutually exclusive for
`/admin` while Base URL points at the tunnel (the host check above will 404 the other one).

**c) Test the connect flow**, then revert when done so `magento.test` works normally again:

```bash
bin/magento config:set web/unsecure/base_url "https://magento.test/"
bin/magento config:set web/secure/base_url "https://magento.test/"
bin/magento config:set web/cookie/cookie_domain "magento.test"
bin/magento cache:flush
```

Stop the ngrok process too — free-tier tunnels generate a new random subdomain on every restart, so
you'll repeat step (b) with the new URL next time you need it.

### 5. Configure it

1. Log in to admin (`bin/magento info:adminuri`).
2. Go to **Stores → Configuration** and find the **Charla** section (if it is not a top-level tab, search "Charla" in the admin search).
3. Enter your Charla **Property ID / Public Key** (from https://app.charla.com → Settings → your property), save, then run `bin/magento cache:flush`.

### 6. Test checklist

- **Widget loads:** open https://magento.test in a private window. The Charla widget should appear.
- **Toggle off:** clear the Property ID (or disable the module) and confirm the widget disappears and no Charla script tag remains.
- **Pages:** check home, category, product, cart, and checkout. Checkout is the most likely to break because Magento enforces CSP more strictly there.
- **CSP:** DevTools → Console should show no "Content Security Policy" errors. If it does, check `etc/csp_whitelist.xml` covers the Charla widget, API, and websocket domains.
- **Script URL:** DevTools → Network, filter by "charla". Your Property ID should be in the request.
- **Store scope:** if the extension supports it, set a different Property ID at store-view level and confirm the right one loads per store.
- **Cache:** after changing config, flush caches and confirm the storefront reflects it.
- **Logs:** run `bin/log` while testing and watch `exception.log` and `system.log`.
- **Disable and re-enable:** `bin/magento module:disable Charla_Widget`, then `setup:upgrade`, then enable again, and confirm the saved config survives.
- **Code style:** `bin/phpcs app/code/Charla/Widget` (the Marketplace checks against the Magento2 standard).

### 7. Iterating: push to git, pull, refresh

Workflow: change the code wherever you develop it, push to GitHub, then pull into the WSL working copy (`~/charla-plugin-magento2`) and sync the module into Magento. Never edit or commit from Magento's `src/` folder.

**a) Push your changes (on the machine where you edit):**

```bash
git add -A
git commit -m "Describe the change"
git push origin main        # use your branch name if it is not main
```

**b) Pull in WSL:**

```bash
cd ~/charla-plugin-magento2
git status                  # should be clean; commit or stash local edits first
git pull 
```

**c) Sync the module into Magento and refresh:**

```bash
rsync -a --delete ~/charla-plugin-magento2/Charla/Widget/ ~/sites/magento.test/src/app/code/Charla/Widget/
cd ~/sites/magento.test
bin/copytocontainer app/code        # only if the container does not pick up changes automatically
bin/magento cache:flush
```

`--delete` removes files from Magento that you deleted in the repo, so the two stay identical.

**d) Run extra commands depending on what changed:**

| You changed | Run |
|---|---|
| PHP logic | nothing extra (steps b and c are enough) |
| `etc/*.xml` (config, CSP, layout), templates | `bin/magento cache:flush` (already in step c) |
| `module.xml` version, `db_schema.xml`, or patches | `bin/magento setup:upgrade`, then `bin/magento cache:flush` |
| New plugin, preference, or constructor args | `bin/clinotty rm -rf generated/code generated/metadata`, then `bin/magento cache:flush` |
| LESS / JS / static files | `rm -rf src/pub/static/frontend src/var/view_preprocessed`, then hard-refresh the browser |

**One-command refresh (optional).** Save this as `~/refresh-charla.sh`, run `chmod +x ~/refresh-charla.sh`, and then use `~/refresh-charla.sh` after each push:

```bash
#!/usr/bin/env bash
set -euo pipefail
git -C ~/charla-plugin-magento2 pull
rsync -a --delete ~/charla-plugin-magento2/Charla/Widget/ ~/sites/magento.test/src/app/code/Charla/Widget/
cd ~/sites/magento.test
bin/copytocontainer app/code
bin/magento setup:upgrade
bin/magento cache:flush
```

This runs `setup:upgrade` every time, which is slower but safe. Remove that line if you only change PHP or templates. Afterwards reload https://magento.test in a private window and recheck the test checklist.

If `git pull` complains about local changes, run `git stash` first (or `git checkout -- .` to discard them), then pull again.

Debugging: logs are in `var/log/` (`bin/log`). Xdebug runs in its own `phpfpm-xdebug` container and is triggered per request by the `XDEBUG_SESSION` cookie (use the Xdebug helper browser extension). The old `bin/xdebug enable/disable` script is deprecated. VS Code path mapping: `/var/www/html` to your `src` folder.

---

## Troubleshooting

### `Project directory "/var/www/html/." is not empty`

A previous failed attempt left files in the Docker **volume**, so deleting `src/` on the host does not help. Remove the project's containers and volumes, then retry:

```bash
bin/removeall                 # also stops other running Docker containers
rm -rf src && mkdir src
bin/download community 2.4.8
```

Always run `bin/removeall` before retrying after a failed install.

### `Failed to start docker for missing volume files` on `bin/start`

Magento is not downloaded yet. Run `bin/download` (step 7) instead of `bin/start`.

### `403 Forbidden` at https://magento.test

Magento files are missing (download/install did not finish). Check `bin/clinotty ls /var/www/html/pub`, then redo steps 7-8. Also confirm no other program (IIS, another Docker project, VPN) is using ports 80/443.

### `Current version of RDBMS is not supported`

The DB image is too new. Apply the `compose.override.yaml` pin from step 6. If the database was already initialized by the wrong version, recreate its volume (not `appdata`, which holds Magento):

```bash
bin/stop
bin/docker-compose rm -f db
docker volume ls | grep magentotest
docker volume rm magentotest_dbdata     # the db volume only
bin/start
bin/setup magento.test
```

### `(standard_in) 1: syntax error`

Harmless `bc` noise when Docker was not working. Goes away once Docker is fixed (`sudo apt install -y bc`).

### OpenSearch will not start / site very slow

- Raise WSL memory in `.wslconfig`.
- `sudo sysctl -w vm.max_map_count=262144`
- Make sure the project lives in `~`, not `/mnt/c`.

### Version support

The README currently lists newer versions (e.g. `community 2.4.9`). Check https://github.com/markshust/docker-magento for what is supported before choosing a version.