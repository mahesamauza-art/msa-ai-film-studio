#!/usr/bin/env bash
# =====================================================================
#  MSA AI FILM STUDIO — pemasangan di VPS Ubuntu 24.04
#  Aman untuk VPS yang sudah berisi proyek lain (mis. BR9 di /opt/br9):
#   - tidak me-restart, mengubah, atau menghapus layanan/proyek lain
#   - situs Nginx terpisah (subdomain sendiri), PHP-FPM pool sendiri,
#     database + user database sendiri
#   - backup konfigurasi Nginx/PHP sebelum menambah file
#   - berhenti dengan penjelasan jika menemukan kondisi yang tidak dikenal
#  Aman dijalankan ulang (untuk update / memasang SSL setelah DNS siap).
#
#  Pemakaian (sebagai root):
#     bash deploy/install-vps.sh film.domainanda.com [email-untuk-ssl]
# =====================================================================
set -Eeuo pipefail

DOMAIN="${1:-}"
EMAIL="${2:-}"
PHPV="8.3"
DB_NAME="msa_film"
DB_USER="msa_film"
POOL="msa-film"
SITE="msa-film-studio"
APP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
STAMP="$(date +%Y%m%d_%H%M%S)"
BACKUP_DIR="/root/msa-film-backup-$STAMP"
LOG="/root/msa-film-install-$STAMP.log"

export DEBIAN_FRONTEND=noninteractive
# Jangan biarkan needrestart me-restart layanan lain (BR9, website lain) setelah apt
export NEEDRESTART_MODE=l
export NEEDRESTART_SUSPEND=1

exec > >(tee -a "$LOG") 2>&1

ok()   { echo -e "\e[32m[OK]\e[0m $*"; }
info() { echo -e "\e[36m[..]\e[0m $*"; }
warn() { echo -e "\e[33m[!!]\e[0m $*"; }
die()  { echo -e "\e[31m[STOP]\e[0m $*"; echo "Tidak ada yang dihapus. Log: $LOG"; exit 1; }
trap 'die "Perintah gagal di baris $LINENO. Kirim isi $LOG untuk diperiksa."' ERR

echo "=============================================="
echo " MSA AI FILM STUDIO — instalasi VPS"
echo " Folder aplikasi: $APP_DIR"
echo "=============================================="

# ---------------------------------------------------------------
# 0. Pemeriksaan awal (hanya membaca)
# ---------------------------------------------------------------
[[ $EUID -eq 0 ]] || die "Jalankan sebagai root (awali dengan: sudo)."
[[ -f "$APP_DIR/public/index.php" && -f "$APP_DIR/app/bootstrap.php" ]] || die "Skrip harus berada di dalam folder aplikasi (deploy/install-vps.sh)."
. /etc/os-release
[[ "${ID:-}" == "ubuntu" ]] || die "Skrip ini dibuat untuk Ubuntu (terdeteksi: ${PRETTY_NAME:-?})."
[[ "${VERSION_ID:-}" == "24.04" ]] || warn "Dibuat untuk Ubuntu 24.04, terdeteksi ${VERSION_ID:-?}. Lanjut dengan hati-hati."

if [[ -z "$DOMAIN" ]]; then
  read -rp "Subdomain untuk aplikasi (mis. film.domainanda.com): " DOMAIN
fi
DOMAIN="${DOMAIN,,}"
[[ "$DOMAIN" =~ ^([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,}$ ]] || die "Nama domain tidak valid: $DOMAIN"

for p in /usr/local/directadmin /www/server/panel /opt/cloudpanel /usr/local/cpanel /usr/local/CyberCP /usr/local/hestia; do
  if [[ -e "$p" ]]; then die "Terdeteksi panel hosting ($p). Agar tidak bentrok dengan panel, pasang lewat panel tersebut. Kirim pesan ini ke Claude untuk panduan."; fi
done

BR9_BEFORE="$(systemctl is-active br9-control 2>/dev/null || true)"
if [[ -n "$BR9_BEFORE" ]]; then info "Status BR9 sebelum instalasi: ${BR9_BEFORE} (tidak akan disentuh)"; fi

# Siapa yang memakai port 80/443?
WEB_PROC="$(ss -tlnpH 2>/dev/null | awk '$4 ~ /:(80|443)$/ {print $6}' | grep -o '"[^"]*"' | tr -d '"' | sort -u | tr '\n' ' ' || true)"
HAS_NGINX=0; command -v nginx >/dev/null 2>&1 && HAS_NGINX=1
if [[ -n "${WEB_PROC// }" ]]; then
  for proc in $WEB_PROC; do
    [[ "$proc" == "nginx" ]] || die "Port 80/443 dipakai oleh '$proc', bukan Nginx. Saya tidak mengubahnya. Kirim pesan ini ke Claude untuk dibuatkan konfigurasi yang sesuai."
  done
  ok "Nginx sudah melayani port 80/443 — situs baru ditambahkan berdampingan."
elif (( HAS_NGINX )); then
  ok "Nginx terpasang tetapi belum aktif — akan dinyalakan."
else
  ok "Port 80/443 kosong — Nginx akan dipasang."
fi

if [[ -d /etc/nginx ]]; then
  CONFLICT="$(grep -rlsE "server_name[^;]*[[:space:]]${DOMAIN//./\\.}([[:space:]]|;)" /etc/nginx/sites-enabled /etc/nginx/conf.d 2>/dev/null | grep -v "$SITE" || true)"
  [[ -z "$CONFLICT" ]] || die "Domain $DOMAIN sudah dipakai di: $CONFLICT. Pilih subdomain lain."
fi

MEM_AVAIL_MB="$(awk '/MemAvailable/ {print int($2/1024)}' /proc/meminfo)"
DISK_FREE_GB="$(df -BG --output=avail / | tail -1 | tr -dc '0-9')"
info "RAM tersedia: ${MEM_AVAIL_MB} MB · disk kosong: ${DISK_FREE_GB} GB"
(( DISK_FREE_GB >= 5 )) || die "Disk kosong kurang dari 5 GB."
(( MEM_AVAIL_MB >= 700 )) || warn "RAM tersedia rendah. Aplikasi tetap bisa jalan, tetapi render video nanti bisa lambat."

# ---------------------------------------------------------------
# 1. Backup konfigurasi yang mungkin disentuh
# ---------------------------------------------------------------
mkdir -p "$BACKUP_DIR"
if [[ -d /etc/nginx ]]; then cp -a /etc/nginx "$BACKUP_DIR/nginx"; fi
if [[ -d /etc/php ]]; then cp -a /etc/php "$BACKUP_DIR/php"; fi
ok "Backup konfigurasi: $BACKUP_DIR"

# ---------------------------------------------------------------
# 2. Paket (hanya menambah, tanpa upgrade sistem)
# ---------------------------------------------------------------
HAS_DB=0
if command -v mariadbd >/dev/null 2>&1 || command -v mysqld >/dev/null 2>&1; then HAS_DB=1; fi

PKGS=(php$PHPV-fpm php$PHPV-cli php$PHPV-mysql php$PHPV-curl php$PHPV-mbstring php$PHPV-xml php$PHPV-gd php$PHPV-zip php$PHPV-intl certbot python3-certbot-nginx git unzip fonts-dejavu-core)
(( HAS_NGINX )) || PKGS+=(nginx)
(( HAS_DB )) || PKGS+=(mariadb-server)
command -v ffmpeg >/dev/null 2>&1 || PKGS+=(ffmpeg)

info "Memasang paket: ${PKGS[*]}"
apt-get -o DPkg::Lock::Timeout=600 update -q
apt-get -o DPkg::Lock::Timeout=600 install -y -q --no-install-recommends "${PKGS[@]}"
ok "Paket terpasang (layanan lain tidak di-restart)."

systemctl is-active --quiet mariadb 2>/dev/null || systemctl is-active --quiet mysql 2>/dev/null || systemctl start mariadb 2>/dev/null || systemctl start mysql
command -v nginx >/dev/null || die "Nginx gagal terpasang."
# Situs contoh bawaan hanya dinonaktifkan bila Nginx baru dipasang oleh skrip ini
if (( ! HAS_NGINX )) && [[ -L /etc/nginx/sites-enabled/default ]]; then
  rm -f /etc/nginx/sites-enabled/default
  info "Situs contoh bawaan Nginx dinonaktifkan (Nginx baru dipasang)."
fi

# ---------------------------------------------------------------
# 3. Database sendiri
# ---------------------------------------------------------------
ENV_FILE="$APP_DIR/.env"
if [[ -f "$ENV_FILE" ]]; then
  ok "File .env sudah ada — dipakai apa adanya (tidak ditimpa)."
else
  mysql -e "SELECT 1" >/dev/null 2>&1 || die "Tidak bisa masuk MySQL/MariaDB sebagai root lewat socket. Database lama tidak disentuh. Kirim pesan ini ke Claude."
  EXISTING_TABLES="$(mysql -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$DB_NAME'")"
  [[ "$EXISTING_TABLES" == "0" ]] || die "Database '$DB_NAME' sudah ada dan berisi tabel, tetapi .env tidak ditemukan. Tidak saya ubah agar data aman."
  DB_PASS="$(php -r 'echo bin2hex(random_bytes(16));')"
  mysql -e "CREATE DATABASE IF NOT EXISTS \`$DB_NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
            CREATE USER IF NOT EXISTS '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASS';
            ALTER USER '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASS';
            GRANT ALL PRIVILEGES ON \`$DB_NAME\`.* TO '$DB_USER'@'localhost';
            FLUSH PRIVILEGES;"
  CODE="$(php -r '$c=""; $a="ABCDEFGHJKLMNPQRSTUVWXYZ23456789"; for($i=0;$i<12;$i++){$c.=$a[random_int(0,31)]; if($i%4==3&&$i<11)$c.="-";} echo $c;')"
  umask 027
  cat > "$ENV_FILE" <<EOF
APP_NAME="MSA AI FILM STUDIO"
APP_ENV=production
APP_DEBUG=false
APP_TIMEZONE=Asia/Jakarta

DB_HOST=localhost
DB_PORT=3306
DB_NAME=$DB_NAME
DB_USER=$DB_USER
DB_PASS=$DB_PASS

# Kode sekali pakai untuk halaman /install (membuat akun Owner)
INSTALL_CODE=$CODE

GEMINI_API_KEY=
GEMINI_MODEL_TEXT=gemini-2.5-flash
GEMINI_MODEL_IMAGE=
ELEVENLABS_API_KEY=

FFMPEG_PATH=$(command -v ffmpeg || true)
FFPROBE_PATH=$(command -v ffprobe || true)
# Render FFmpeg dijalankan dengan prioritas rendah agar siaran BR9 tidak tersendat
FFMPEG_NICE=15

UPLOAD_MAX_IMAGE_MB=10
UPLOAD_MAX_VIDEO_MB=500
SESSION_NAME=msa_film_session
EOF
  umask 022
  ok "Database '$DB_NAME' + user '$DB_USER' dibuat, .env ditulis."
fi
chown root:www-data "$ENV_FILE"
chmod 640 "$ENV_FILE"

# ---------------------------------------------------------------
# 4. Izin folder
# ---------------------------------------------------------------
mkdir -p "$APP_DIR"/storage/{projects,library,backups,logs,tmp,sessions}
chown -R root:root "$APP_DIR"
find "$APP_DIR" -path "$APP_DIR/storage" -prune -o -type d -exec chmod 755 {} +
find "$APP_DIR" -path "$APP_DIR/storage" -prune -o -type f -exec chmod 644 {} +
chown root:www-data "$ENV_FILE"; chmod 640 "$ENV_FILE"
chown -R www-data:www-data "$APP_DIR/storage"
chmod -R u+rwX,g+rwX,o-rwx "$APP_DIR/storage"
chmod 755 "$APP_DIR"/deploy/*.sh
ok "Izin folder diatur (hanya storage/ yang bisa ditulis web)."

# ---------------------------------------------------------------
# 5. PHP-FPM pool khusus (prioritas rendah, terisolasi di folder aplikasi)
# ---------------------------------------------------------------
POOL_FILE="/etc/php/$PHPV/fpm/pool.d/$POOL.conf"
cat > "$POOL_FILE" <<EOF
; MSA AI FILM STUDIO — pool terpisah (dibuat oleh deploy/install-vps.sh)
[$POOL]
user = www-data
group = www-data
listen = /run/php/$POOL.sock
listen.owner = www-data
listen.group = www-data
listen.mode = 0660
pm = ondemand
pm.max_children = 6
pm.process_idle_timeout = 30s
pm.max_requests = 500
process.priority = 5
php_admin_value[upload_max_filesize] = 512M
php_admin_value[post_max_size] = 520M
php_admin_value[max_execution_time] = 300
php_admin_value[memory_limit] = 256M
php_admin_value[open_basedir] = $APP_DIR/:/tmp/:/usr/bin/
php_admin_value[session.save_path] = $APP_DIR/storage/sessions
php_admin_value[upload_tmp_dir] = $APP_DIR/storage/tmp
php_admin_flag[display_errors] = off
php_admin_value[error_log] = $APP_DIR/storage/logs/php-error.log
EOF
php-fpm$PHPV -t >/dev/null 2>&1 || { rm -f "$POOL_FILE"; die "Konfigurasi PHP-FPM tidak valid — dibatalkan, pool dihapus."; }
if systemctl is-active --quiet php$PHPV-fpm; then
  systemctl reload php$PHPV-fpm     # reload halus, situs PHP lain tidak terputus
else
  systemctl enable --now php$PHPV-fpm
fi
ok "PHP-FPM pool '$POOL' aktif."

# ---------------------------------------------------------------
# 6. Situs Nginx terpisah
# ---------------------------------------------------------------
SITE_FILE="/etc/nginx/sites-available/$SITE.conf"
if [[ -f "$SITE_FILE" ]]; then
  ok "Konfigurasi Nginx $SITE sudah ada — tidak ditimpa (menjaga SSL)."
else
  LISTEN6=""
  if python3 -c 'import socket; socket.socket(socket.AF_INET6).close()' 2>/dev/null; then LISTEN6="listen [::]:80;"; fi
  cat > "$SITE_FILE" <<EOF
# MSA AI FILM STUDIO — dibuat oleh deploy/install-vps.sh
server {
    listen 80;
    $LISTEN6
    server_name $DOMAIN;
    root $APP_DIR/public;
    index index.php;

    client_max_body_size 520M;
    client_body_timeout 300s;
    access_log /var/log/nginx/$SITE.access.log;
    error_log  /var/log/nginx/$SITE.error.log;

    location ~ /\.(?!well-known) { deny all; }

    location / {
        try_files \$uri /index.php\$is_args\$args;
    }

    location = /index.php {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/$POOL.sock;
        fastcgi_read_timeout 300s;
    }

    location ~ \.php$ { return 404; }
}
EOF
fi
ln -sfn "$SITE_FILE" "/etc/nginx/sites-enabled/$SITE.conf"
if ! nginx -t 2>/tmp/msa-nginx-test.log; then
  cat /tmp/msa-nginx-test.log
  rm -f "/etc/nginx/sites-enabled/$SITE.conf" "$SITE_FILE"
  die "Uji konfigurasi Nginx gagal — situs baru dibatalkan, situs lain tidak berubah."
fi
if systemctl is-active --quiet nginx; then
  systemctl reload nginx            # reload halus, situs lain tetap berjalan
else
  systemctl enable --now nginx
fi
ok "Situs Nginx untuk $DOMAIN aktif."

if command -v ufw >/dev/null && ufw status | grep -q "Status: active"; then
  ufw allow 'Nginx Full' >/dev/null && ok "Firewall: port 80/443 diizinkan (aturan lain tidak berubah)."
fi

# ---------------------------------------------------------------
# 7. Migrasi database
# ---------------------------------------------------------------
sudo -u www-data php "$APP_DIR/bin/migrate.php"

# ---------------------------------------------------------------
# 8. Backup database harian (03:15, simpan 30 hari — hanya file backup aplikasi ini)
# ---------------------------------------------------------------
cat > /etc/cron.d/msa-film-backup <<EOF
15 3 * * * www-data php $APP_DIR/bin/backup.php >/dev/null 2>&1
45 3 * * * www-data find $APP_DIR/storage/backups -maxdepth 1 -name 'backup_*.sql*' -mtime +30 -delete
EOF
chmod 644 /etc/cron.d/msa-film-backup
echo "* * * * * www-data php $APP_DIR/bin/poll-jobs.php >/dev/null 2>&1" > /etc/cron.d/msa-film-jobs
chmod 644 /etc/cron.d/msa-film-jobs
ok "Backup database harian & pengecekan hasil AI terjadwal."

# ---------------------------------------------------------------
# 9. HTTPS (Let's Encrypt) jika DNS sudah mengarah ke VPS ini
# ---------------------------------------------------------------
SSL_STATUS="belum"
if [[ -d "/etc/letsencrypt/live/$DOMAIN" ]]; then
  SSL_STATUS="aktif"
  ok "Sertifikat SSL untuk $DOMAIN sudah ada."
else
  MYIP="$(curl -4 -fsS --max-time 8 https://api.ipify.org || true)"
  DNSIP="$(getent ahostsv4 "$DOMAIN" | awk 'NR==1{print $1}' || true)"
  # VPS ber-IP bersama (NAT, mis. Hosting Murah): IP keluar bisa berbeda dari IP publik
  # domain, jadi selama DNS terisi certbot tetap dicoba (gagal = tidak ada yang berubah).
  if [[ -n "$DNSIP" ]]; then
    if [[ "$MYIP" == "$DNSIP" ]]; then info "DNS $DOMAIN → $DNSIP cocok. Memasang SSL..."
    else info "DNS $DOMAIN → $DNSIP (IP keluar VPS: ${MYIP:-?}). Mencoba memasang SSL..."; fi
    MAILARG=(--register-unsafely-without-email); [[ -n "$EMAIL" ]] && MAILARG=(-m "$EMAIL")
    if certbot --nginx -d "$DOMAIN" --non-interactive --agree-tos "${MAILARG[@]}" --redirect; then
      SSL_STATUS="aktif"; ok "HTTPS aktif."
    else
      warn "SSL gagal dipasang. Pastikan domain sudah ditambahkan di panel provider & DNS sudah aktif, lalu jalankan ulang skrip ini. Situs tetap jalan lewat http."
    fi
  else
    warn "DNS $DOMAIN belum terisi."
    warn "Buat A record $DOMAIN → ${MYIP:-IP_VPS} di pengelola domain, tunggu beberapa menit, lalu jalankan ulang skrip ini."
  fi
fi

# ---------------------------------------------------------------
# 10. Verifikasi
# ---------------------------------------------------------------
HTTP_CODE="$(curl -s -o /dev/null -w '%{http_code}' -H "Host: $DOMAIN" http://127.0.0.1/login || true)"
[[ "$HTTP_CODE" == "200" || "$HTTP_CODE" == "301" ]] && ok "Aplikasi merespons (HTTP $HTTP_CODE)." || warn "Aplikasi merespons HTTP $HTTP_CODE — cek $APP_DIR/storage/logs/ dan /var/log/nginx/$SITE.error.log"

BR9_AFTER="$(systemctl is-active br9-control 2>/dev/null || true)"
if [[ -n "$BR9_BEFORE" ]]; then
  [[ "$BR9_BEFORE" == "$BR9_AFTER" ]] && ok "BR9 tetap: $BR9_AFTER" || warn "Status BR9 berubah: $BR9_BEFORE → $BR9_AFTER (skrip ini tidak menyentuh BR9; periksa: systemctl status br9-control)"
fi

trap - ERR
SCHEME="http"; [[ "$SSL_STATUS" == "aktif" ]] && SCHEME="https"
USERS="$(sudo -u www-data php -r 'require "'"$APP_DIR"'/app/bootstrap.php"; echo App\Core\Database::value("SELECT COUNT(*) FROM users");' 2>/dev/null || echo 0)"
echo
echo "=============================================="
echo " SELESAI"
echo "=============================================="
if [[ "$USERS" == "0" ]]; then
  CODE_NOW="$(grep -E '^INSTALL_CODE=' "$ENV_FILE" | cut -d= -f2-)"
  echo " 1. Buka di HP : $SCHEME://$DOMAIN/install"
  echo " 2. Kode setup : $CODE_NOW"
  echo "    (jangan bagikan kode ini; hanya untuk membuat akun Owner)"
else
  echo " Buka: $SCHEME://$DOMAIN"
fi
echo
echo " SSL           : $SSL_STATUS"
echo " Folder        : $APP_DIR"
echo " Backup config : $BACKUP_DIR"
echo " Log instalasi : $LOG"
echo "=============================================="
