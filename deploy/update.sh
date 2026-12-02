#!/usr/bin/env bash
# =====================================================================
#  MSA AI FILM STUDIO — update aplikasi di VPS (aman, data tetap)
#  Pemakaian:  bash /var/www/msa-film-studio/deploy/update.sh
#  1. Backup database   2. Ambil kode terbaru dari GitHub
#  3. Jalankan migrasi baru (hanya menambah)   4. Rapikan izin folder
#  Tidak menyentuh .env, storage/ (file proyek), atau layanan lain.
# =====================================================================
set -Eeuo pipefail
APP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$APP_DIR"
ok()  { echo -e "\e[32m[OK]\e[0m $*"; }
die() { echo -e "\e[31m[STOP]\e[0m $*"; exit 1; }
trap 'die "Update gagal di baris $LINENO. Data tidak dihapus; kirim pesan ini ke Claude."' ERR

[[ $EUID -eq 0 ]] || die "Jalankan sebagai root."
[[ -f .env ]] || die "File .env tidak ditemukan di $APP_DIR."

# Pastikan web/CLI www-data bisa membaca .env (tanpa mengubah isinya)
chown root:www-data .env && chmod 640 .env

OLD="$(grep -oP "APP_VERSION', '\K[^']+" app/bootstrap.php || echo '?')"

if [[ "${MSA_POST_PULL:-}" != "1" ]]; then
  sudo -u www-data php bin/backup.php
  git config --global --add safe.directory "$APP_DIR" 2>/dev/null || true
  git fetch -q origin
  if ! git diff --quiet || ! git diff --cached --quiet; then
    git stash push -q -m "update-$(date +%Y%m%d_%H%M%S)" && ok "Perubahan lokal disimpan di git stash (tidak dihapus)."
  fi
  git pull -q --ff-only origin main
  ok "Kode terbaru diambil."
  # Lanjutkan dengan versi skrip yang baru diambil
  MSA_POST_PULL=1 MSA_OLD_VERSION="$OLD" exec bash "$APP_DIR/deploy/update.sh"
fi
OLD="${MSA_OLD_VERSION:-$OLD}"

sudo -u www-data php bin/migrate.php

mkdir -p storage/{projects,library,backups,logs,tmp,sessions}
chown -R www-data:www-data storage
chmod -R u+rwX,g+rwX,o-rwx storage
chown root:www-data .env && chmod 640 .env
chmod 755 deploy/*.sh
systemctl reload php8.3-fpm 2>/dev/null || true

# Font untuk subtitle Film Editor (kecil, sekali pasang)
if ! fc-list 2>/dev/null | grep -qi dejavu; then
  DEBIAN_FRONTEND=noninteractive apt-get install -y -q fonts-dejavu-core >/dev/null 2>&1 && ok "Font subtitle dipasang." || true
fi

# Cron: cek hasil gambar/video AIport tiap menit (aman bila AIport belum dipakai)
cat > /etc/cron.d/msa-film-jobs <<CRON
* * * * * www-data php $APP_DIR/bin/poll-jobs.php >/dev/null 2>&1
CRON
chmod 644 /etc/cron.d/msa-film-jobs

NEW="$(grep -oP "APP_VERSION', '\K[^']+" app/bootstrap.php || echo '?')"
trap - ERR
echo
ok "Update selesai: $OLD → $NEW"
