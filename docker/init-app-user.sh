#!/bin/bash
# Dijalankan sekali saat volume MySQL masih kosong, setelah schema.sql.
# Membuat user aplikasi lalu memberi izin minimum dari grants.sql.
set -euo pipefail

# Password dibatasi agar aman disisipkan ke SQL (lihat README: openssl rand -hex 24).
for value in "$APP_DB_PASSWORD" "$MAINT_DB_PASSWORD"; do
  case "$value" in
    ''|*[!A-Za-z0-9_-]*)
      echo "DB_PASSWORD dan MAINT_DB_PASSWORD hanya boleh huruf, angka, _ dan -" >&2
      exit 1
      ;;
  esac
done

export MYSQL_PWD="$MYSQL_ROOT_PASSWORD"
mysql -uroot --protocol=socket <<SQL
CREATE USER 'perpus_app'@'%' IDENTIFIED BY '${APP_DB_PASSWORD}';
CREATE USER 'perpus_maint'@'%' IDENTIFIED BY '${MAINT_DB_PASSWORD}';
SQL
# Keduanya terhubung dari container lain, jadi host-nya '%'.
cat /usr/local/share/sipustaka-grants.sql /usr/local/share/sipustaka-grants-maint.sql \
  | sed "s/@'localhost'/@'%'/g" | mysql -uroot --protocol=socket
unset MYSQL_PWD
