# Pause the system after a work session: servers to 0, stop RDS and the bastion, delete the ALB.
source ~/att.env; export AWS_DEFAULT_REGION=us-east-1
aws autoscaling update-auto-scaling-group --auto-scaling-group-name asg-attendance --min-size 0 --desired-capacity 0
aws rds stop-db-instance --db-instance-identifier attendance-db --query 'DBInstance.DBInstanceStatus' --output text
IDS=$(aws ec2 describe-instances --filters Name=tag:Name,Values=bastion,attendance-test Name=instance-state-name,Values=running --query 'Reservations[].Instances[].InstanceId' --output text); [ -n "$IDS" ] && aws ec2 stop-instances --instance-ids $IDS --query 'StoppingInstances[].[InstanceId,CurrentState.Name]' --output text
bash ~/alb_down.sh
echo PAUSED
