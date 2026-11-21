#!/bin/bash
# =============================================================================
# ONE-SERVER TEST SETUP (learning step, before the full 2-AZ design)
# Apache + PHP + MariaDB all on one EC2 instance (Amazon Linux 2023).
#
# On the server, after copying the zip there:
#   unzip -q student-attendance-enhanced.zip -d app
#   sudo bash app/deploy/setup_single_server.sh
#
# Safe to run again: it reuses the database and only resets the password.
# =============================================================================
set -euo pipefail
APP_DIR="$(cd "$(dirname "$0")/.." && pwd)"
DB_PASS="$(openssl rand -hex 12)"

echo "== 1/5 Installing Apache, PHP and MariaDB"
dnf install -y httpd php php-mysqlnd php-mbstring php-fpm mariadb105-server
systemctl enable --now mariadb php-fpm httpd

echo "== 2/5 Creating the database and its user"
mysql -u root -e "CREATE DATABASE IF NOT EXISTS attendance_db;
  CREATE USER IF NOT EXISTS 'attendance'@'localhost' IDENTIFIED BY '$DB_PASS';
  ALTER USER 'attendance'@'localhost' IDENTIFIED BY '$DB_PASS';
  GRANT ALL ON attendance_db.* TO 'attendance'@'localhost'; FLUSH PRIVILEGES;"

echo "== 3/5 Loading tables and demo users (first run only)"
if ! mysql -u root -e "SELECT 1 FROM attendance_db.users LIMIT 1" >/dev/null 2>&1; then
  mysql -u root < "$APP_DIR/schema.sql"
fi

echo "== 4/5 Copying the webpages into /var/www/html"
rm -rf /var/www/html/*
cp -r "$APP_DIR"/. /var/www/html/
rm -f /var/www/html/*.pem /var/www/html/*.ppk   # never publish an SSH key
cat > /var/www/html/.env <<ENV
DB_HOST=localhost
DB_USER=attendance
DB_PASS=$DB_PASS
DB_NAME=attendance_db
ENV
cp /var/www/html/deploy/apache-attendance.conf /etc/httpd/conf.d/attendance.conf
chown -R apache:apache /var/www/html
chmod 640 /var/www/html/.env
chmod -R 775 /var/www/html/uploads

echo "== 5/5 Restarting the web server"
systemctl restart php-fpm httpd

TOKEN=$(curl -s -X PUT http://169.254.169.254/latest/api/token -H "X-aws-ec2-metadata-token-ttl-seconds: 60")
IP=$(curl -s -H "X-aws-ec2-metadata-token: $TOKEN" http://169.254.169.254/latest/meta-data/public-ipv4 || true)
echo
echo "Health check: $(curl -s localhost/healthz.php)"
echo ".env blocked: $(curl -s -o /dev/null -w '%{http_code}' localhost/.env) (403 is good)"
echo "Done. Open http://$IP/ and log in as student@example.com / student123"
