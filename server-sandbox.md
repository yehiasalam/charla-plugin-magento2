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

## Testing an extension

Put the module in `src/app/code/<Vendor>/<Module>/` (edit with VS Code via the WSL extension: `code .`).

Verify the container can see it:

```bash
bin/clinotty ls /var/www/html/app/code/<Vendor>
```

If it is missing in the container, copy it over:

```bash
bin/copytocontainer app/code
```

Enable it:

```bash
bin/magento module:enable <Vendor>_<Module>
bin/magento setup:upgrade
bin/magento cache:flush
bin/magento module:status <Vendor>_<Module>
```

| You changed | Run |
|---|---|
| PHP logic | usually nothing (caches are auto-cleaned by cache-clean) |
| `etc/*.xml`, layout, templates | `bin/magento cache:flush` |
| DB schema / patches | `bin/magento setup:upgrade` |
| New plugin, preference, constructor args | `bin/magento setup:di:compile`, or clear `generated/` |

Composer-package extensions:

```bash
bin/composer require vendor/module-name
bin/magento module:enable Vendor_ModuleName
bin/magento setup:upgrade
```

Tests and code style:

```bash
bin/test/unit app/code/<Vendor>/<Module>/Test/Unit
bin/phpcs app/code/<Vendor>/<Module>
```

Debugging: logs are in `var/log/` (`bin/log`). Xdebug runs in its own `phpfpm-xdebug` container and is triggered per request by the `XDEBUG_SESSION` cookie (use the Xdebug helper browser extension). The old `bin/xdebug enable/disable` script is deprecated. VS Code path mapping: `/var/www/html` → your `src` folder.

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