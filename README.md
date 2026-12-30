# Balena Photo Cropper 📸✂️
Balena Photo Cropper is a multi-container solution for Raspberry Pi 3 designed to automate the process of cropping scanned analog photo contact sheets.

[![Docker Build Multi-Platform with Manifest Merge](https://github.com/b23prodtm/balena-photo-cropper/actions/workflows/docker-build.yml/badge.svg)](https://github.com/b23prodtm/balena-photo-cropper/actions/workflows/docker-build.yml)

[![balena deploy button](https://www.balena.io/deploy.svg)](https://dashboard.balena-cloud.com/deploy?repoUrl=https://github.com/b23prodtm/balena-photo-cropper)

🛠 Architecture

Cropper Service (Python/OpenCV): A Flask API that processes images to detect contours and extract individual photos with auto-rotation for vertical shots.

Web Service (CakePHP): A user-friendly frontend for uploading, previewing, and managing your digitalized library.

Cloudflared Service: optional Cloudflare Tunnel connector (outbound only) serving the application on a public hostname such as `www.b23prodtm.info`, with no inbound port opened.

🔧 Prerequisites

A balenaCloud account.

balenaCLI installed on your machine.

A Raspberry Pi 3 (or higher).

![Screen Shot](screenshot.png)

📖 Usage

Once deployed and a device is associated with the fleet, enable the Public Device URL in your balenaCloud dashboard. Access the provided URL (HTTPS, no extra port) to start uploading your scans.

Input types and modes mirror the Python `ScannerProcessor` class (`cropper/app.py`):

- **Single**: one photo per image (JPG, PNG or BMP); the first detected crop is kept, or crop manually with the CropperJS interface.
- **Multi batch** (default): every photo detected is extracted as its own file — several photos on one scanned page, and multipage PDF/TIFF processed page by page.

Supported inputs: JPG, PNG, BMP, PDF, TIFF. Upload and processing failures are shown with their detail (rejected type, size limit, cropper service status and message) instead of a generic error. balena tunnels it to port 80 of the device, which `docker-compose.yml` publishes to the nginx service serving the application homepage. Direct device ports are `http://<device>:8080` and `https://<device>:8443`. Do not open `https://<device>:8080`: that port is plain HTTP, and the browser reports an SSL record-length error before PHP-FPM is reached. You can also use the interactive tool in the tools/ folder for local manual cropping.

For production, set `APP_FULL_BASE_URL` to the application's public URL (for example, `https://your-device.balena-devices.com`). `DEBUG` defaults to `false`, and CakePHP validates request hosts against this URL.

```bash Linux
tools/launcher.sh tests/images/test_image.jpg --output result.jpg
```
```bash macOS
tools/launcher.command tests/images/test_image.jpg --output result.jpg
```
```cmd windows
tools/launcher.bat tests/images/test_image.jpg --output result.jpg
```

## 🔐 balenaCloud secrets: dashboard variables (runtime)

On balenaCloud, runtime secrets are **dashboard variables**, never files and
never values committed to this repository. The balena compose format (a
subset of Compose 2.4) does not support `secrets:`, `env_file` or variable
substitution, and there is no `/run/secrets` on a balena device. That is why
the root `docker-compose.yml` — read as-is by the deploy button — declares
only empty defaults (`MYSQL_PASSWORD: ""`, `MYSQL_ROOT_PASSWORD: ""`,
`SECURITY_SALT: ""`), no `*_FILE` path and no placeholder: the dashboard
values override those defaults and are exposed to the containers as
environment variables.

Set these variables **before the first boot** of a device (fleet dashboard →
*Variables*, or the device's *Variables*), with your own strong values:

| Variable | Needed by | Suggested scope |
|---|---|---|
| `MYSQL_PASSWORD` | `web` and `mysqldb` | All services (same value on both) |
| `MYSQL_ROOT_PASSWORD` | `mysqldb` | `mysqldb` service |
| `SECURITY_SALT` | `web` | `web` service |
| `APP_FULL_BASE_URL` | `web` (not a secret) | `web` service, production public URL |
| `TUNNEL_TOKEN` | `cloudflared` | `cloudflared` service only |

Scopes and priority: a variable can be defined for the whole fleet or for a
single device, and for all services or one specific service. When several
definitions exist, the most specific wins, in this order:

1. device, specific service
2. device, all services
3. fleet, specific service
4. fleet, all services

Define fleet variables before associating a device (or device variables
before it first boots): MariaDB initializes its users from
`MYSQL_PASSWORD` / `MYSQL_ROOT_PASSWORD` on first boot, so without them the
database init refuses to start, and changing them later does not update the
passwords already stored in the `db_data` volume — rotate them in the
database as well, or reinitialize the volume. Treat `SECURITY_SALT` as
stable once set.

There is no balena secret file for the nginx certificate: nginx generates a
self-signed certificate for direct `https://<device>:8443` access, while the
balena public device URL terminates HTTPS and tunnels to port 80. A custom
certificate file is a local/CI option only (see below).

## 🚀 Deployment in Balena Cloud Fleets

### One-click deploy (deploy button)

1. Click the **balena deploy button** at the top of this README and create
   (or select) the fleet.
2. Set the dashboard variables above on the fleet, before associating a
   device / before its first boot.
3. Associate the device, wait for the release to run, then enable the
   Public Device URL in the dashboard.

The deploy button deploys the repository `docker-compose.yml` as-is. That
file intentionally contains no docker `secrets:` declarations (the balena
compose schema rejects them with "data should NOT have additional
properties") and no `*_FILE` environment variables pointing at secret files
that balenaCloud does not provide.

There is intentionally no `.balena/balena.yml` build-secrets declaration:
the one-click builder reads it as-is and fails with "A build secret file was
referenced but not found" because the `.balena/secrets/*_file` files are
gitignored and absent from the repository.

### balena CLI route

1. **Clone via SSH**: `git clone git@github.com:b23prodtm/balena-photo-cropper.git`
2. **Install balena CLI**: `sudo npm -g install balena-cli`
3. **Login to balenaCloud**: `balena login`
4. **Install project dependencies:** `npm install`
5. **Update Balena templates and link the compose file for your target architecture:**

```bash
update_templates && ln -sf docker-compose.armhf docker-compose.yml
```

> Replace `armhf` with the architecture you deploy to: `armhf`, `aarch64`, or `x86_64`.

6. **Set the dashboard variables** above on the fleet, before the device's
   first boot — runtime secrets on balenaCloud come from those variables,
   whichever route pushed the release.
7. **Push to Balena**: `balena push <your_fleet_name>` or `balena_deploy .`

### When you see the message "data should NOT have additional properties"

That error comes from an unsupported docker `secrets:` declaration in the compose file being deployed. For the CLI route, link the target architecture compose file (whose BUILDKIT blocks are filtered out for Balena), e.g. for ARMv7 (armhf): `update_templates && ln -sf docker-compose.armhf docker-compose.yml`
[Build Time secrets](https://docs.balena.io/learn/more/masterclasses/cli-masterclass#id-8.1-build-time-secrets)

## 🌐 Cloudflare Tunnel (optional public hostname)

The `cloudflared` service runs the official Cloudflare Tunnel connector
(pinned binary, checksum-verified at build time; the official
`cloudflare/cloudflared` image has no ARMv7 variant, so this repository
builds its own Alpine image around the official `cloudflared-linux-armhf`
binary for Raspberry Pi 3 / armv7hf devices). It only dials out to
Cloudflare: no inbound port is opened on the device or the router, and the
service publishes no port.

1. In Cloudflare Zero Trust, create a tunnel (connector type: Cloudflared).
2. Copy its tunnel token into the balenaCloud dashboard as the
   `TUNNEL_TOKEN` variable, scoped to the `cloudflared` service only
   (fleet or device variables). Never commit the token to this repository
   or print it in logs: anyone holding it can run the tunnel.
3. Deploy (deploy button or CLI route) and check the `cloudflared`
   service logs: with no token it logs that the tunnel is disabled and
   waits idle, so local runs, CI and the homepage are unaffected; with a
   token it connects to Cloudflare.
4. Only once the connector is healthy, add the public hostname route in
   Cloudflare last, for example `www.b23prodtm.info` -> `http://nginx:80`
   (the service name and container port on the compose network), then set
   `APP_FULL_BASE_URL` to `https://www.b23prodtm.info`.

## 🧪 Local / CI only: `.balena/secrets` secret files (BuildKit)

> **Not for balenaCloud runtime.** These files are used only by local
> `docker compose` runs and by CI (`docker-bake.hcl`, GitHub Actions
> secrets materialized as files), through the `### BUILDKIT BEGIN/END`
> blocks of `docker-compose.template` / `docker-compose.<arch>`. The
> template filtering keeps those blocks for local/CI and removes them for
> balena; the one-click deploy never sees these files. On balenaCloud, use
> the dashboard variables above instead.

Create the secrets directory and generate one file per secret (generated
values are written straight to the files, not printed):

```bash
mkdir -p .balena/secrets
openssl rand -base64 32 > .balena/secrets/mysql_root_password_file
openssl rand -base64 32 > .balena/secrets/mysql_password_file
openssl rand -hex 32 > .balena/secrets/security_salt_file
chmod 600 .balena/secrets/mysql_root_password_file .balena/secrets/mysql_password_file .balena/secrets/security_salt_file
```

Generate the HTTPS self-signed certificate/key as secret files:

```bash
openssl req -x509 -newkey rsa:4096 \
  -keyout .balena/secrets/ssl_key_file \
  -out .balena/secrets/ssl_crt_file \
  -days 365 -nodes \
  -subj "/CN=localhost"
chmod 600 .balena/secrets/ssl_key_file .balena/secrets/ssl_crt_file
```

> Do not commit `.balena/secrets/*` to git (already covered by `.gitignore`),
> and do not print their contents in logs or CI output.

## 🍪 Cookies and consent (CookieConsent 3.3.1, self-hosted)

The site uses [CookieConsent v3.3.1](https://github.com/orestbida/cookieconsent)
(MIT), self-hosted under `web/app/webroot/vendor/cookieconsent-3.3.1/`
(no CDN for the consent library itself), configured in
`web/app/webroot/js/cookieconsent-config.js` with French texts.

Audit of the code (main `3e877b9`): no audience analytics, no advertising,
no social network, no third-party iframe; since issue #49 an upload
history may live in `localStorage`, only after functional consent
(nothing before choice or on refusal, purged on revocation);
CSS and fonts are local. Categories therefore mirror reality only:

- **Strictly necessary** (locked, cannot be disabled): PHP session,
  CSRF token cookie (`httpOnly`), and the `cc_cookie` consent cookie.
- **Functional history** (off by default): the visitor's own upload
  history in this browser's `localStorage`, shown on `/uploads` instead
  of a server listing of every file. No server account, no sharing
  between browsers; old public scans on the server are not purged.
- **External content** (off by default, blocked before consent): CropperJS
  1.6.2 (CSS + JS) from cdnjs (`cdnjs.cloudflare.com`), used only by the
  interactive cropper page (`/cropper`), together with the local
  `/js/app.js` that depends on it. No request to cdnjs happens before the
  visitor accepts this category; the homepage and the single/multi batch
  upload work without it.

On first display, « Tout refuser », « Personnaliser » and « Tout accepter »
are shown at the same level. The choice is kept for 182 days (6 months) and
can be changed at any time via the permanent « Gérer mes cookies » footer
link (homepage, default layout and error pages); withdrawing the external
category reloads the page so CropperJS stops being loaded immediately.

---
**Author**: [www.b23prodtm.info](https://www.b23prodtm.info) | **License**: Apache v2
