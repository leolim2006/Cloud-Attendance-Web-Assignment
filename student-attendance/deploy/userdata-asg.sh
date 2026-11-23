#!/bin/bash
# =============================================================================
# EC2 user data for the LAUNCH TEMPLATE (instances launched by the ASG from
# the golden AMI). The AMI already has Apache, PHP and the app, so boot is
# fast (~60 s to healthy) - this only refreshes the DB settings and clears the
# cached instance identity so the footer/whoami.php show the NEW instance ID.
# =============================================================================
DB_HOST="CHANGE-ME.xxxxxxxx.us-east-1.rds.amazonaws.com"
DB_USER="admin"
DB_PASS="CHANGE-ME"
DB_NAME="attendance_db"
cat > /var/www/html/.env <<ENV
DB_HOST=$DB_HOST
DB_USER=$DB_USER
DB_PASS=$DB_PASS
DB_NAME=$DB_NAME
ENV
chown apache:apache /var/www/html/.env && chmod 640 /var/www/html/.env
rm -f /tmp/amit3253_identity.json
systemctl restart php-fpm httpd
