#!/bin/bash
# =============================================================================
# EC2 user data - BUILD instance (run ONCE to make the golden AMI).
# Launch: Amazon Linux 2023, t3.micro, PRIVATE app subnet, sg-app,
#         IAM instance profile = LabInstanceProfile.
# Works WITHOUT a NAT gateway: dnf and "aws s3 cp" both reach S3 through the
# S3 gateway VPC endpoint on rt-private-app.
# Replace the 5 values below before pasting.
# =============================================================================
BUCKET="attendance-artifacts-CHANGE-ME"
DB_HOST="CHANGE-ME.xxxxxxxx.us-east-1.rds.amazonaws.com"
DB_USER="admin"
DB_PASS="CHANGE-ME"
DB_NAME="attendance_db"
set -euxo pipefail
exec > /var/log/attendance-userdata.log 2>&1

dnf install -y httpd php php-mysqlnd php-mbstring php-fpm mariadb105 unzip
systemctl enable --now php-fpm httpd

aws s3 cp "s3://$BUCKET/release/attendance-app.zip" /tmp/app.zip --region us-east-1
rm -rf /var/www/html/*
unzip -oq /tmp/app.zip -d /var/www/html
cp /var/www/html/deploy/apache-attendance.conf /etc/httpd/conf.d/attendance.conf

cat > /var/www/html/.env <<ENV
DB_HOST=$DB_HOST
DB_USER=$DB_USER
DB_PASS=$DB_PASS
DB_NAME=$DB_NAME
ENV
chown -R apache:apache /var/www/html
chmod 640 /var/www/html/.env
chmod -R 775 /var/www/html/uploads
systemctl restart php-fpm httpd
