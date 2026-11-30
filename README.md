<p align="center">
  <a href="https://joytree.site">
    <img alt="Joytree" src="public/themes/pterodactyl/img/joytree-logo.jpg" height="96" style="border-radius:22%">
  </a>
</p>

# Joytree Panel

The game-server hosting panel for [Joytree](https://joytree.site): the open-source [Pterodactyl Panel](https://github.com/pterodactyl/panel)
with the Joytree look (GitHub-style light and dark themes, Joytree logo and buttons) and a one-file installer.

Game servers still run in isolated Docker containers through Wings, exactly as in Pterodactyl. Only the look and the
installation experience are Joytree's.

## What is different from upstream

| | |
|---|---|
| **Theme** | GitHub-style **dark** and **light** themes with the Joytree green accent. A sun/moon button in the top bar switches them; the default follows the visitor's system setting. |
| **Branding** | Joytree logo on the login and password-reset pages. |
| **Command palette** | Press **Ctrl K** (⌘ K on Mac) anywhere, or click the search icon. Jump to any server, account page or admin page; inside a server also open its sections, start/restart/stop it, copy its address, jump to files by typing a path like `plugins/ess`, and type `>` followed by a command to send it to the console. |
| **Per-server look** | Under a server's **Settings → Appearance** anyone allowed to rename the server can pick an icon, an accent colour and a banner image. The server's page, buttons and highlights use that colour (in both themes), and the dashboard shows its icon and colour. Needs the database migration, which `install.sh update` runs for you. Banners are stored in `storage/app/private/server-banners`. |
| **Store** | A Play Store-style storefront at **/store**: a featured game, shelves of popular servers, **Explore games** category tiles (Minecraft, Survival, Shooters and more), bot shelves for Telegram, WhatsApp and Discord, and search across all of it. Open a game for its page, pick a size, and tap **Install** to create the server with coins. Which games and apps appear is set under **Admin > Server plans**. |
| **Community listings** | Members can publish their own bot or game from the store (**Publish** button): their own icon, name, tagline, description, up to 6 pictures, a YouTube or Vimeo video that plays in a preview, and a GitHub repository (bots become one-tap deployable) or a website. Pictures are re-encoded on upload. Each listing waits for an admin to approve it under **Admin > Store Listings**. Set `JOYTREE_LISTINGS_AUTO_APPROVE=true` to skip review, and `JOYTREE_LISTINGS_MAX_PER_USER` (default 5) to cap listings per person. |
| **Plugin & modpack store** | A **Store** tab on every server: browse Modrinth (plugins, mods, modpacks, datapacks) and SpigotMC (free plugins) and install with one click. Results are filtered to the server's type (Paper, Fabric, Forge, NeoForge, Quilt, Velocity, BungeeCord) and Minecraft version, required dependencies install automatically, and everything installed can be updated or removed from the **Installed** tab. Modpacks (.mrpack) install in the background through the queue worker (`pteroq`), so it must be running. The panel picks the download address itself and only lets nodes fetch from trusted hosts. Needs the database migration (`install.sh update` runs it) and nodes running Wings with remote file pull. Turn it off with `JOYTREE_STORE_ENABLED=false`. |
| **Discord integration** | Under a server's **Settings → Discord**: a live status message in a channel (state, uptime, CPU, memory, disk) that updates every minute, plus crash alerts when the server stops or restarts by itself and when it is back. Users can link their Discord account under **Account → Discord** so alerts can mention the server owner. Needs the database migration (`install.sh update` runs it) and the scheduler cron line the installer already adds. See [Discord integration](#discord-integration). |
| **Plugin & modpack store** | A **Store** tab on every server: browse Modrinth (plugins, mods, datapacks, modpacks) and SpigotMC plugins, filtered to the server's type and Minecraft version, and install with one click. Required dependencies are installed with a mod, re-installing updates it, and the **Installed** tab removes things again. Modpacks (`.mrpack`) install in the background through the queue worker (`pteroq`), which must be running; the pack must match the server's loader and Minecraft version. Needs the database migration (`install.sh update` runs it). Turn it off with `JOYTREE_STORE_ENABLED=false`; settings live in `config/joytree_store.php`. The panel needs outbound HTTPS to `api.modrinth.com`, `api.spiget.org` and the nodes need it to `cdn.modrinth.com` / `api.spiget.org`. |
| **Bot Hub** | A search bar (dashboard and the robot icon in the top bar) that finds Telegram, WhatsApp and Discord bots on GitHub through their topics, and deploys one to a new server in a click. See [Bot Hub](#bot-hub-search-and-deploy-bots-from-github). |
| **Buttons** | Same buttons as the Joytree dashboard: outlined neutral, solid green primary, solid red danger. |
| **Admin area** | The `/admin` pages are restyled for both themes as well. |
| **Installer** | `install.sh` sets up everything on a fresh server and can also update, back up, and remove the panel. |

Everything else (servers, nodes, eggs, users, API, permissions) is unchanged Pterodactyl 1.x.

## Requirements

* A fresh **Ubuntu 22.04 / 24.04** or **Debian 11 / 12** server (x86_64 or arm64) with root access
* **2 GB RAM** or more (the installer adds a 2 GB swap file on smaller machines so the frontend build can finish)
* A **domain name** whose DNS `A` record already points at the server
* Ports **80** and **443** open

> Wings (the program that actually runs game servers) can live on the same machine for a small setup, or on separate
> machines for more capacity. See [Adding a node](#adding-a-node-and-running-game-servers).

## Install

Log in to the server as root (or use `sudo`), then:

```bash
git clone https://github.com/joytree-host/joytree-panel.git
cd joytree-panel
sudo bash install.sh install
```

If the repository is private, Git asks for a username and password: use your GitHub username and a personal access
token as the password.

The installer asks for:

1. the panel domain (for example `panel.example.com`)
2. the admin e-mail, username and password (leave the password empty to have a strong one generated)
3. the name shown in the panel, and the timezone
4. whether to get a free HTTPS certificate from Let's Encrypt

It then installs and configures PHP 8.3, nginx, MariaDB, Redis, Node 22 and Composer, builds the frontend, creates the
database and the admin account, and starts the queue worker and scheduler. The build takes a few minutes.

When it finishes you will see the panel URL, and every generated credential is saved to
`/root/joytree-panel-credentials.txt` (readable by root only). **Copy them to a password manager and delete that file.**

You can also run `sudo bash install.sh` with no arguments for a menu.

### Unattended install

Export the answers first and add `JT_YES=1`; anything you leave out is generated or defaulted.

```bash
export JT_DOMAIN=panel.example.com
export JT_EMAIL=admin@example.com
export JT_ADMIN_USER=admin
export JT_ADMIN_PASS='choose-a-long-password'
export JT_APP_NAME="Joytree Hosting"
export JT_TZ=UTC
export JT_SSL=yes          # yes = Let's Encrypt, no = plain http
export JT_YES=1
sudo -E bash install.sh install
```

| Variable | Meaning | Default |
|---|---|---|
| `JT_DOMAIN` | Panel domain (required) | asked |
| `JT_EMAIL` | Admin e-mail, also used for Let's Encrypt | asked |
| `JT_ADMIN_USER` / `JT_ADMIN_PASS` | First admin account | `admin` / generated |
| `JT_APP_NAME` | Name shown in the panel | `Joytree Hosting` |
| `JT_TZ` | Timezone, e.g. `Europe/Berlin` | `UTC` |
| `JT_SSL` | `yes` or `no` | asked |
| `JT_YES` | `1` = never prompt | off |
| `JT_INSTALL_DIR` | Where the panel is installed | `/var/www/joytree-panel` |
| `JT_REPO`, `JT_BRANCH` | Source when the script is not run from a clone | this repo, `main` |
| `JT_GIT_TOKEN` | GitHub token for a private repo (only needed when not running from a clone) | none |

### Using HTTPS

Choose "yes" at the certificate question. This works only when the domain already points at the server and port 80 is
reachable. If the request fails the panel keeps working over http and the installer prints the command to retry:

```bash
sudo certbot --nginx -d panel.example.com
```

After a successful retry, change `APP_URL` in `/var/www/joytree-panel/.env` to `https://...` and run
`sudo -u www-data php /var/www/joytree-panel/artisan config:cache`.

## Bot Hub: search and deploy bots from GitHub

The **Bot Hub** (robot icon in the top bar, a search box on the dashboard, or <kbd>Ctrl K</kbd> → "Bot Hub") searches GitHub
repositories tagged `telegram-bot`, `whatsapp-bot` or `discord-bot`, with filters for platform, language and sort order, and
lets a user deploy a bot to a new server.

**Searching works out of the box.** Results are cached for 10 minutes and shared between visitors. GitHub allows 10 searches a
minute without a token (and "All platforms" uses three), so for a busy site create a token at
<https://github.com/settings/personal-access-tokens> with **no permissions** (public read only) and set it:

```env
JOYTREE_BOTS_GITHUB_TOKEN=github_pat_xxxxxxxx
```

**Deploying is off until you set it up**, because it creates real servers on your nodes:

1. Import an egg that can run code straight from a Git repository for each language you want to offer. The community
   *Generic Node.js* and *Generic Python* eggs from [parkervcp/eggs](https://github.com/parkervcp/eggs) do this. In
   **Admin → Nests → Import Egg**.
2. Note each egg's id (open the egg; it is in the address bar) and add to `/var/www/joytree-panel/.env`:

   ```env
   JOYTREE_BOTS_DEPLOY=true
   JOYTREE_BOTS_NODE_EGG=12
   JOYTREE_BOTS_PYTHON_EGG=13
   # optional
   JOYTREE_BOTS_LOCATIONS=1,2        # Admin → Locations ids bots may be placed in (empty = all)
   JOYTREE_BOTS_MEMORY=512           # MB per bot
   JOYTREE_BOTS_DISK=1024            # MB per bot
   JOYTREE_BOTS_CPU=50               # percent of one core, 0 = unlimited
   JOYTREE_BOTS_MAX_PER_USER=2       # bots one person can have at once
   ```

3. Make sure the nodes in those locations have free allocations (ports), then run
   `sudo -u www-data php artisan config:cache`.

Each deployed bot is a normal server owned by the person who deployed it, with the `GIT_ADDRESS`, branch and start-file
variables of the egg filled in and started automatically. The names of those variables are the defaults of the community
eggs; if your egg uses different names, change them in [`config/joytree_bots.php`](config/joytree_bots.php) (for example
`JOYTREE_BOTS_NODE_VAR_REPO=REPO_URL`). Environment variables entered in the deploy dialog (such as a bot token) are passed
to the egg's custom environment variable (`CUSTOM_ENVIRONMENT_VARIABLES` by default); if your egg has none, the dialog
tells people to add a `.env` file instead.

Things to know:

* **GitHub topics are not a quality filter.** Besides real bots, the topics also contain libraries (such as discord.js),
  templates and lists. The deploy dialog warns that the code runs on your servers; decide whether that is acceptable for
  your site, and keep the per-user limit and resource limits low.
* Only JavaScript/TypeScript and Python repositories can be deployed. Archived and very large repositories are refused.
* The panel re-checks the repository with GitHub when deploying and builds the clone address itself; the browser cannot
  point a deployment at any other address.


## Adding a node and running game servers

A *node* is a machine running Wings. Do this once per machine.

1. In the panel open **Admin → Locations** and create a location, then **Admin → Nodes → Create New**. Use the
   domain name of the machine as the FQDN and tell the panel whether it uses HTTPS.
2. On the machine that will run game servers, run:

   ```bash
   sudo bash install.sh wings
   ```

   This installs Docker and the Wings daemon, and creates its service. It does not start Wings yet because it needs the
   configuration from your panel.
3. In the panel open your node, go to the **Configuration** tab and copy the YAML into
   `/etc/pterodactyl/config.yml` on that machine (or use the *Auto-Deploy* command shown on the same tab).
4. Start it: `sudo systemctl start wings`. The node's heart icon in the panel turns green when it connects.
5. Open the firewall for Wings (**8080**, **2022**) and for the ports of the game servers you will create.
6. On the node's **Allocation** tab add the IPs and ports that servers may use, then create a server from
   **Admin → Servers → Create New**.

Databases for game servers: the installer also creates a database user `joytreehost`. Add it under
**Admin → Database Hosts** (host `127.0.0.1`, port `3306`; the password is in the credentials file).

## Updating

```bash
cd /var/www/joytree-panel      # or the clone you installed from
sudo bash install.sh update
```

This backs up the database and `.env` to `/root/joytree-backups/<timestamp>/`, puts the panel in maintenance mode,
pulls the latest code, reinstalls dependencies, rebuilds the frontend, runs migrations, restarts the queue worker and
brings the panel back. To restore, import `database.sql` and copy `.env` back from the backup folder.

## Other commands

| Command | What it does |
|---|---|
| `sudo bash install.sh status` | Shows nginx, PHP, MariaDB, Redis, queue, Wings and Docker status, the panel version and URL |
| `sudo bash install.sh wings` | Installs Docker and Wings on this machine |
| `sudo bash install.sh uninstall` | Removes the panel files, nginx site, queue service and cron entry. A final database dump is kept in `/root`. You are asked before the database is dropped. Game-server data under `/var/lib/pterodactyl` is never touched. |

## Customising the theme

All colours live in one file: [`public/themes/pterodactyl/css/joytree-theme.css`](public/themes/pterodactyl/css/joytree-theme.css).
The grey scale, the green accent and the button colours are CSS variables defined once for dark and once for light.
Edit them there, for example to change the accent colour.

* CSS-only changes in that file take effect after a browser refresh (hard refresh once).
* Changes to anything under `resources/scripts/` need a frontend rebuild:

  ```bash
  cd /var/www/joytree-panel
  yarn install --frozen-lockfile
  NODE_OPTIONS=--max-old-space-size=2048 yarn run build:production
  sudo chown -R www-data:www-data /var/www/joytree-panel
  ```

* The login logo is `public/themes/pterodactyl/img/joytree-logo.jpg`.

## Discord integration

**Live status and crash alerts need no setup on the panel.** A server owner (or anyone allowed to rename the server) creates a webhook in Discord (*Channel settings → Integrations → Webhooks*), pastes its URL under the server's **Settings → Discord** and turns on what they want. The panel's scheduler (`p:discord:sync`, every minute) does the rest.

* A stop that someone asked for is not reported: the power buttons, typing `stop` in the console, schedules with a power task, backup restores and reinstalls are all recognised. Alerts are limited to one per server every 5 minutes. After a scheduled power task a real crash can go unreported for up to 10 minutes.
* A node must fail three checks in a row before it is reported as unreachable.
* The webhook URL is stored encrypted and is never sent back to the browser. Only `discord.com` webhook URLs are accepted. Messages can never ping `@everyone` or `@here`.

**Linked accounts** (optional) let alerts mention the server owner. Create an application at <https://discord.com/developers/applications>, open **OAuth2**, add the redirect `https://YOUR-PANEL/account/discord/callback`, then add the keys to the panel's `.env` (for a default install `/var/www/joytree-panel/.env`) and clear the config cache:

```
DISCORD_CLIENT_ID=your-application-id
DISCORD_CLIENT_SECRET=your-client-secret
```

```
sudo -u www-data php /var/www/joytree-panel/artisan config:clear
```

Only the `identify` scope is requested. JOYTREE stores your Discord id, name and avatar and nothing else: the access token is revoked as soon as the profile has been read.

## Troubleshooting

| Problem | Where to look |
|---|---|
| The installer stopped | Read the last lines on screen, then `/var/log/joytree-panel-install.log`. Fix the cause and run the same command again: the installer is safe to re-run. |
| `502 Bad Gateway` | `sudo systemctl status php8.3-fpm` and `/var/log/nginx/joytree-panel.error.log` |
| Page loads but shows an error | `/var/www/joytree-panel/storage/logs/` |
| Emails, backups or server installs never finish | The queue worker: `sudo systemctl status joytree-queue` and `sudo journalctl -u joytree-queue -n 50` |
| Scheduled tasks do not run | `sudo crontab -l` must contain the `artisan schedule:run` line |
| Frontend build runs out of memory | Use a server with 2 GB+ RAM, or add swap, then run the build command above |
| Node shows a red heart | Wings is not running or cannot reach the panel: `sudo systemctl status wings`, `sudo journalctl -u wings -n 50`, and check ports 8080 and 2022 |
| Blank or unstyled page after an update | Hard-refresh the browser; then run `sudo -u www-data php artisan view:clear` in the panel folder |

## Security notes

* The credentials file and any backups contain secrets. Keep them private.
* If you pass `JT_GIT_TOKEN` to install from a private repo, the installer stores it in `/root/.joytree-git-credentials`
  (root only) so later pulls work. Revoke or replace the token when you no longer need it. Without it, `update` on a
  private repo asks for your GitHub username and token each time.
* Keep the server updated (`apt update && apt upgrade`) and run `install.sh update` regularly.
* To report a security problem in the panel code, see [SECURITY.md](SECURITY.md).

## Credits and license

Joytree Panel is built on [Pterodactyl Panel](https://github.com/pterodactyl/panel) by Dane Everitt and contributors,
released under the [MIT License](LICENSE.md), which also covers the Joytree changes in this repository. Pterodactyl®
is a trademark of its owners; this project is not affiliated with or endorsed by them. Upstream documentation for
panel features, eggs and Wings is at [docs.pterodactyl.io](https://docs.pterodactyl.io/v1/panel/getting-started).
