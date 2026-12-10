# Git Branching, Jenkins CI/CD & VPS Deployment Guide

## 1. Git Branching & Release Policy (GitHub + Jenkins)

**Principle:**
> `develop` untuk integrasi seluruh fitur, `release/*` untuk menyeleksi dan menguji fitur yang akan dirilis, `main` untuk production, dan **Git tag** (`v1.2.0`, `v1.2.1`, dst.) untuk menandai versi yang dirilis.

### Branch Responsibility
| Branch / Ref | Tanggung Jawab | Trigger Jenkins |
| :--- | :--- | :--- |
| `feature/*` | Development masing-masing fitur | Automated test (Lint + Unit + Integration) via PR ke `develop` |
| `develop` | Integrasi semua fitur & **Auto-Deploy ke Staging VPS** | Full CI + Build Images + SSH Deploy ke Staging VPS |
| `release/vX.Y.Z` | Seleksi fitur (cherry-pick dari `develop`) & QA regression | Full CI + Build Images + QA Release Gate |
| `main` | Kode Production yang stabil | Full CI verification |
| `tag vX.Y.Z` | Penanda versi release resmi | Full CI + **Manual Approval Gate** + SSH Deploy ke Production VPS |

### 12 Langkah Alur Kerja Harian & Release

```bash
# 1. Developer membuat branch feature/* dari develop
git checkout develop && git pull origin develop
git checkout -b feature/promo-engine

# 2. Develop, commit rapi, lalu push & buat Pull Request ke `develop`
git push -u origin feature/promo-engine
# -> 3. Jenkins otomatis menjalankan Lint, Unit Tests, & Integration Tests pada PR.
# -> 4. Setelah lulus & di-merge ke `develop`, Jenkins otomatis deploy ke Staging VPS.

# 5. Saat ingin release, buat branch release/v1.2.0 dari `main`
git checkout main && git pull origin main
git checkout -b release/v1.2.0

# 6. Ambil HANYA commit fitur yang siap rilis dari `develop` menggunakan cherry-pick
git cherry-pick <commit-hash-fitur-1> <commit-hash-fitur-2>
git push -u origin release/v1.2.0
# -> 7. Jenkins menjalankan full automated testing pada `release/v1.2.0`.
# -> 8. QA melakukan regression testing dan validasi di environment QA/Staging.

# 9. Jika semua testing lulus, merge `release/v1.2.0` ke `main` (via PR)
git checkout main && git pull origin main
git merge --no-ff release/v1.2.0
git push origin main

# 10. Buat Git tag versi release dan push tag ke GitHub
git tag -a v1.2.0 -m "Release v1.2.0"
git push origin v1.2.0
# -> 11. Jenkins mendeteksi tag `v1.2.0`, meminta Manual Approval, lalu deploy ke Production VPS.

# 12. Jika ada bugfix selama release, sinkronkan kembali perubahan release ke `develop`
git checkout develop && git pull origin develop
git merge --no-ff release/v1.2.0
git push origin develop
```

---

## 2. Persiapan VPS (Ubuntu 22.04 / 24.04)

Lakukan langkah berikut pada **Staging VPS** dan **Production VPS**:

### 2.1 Install Docker, Docker Compose & Firewall
```bash
sudo apt update && sudo apt upgrade -y
curl -fsSL https://get.docker.com | sudo sh

# Buat user khusus deployment agar tidak pakai root
sudo adduser --disabled-password --gecos "" deploy
sudo usermod -aG docker deploy

# Firewall (buka SSH, HTTP, HTTPS)
sudo ufw allow OpenSSH
sudo ufw allow 80/tcp
sudo ufw allow 443/tcp
sudo ufw --force enable
```

### 2.2 Generate SSH Key untuk Jenkins → VPS
Jalankan di mesin lokal atau server Jenkins:
```bash
ssh-keygen -t ed25519 -C "jenkins-vps-deploy" -f ~/.ssh/jenkins_vps_ed25519 -N ""
```
1. Salin isi **public key** (`jenkins_vps_ed25519.pub`) ke VPS:
   ```bash
   sudo mkdir -p /home/deploy/.ssh
   echo "<ISI_PUBLIC_KEY>" | sudo tee -a /home/deploy/.ssh/authorized_keys
   sudo chown -R deploy:deploy /home/deploy/.ssh
   sudo chmod 700 /home/deploy/.ssh && sudo chmod 600 /home/deploy/.ssh/authorized_keys
   ```
2. Simpan isi **private key** (`jenkins_vps_ed25519`) ke **Jenkins Credentials** (ID: `vps-ssh-key`).

### 2.3 Clone Repository & Siapkan `.env` di VPS
```bash
sudo mkdir -p /opt/ecommerce-laravel   # atau /opt/ecommerce-go
sudo chown deploy:deploy /opt/ecommerce-laravel
sudo -u deploy git clone https://github.com/sintakaridina/eccomerce-laravel.git /opt/ecommerce-laravel
# Untuk Go:
# sudo -u deploy git clone https://github.com/sintakaridina/ecommerce-go.git /opt/ecommerce-go

cd /opt/ecommerce-laravel
cat << 'EOF' > .env
SENTRY_DSN=https://your-key@oXXXX.ingest.sentry.io/XXXX
NUXT_PUBLIC_SENTRY_DSN=https://your-key@oXXXX.ingest.sentry.io/XXXX
EOF
```

### 2.4 Nginx Reverse Proxy + SSL HTTPS (Let's Encrypt)
```bash
sudo apt install -y nginx certbot python3-certbot-nginx
```
Buat `/etc/nginx/sites-available/ecommerce`:
```nginx
server {
    listen 80;
    server_name shop.domainanda.com;

    location /api/ {
        proxy_pass http://127.0.0.1:8080;
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
    }

    location / {
        proxy_pass http://127.0.0.1:3000;
        proxy_set_header Host $host;
        proxy_set_header X-Real-IP $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto $scheme;
    }
}
```
Aktifkan site & pasang SSL gratis:
```bash
sudo ln -s /etc/nginx/sites-available/ecommerce /etc/nginx/sites-enabled/
sudo nginx -t && sudo systemctl reload nginx
sudo certbot --nginx -d shop.domainanda.com
```

---

## 3. Setup Jenkins Multibranch Pipeline + GitHub Webhook

1. **Tambahkan SSH Credential di Jenkins**:
   - **Manage Jenkins → Credentials → System → Global credentials → Add Credentials**
   - Kind: `SSH Username with private key`
   - ID: `vps-ssh-key`
   - Username: `deploy`
   - Private Key: paste isi `jenkins_vps_ed25519`.
2. **Tambahkan Global Environment Variables di Jenkins**:
   - **Manage Jenkins → System → Global properties → Environment variables**:
     - `STAGING_VPS_HOST` = `<IP_STAGING_VPS>`
     - `PROD_VPS_HOST` = `<IP_PRODUCTION_VPS>`
     - `VPS_DEPLOY_USER` = `deploy`
3. **Buat Multibranch Pipeline**:
   - **New Item → Multibranch Pipeline**
   - **Branch Sources → GitHub** → masukkan URL repository (`https://github.com/sintakaridina/eccomerce-laravel.git` atau `https://github.com/sintakaridina/ecommerce-go.git`).
   - Di **Behaviors**, pastikan aktif:
     - *Discover branches* (All branches)
     - *Discover pull requests from origin*
     - *Discover tags* (wajib agar tag `v1.2.0` otomatis memicu stage Production Approval & Deploy!)
4. **Hubungkan GitHub Webhook**:
   - Di GitHub Repo → **Settings → Webhooks → Add webhook**
   - Payload URL: `https://<jenkins-domain>/github-webhook/`
   - Content type: `application/json`
   - Events: *Pushes*, *Pull requests*, *Branch or tag creation*.
