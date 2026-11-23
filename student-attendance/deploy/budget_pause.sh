#!/bin/bash
# Run at the END of every work session (AWS CloudShell or CLI, us-east-1).
# "End Lab" only stops EC2 - ALB, RDS and NAT keep charging in the background.
set -x
REGION=us-east-1
ASG=asg-attendance
DB=attendance-db
BASTION_ID=${BASTION_ID:-}          # export BASTION_ID=i-xxxx first
aws autoscaling update-auto-scaling-group --region $REGION --auto-scaling-group-name $ASG --min-size 0 --desired-capacity 0
aws rds stop-db-instance --region $REGION --db-instance-identifier $DB || true   # auto-restarts after 7 days!
[ -n "$BASTION_ID" ] && aws ec2 stop-instances --region $REGION --instance-ids $BASTION_ID
# If you will be away > 1 day, also delete the ALB (~$0.97/day). Target group,
# launch template, ASG, VPC, subnets, SGs, endpoint and S3 cost nothing to keep.
#   aws elbv2 delete-load-balancer --region $REGION --load-balancer-arn <ALB-ARN>
# Leftover check - anything listed here is still costing money:
aws ec2 describe-nat-gateways --region $REGION --filter Name=state,Values=available --query 'NatGateways[].NatGatewayId'
aws ec2 describe-addresses --region $REGION --query 'Addresses[?AssociationId==`null`].PublicIp'
aws elbv2 describe-load-balancers --region $REGION --query 'LoadBalancers[].LoadBalancerName'
aws ec2 describe-instances --region $REGION --filters Name=instance-state-name,Values=running --query 'Reservations[].Instances[].InstanceId'
