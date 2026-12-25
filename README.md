# KindyManage MY — Bilingual Kindergarten, Taska & Preschool SaaS Platform

**KindyManage MY** is a production-oriented, multi-tenant SaaS platform built for Malaysian kindergartens, Taska, preschools, and childcare centers. It supports **Simplified Chinese (`zh-CN`)**, **English (`en`)**, and future **Bahasa Melayu (`ms`)** expansion, with Docker-first deployment, OWASP ASVS Level 2–targeted security controls, and direct teacher/admin email communication through **Google Gmail OAuth 2.0** and **Microsoft Outlook Graph API**.

---
<img width="1866" height="1011" alt="image" src="https://github.com/user-attachments/assets/18d448a8-76b2-4d0f-a550-a59dec88eed6" />
---
<img width="1193" height="613" alt="image" src="https://github.com/user-attachments/assets/684136ce-218a-4eb0-aaeb-cba4c5d1bcaa" />
---

## 1. Prerequisites

- **Docker Engine** & **Docker Compose v2** (`docker compose version`)
- **Windows**: Docker Desktop with WSL 2 backend
- **Linux / macOS**: Docker Engine 24+ and Compose plugin (or PHP 8.2+ & MySQL 8+ for local CLI/XAMPP development)
- **Ports (Development)**: `127.0.0.1:8079` (Public Marketing Website gateway; enters SaaS `/login`), `127.0.0.1:8081` (phpMyAdmin), `127.0.0.1:3307` (MySQL)

---

## 2. Project Setup & Environment Configuration

1. Clone or open the project directory (`kindymanage/`):
   ```bash
   cp .env.example .env
   ```
2. Generate a strong 32-byte AES-256-GCM encryption key for `APP_ENCRYPTION_KEY`:
   ```bash
   php -r "echo 'base64:'.base64_encode(random_bytes(32)).PHP_EOL;"
   ```
3. Edit `.env` and replace all placeholder secrets (`DB_PASSWORD`, `DB_ROOT_PASSWORD`, `APP_ENCRYPTION_KEY`, OAuth credentials). **Never commit `.env` to Git.**

---

## 3. Initial Startup (Docker Compose)

### Development Environment (with phpMyAdmin restricted to localhost)
```bash
docker compose -f compose.yaml -f compose.dev.yaml --profile dev up -d --build
```
Access:
- **Public Marketing Website**: `http://localhost:8079`
- **SaaS Application (via Website Login)**: `http://localhost:8079/login` (SaaS container port is closed on host)
- **phpMyAdmin (dev only)**: `http://127.0.0.1:8081`

### Standard Docker Commands
- **Check services**: `docker compose -f compose.yaml -f compose.dev.yaml ps`
- **View logs**: `docker compose -f compose.yaml -f compose.dev.yaml logs -f web worker`
- **Stop containers (preserves database & uploads)**: `docker compose -f compose.yaml -f compose.dev.yaml down`
- **Restart services**: `docker compose -f compose.yaml -f compose.dev.yaml restart`
- **Rebuild after code/Dockerfile updates**: `docker compose -f compose.yaml -f compose.dev.yaml up -d --build`

> **WARNING**: Never run `docker compose down -v` during normal troubleshooting! The `-v` flag deletes persistent named volumes (`kindy_mysql_data`, `kindy_private_uploads`, `kindy_app_logs`). Stopping containers with `docker compose down` keeps all persistent data intact.

---

## 4. Database Migrations, Seeding & Account Initialization

1. **Run migrations & seed initial roles, permissions, plans, and 10 bilingual email templates**:
   ```bash
   docker compose exec web php bin/console migrate
   docker compose exec web php bin/console db:seed
   ```
2. **Check migration status / Rollback**:
   ```bash
   docker compose exec web php bin/console migrate:status
   docker compose exec web php bin/console migrate:rollback --steps=1
   ```
3. **Create the single Platform Super Admin (CLI only — no public registration, no hardcoded password)**:
   ```bash
   docker compose exec web php bin/console app:create-super-admin
   ```
   Follow the interactive prompts (or pass `--name="..." --email="..." --password="..."`). Once initialized, the setup flag locks permanently so duplicate initial super admins cannot be created.

4. **Register a Kindergarten Organization**:
   - Click **登录系统 / Login** from the public website (`http://localhost:8079`), or visit `http://localhost:8079/register`.
   - The first registrant atomically becomes the organization **Owner** (`owner` role) with a default branch and 14-day Starter trial.
   - Verify email via the verification link (in dev without SMTP, inspect `storage/logs/mail.log` or set Mailpit/SMTP in `.env`).

---

## 5. Gmail & Outlook OAuth 2.0 Configuration

### Google Gmail API (`gmail.send`)
1. Open [Google Cloud Console](https://console.cloud.google.com/) → Create OAuth 2.0 Client ID (Web Application).
2. Enable **Gmail API**.
3. Add Authorized Redirect URI:
   - Dev: `http://localhost:8079/oauth/google/callback`
   - Prod: `https://yourdomain.com/oauth/google/callback`
4. Set `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, and `GOOGLE_REDIRECT_URI` in `.env`.

### Microsoft Outlook Graph API (`Mail.Send`)
1. Open **Microsoft Entra ID** → App registrations → New registration.
2. Add Redirect URI: `http://localhost:8079/oauth/microsoft/callback` (or `https://yourdomain.com/oauth/microsoft/callback`).
3. Under **API permissions**, add Microsoft Graph Delegated `Mail.Send`, `User.Read`, and `offline_access`.
4. Set `MICROSOFT_CLIENT_ID`, `MICROSOFT_CLIENT_SECRET`, `MICROSOFT_TENANT_ID`, and `MICROSOFT_REDIRECT_URI` in `.env`.

> Tokens are encrypted at rest with AES-256-GCM (`APP_ENCRYPTION_KEY`) and are never sent to browser JavaScript.

---

## 6. Backup & Recovery

> **Important**: Docker volumes alone are **not** a backup. Always copy archives to off-host encrypted storage (e.g., S3 / Backblaze B2).

- **Create backup (MySQL + `private_uploads` + SHA-256 checksums + 14-day retention)**:
  ```bash
  ./scripts/backup.sh
  ```
- **Verify backup integrity**:
  ```bash
  ./scripts/verify_backup.sh ./backups/YYYYMMDD_HHMMSS
  ```
- **Restore from backup**:
  ```bash
  ./scripts/restore.sh ./backups/YYYYMMDD_HHMMSS
  ```

---

## 7. Production Deployment (Linux VPS)

1. **DNS & Firewall**:
   - Point `A` / `AAAA` records for `app.yourdomain.my` to your VPS IP.
   - Configure UFW: allow only `22/tcp` (SSH), `80/tcp`, and `443/tcp`. Never expose `3306` or `phpMyAdmin`.
2. **TLS Certificates (Let's Encrypt)**:
   - Provision certificates (`certbot certonly --standalone -d app.yourdomain.my`) and copy/symlink `fullchain.pem` and `privkey.pem` into `./docker/nginx/certs/`.
3. **Production Environment (`.env`)**:
   - `APP_ENV=production`
   - `APP_DEBUG=false`
   - `APP_URL=https://app.yourdomain.my`
   - `SESSION_COOKIE_SECURE=true`
4. **Start Production Stack**:
   ```bash
   docker compose -f compose.yaml -f compose.prod.yaml up -d --build
   docker compose -f compose.yaml -f compose.prod.yaml exec web php bin/console migrate
   docker compose -f compose.yaml -f compose.prod.yaml exec web php bin/console db:seed
   ```
5. **Automated Daily Backups (cron)**:
   ```cron
   0 2 * * * cd /opt/kindymanage && COMPOSE_CMD="docker compose -f compose.yaml -f compose.prod.yaml" ./scripts/backup.sh >> /var/log/kindy_backup.log 2>&1
   ```

---

## 8. Testing & Security Verification

### Automated Test Suite
Run the built-in PHPUnit-compatible verification suite (covers organization registration, Super Admin lock, staff/parent invitations, rate limiting, multi-tenant & parent-child IDOR isolation, attendance deduplication, finance receipts, OAuth token encryption, email privacy, CSRF, MFA TOTP, file upload hardening, and i18n):
```bash
php tests/run_tests.php
```
With Composer dev dependencies installed:
```bash
composer test
composer analyse
composer audit
```

### Security Test Cases Matrix (Manual / OWASP ZAP / Burp Suite)

| Test Case ID | Scenario | Preconditions | Expected Result | Priority |
| :--- | :--- | :--- | :--- | :--- |
| **SEC-01** | CSRF missing/forged on POST `/students` | Authenticated Owner | HTTP 403 + `security.csrf_failed` audit entry | High |
| **SEC-02** | Cross-tenant IDOR on `/students/{id}` | Org B user requests Org A student ID | Access denied (`403` / `not_found`) | Critical |
| **SEC-03** | Parent-child IDOR on `/files?type=student_photo&id=X` | Parent A requests unlinked Child B photo | HTTP 403 | Critical |
| **SEC-04** | Stored XSS in student/email composer | `<script>alert(1)</script>` submitted | Escaped on render; stripped in email HTML; blocked by CSP nonce | High |
| **SEC-05** | SQL Injection on login / filters | `' OR 1=1 --` in email/query | Treated as literal string via PDO prepared statements | Critical |
| **SEC-06** | Polyglot PHP file uploaded as student photo | `.php` or fake JPEG header | Rejected by `finfo` MIME + GD re-encode | Critical |
| **SEC-07** | OAuth CSRF `state` tampering | Modified `state` param on `/oauth/google/callback` | Rejected (`OAuth state validation failed`), logged | High |
| **SEC-08** | Public registration privilege escalation | Submit `role=super_admin` in `/register` | Ignored; user created strictly as `owner` | Critical |

---

## 9. Troubleshooting

- **Web container exits waiting for DB**: Verify `DB_HOST=database`, `DB_USERNAME`, and `DB_PASSWORD` in `.env` match `database` service healthcheck credentials.
- **Session logged out on HTTP localhost**: Ensure `SESSION_COOKIE_SECURE=false` in `.env` for local `http://localhost:8079`, and `true` behind HTTPS in production.
- **Storage permission errors**: Ensure `storage/logs`, `storage/private_uploads`, and `storage/sessions` are writable by `www-data` inside containers (`docker/entrypoint.sh` sets `750` automatically).
- **Pricing Disclaimer**: Subscription prices shown (Starter RM39, Basic RM79, Professional RM149) are proposed initial market-testing rates for validation only.
- **Security & Compliance Disclaimer**: Controls target OWASP ASVS Level 2 and Malaysia PDPA best practices; perform independent penetration testing and legal review before claiming formal certification or legal compliance.

---

## License

This repository is provided for learning, reference, and non-commercial use only, under the [Creative Commons Attribution-NonCommercial 4.0 International License (CC BY-NC 4.0)](LICENSE).

You are free to read, study, and adapt the code for non-commercial purposes with attribution. **Commercial use is not permitted** without prior written permission from the author.

See the [LICENSE](LICENSE) file for the full terms.
