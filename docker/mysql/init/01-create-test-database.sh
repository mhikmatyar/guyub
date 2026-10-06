#!/bin/sh
# Membuat database untuk test otomatis (phpunit.xml: DB_DATABASE=guyub_test).
# Dijalankan image mysql hanya saat volume data masih kosong (development).
mysql -uroot -p"$MYSQL_ROOT_PASSWORD" <<SQL
CREATE DATABASE IF NOT EXISTS guyub_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON guyub_test.* TO '$MYSQL_USER'@'%';
FLUSH PRIVILEGES;
SQL
