# Balena Photo Cropper 📸✂️
Balena Photo Cropper is a multi-container solution for Raspberry Pi 3 designed to automate the process of cropping scanned analog photo contact sheets.

[![Docker Build Multi-Platform with Manifest Merge](https://github.com/b23prodtm/balena-photo-cropper/actions/workflows/docker-build.yml/badge.svg)](https://github.com/b23prodtm/balena-photo-cropper/actions/workflows/docker-build.yml)

[![balena deploy button](https://www.balena.io/deploy.svg)](https://dashboard.balena-cloud.com/deploy?repoUrl=https://github.com/b23prodtm/balena-photo-cropper)

🛠 Architecture

Cropper Service (Python/OpenCV): A Flask API that processes images to detect contours and extract individual photos with auto-rotation for vertical shots.

Web Service (CakePHP): A user-friendly frontend for uploading, previewing, and managing your digitalized library.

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

## 🔐 `.balena/secrets` setup (Linux/macOS)

Create the secrets directory and one file per secret (values are examples — use your own strong passwords):

```bash
mkdir -p .balena/secrets
printf '%s' 'aStrongRootPassword123!' > .balena/secrets/mysql_root_password_file
printf '%s' 'anotherStrongPassword123!' > .balena/secrets/mysql_password_file
printf '%s' 'a-long-random-security-salt' > .balena/secrets/security_salt_file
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

> Do not commit `.balena/secrets/*` to git (already covered by `.gitignore`).

## 🚀 Deployment in Balena Cloud Fleets

1. **Clone via SSH** : `git clone git@github.com:votre-utilisateur/balena-photo-cropper.git`
2. **Install balena CLI** : `sudo npm -g install balena-cli`
3. **Login to balenaCloud** : `balena login`
4. **Install project dependencies:** `npm install`
5. **Update Balena templates and link the compose file for your target architecture:**

```bash
update_templates && ln -sf docker-compose.armhf docker-compose.yml
```

> Replace `armhf` with the architecture you deploy to: `armhf`, `aarch64`, or `x86_64`.

6. **Push to Balena** : `balena push <your_fleet_name>` or `balena_deploy .`

### One-click deploy (deploy button) and fleet environment variables

The deploy button deploys the repository `docker-compose.yml` as-is. That file intentionally contains no docker `secrets:` declarations (the balena compose schema rejects them with "data should NOT have additional properties"); the per-architecture compose files used locally and in CI keep them.

There is intentionally no `.balena/balena.yml` build-secrets declaration: the one-click builder reads it as-is and fails with "A build secret file was referenced but not found" because the `.balena/secrets/*_file` files are gitignored and absent from the repository. The local secret files above remain used by the per-architecture compose files and `docker-bake.hcl` (local/CI route); on balenaCloud, secrets come from fleet environment variables instead.

On balenaCloud, set these fleet environment variables (dashboard → fleet → Variables) before the first boot, with your own strong values:

- `MYSQL_PASSWORD` — password of the CakePHP database user (read by both `web` and `mysqldb`)
- `MYSQL_ROOT_PASSWORD` — MariaDB root password (read by `mysqldb`)
- `SECURITY_SALT` — CakePHP security salt (read by `web`)

Without them the database init refuses to start. The nginx service generates a self-signed certificate when no secret certificate is provided.

### When you see the message "data should NOT have additional properties"

That error comes from an unsupported docker `secrets:` declaration in the compose file being deployed. For the CLI route, link the target architecture compose file (whose BUILDKIT blocks are filtered out for Balena), e.g. for ARMv7 (armhf): `update_templates && ln -sf docker-compose.armhf docker-compose.yml`
[Build Time secrets](https://docs.balena.io/learn/more/masterclasses/cli-masterclass#id-8.1-build-time-secrets)

---
**Author**: [www.b23prodtm.info](https://www.b23prodtm.info) | **License**: Apache v2
