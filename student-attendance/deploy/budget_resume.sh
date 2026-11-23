#!/bin/bash
# Start of a work session / presentation day. Start RDS FIRST (~5-8 min).
set -x
REGION=us-east-1
aws rds start-db-instance --region $REGION --db-instance-identifier attendance-db || true
aws rds wait db-instance-available --region $REGION --db-instance-identifier attendance-db
aws autoscaling update-auto-scaling-group --region $REGION --auto-scaling-group-name asg-attendance --min-size 2 --desired-capacity 2
