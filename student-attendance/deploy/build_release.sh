#!/bin/bash
# Package the app (without secrets/git) and upload it to the private S3 bucket.
# Usage: ./deploy/build_release.sh attendance-artifacts-<id>
set -e
cd "$(dirname "$0")/.."
rm -f /tmp/attendance-app.zip
zip -qr /tmp/attendance-app.zip . -x '.env' '.git/*' 'screenshots/*'
aws s3 cp /tmp/attendance-app.zip "s3://$1/release/attendance-app.zip"
