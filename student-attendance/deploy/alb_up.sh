# Rebuild the load balancer (same subnets, security group and target group). Prints the new address.
# ~/alb.env holds ALB_SUBNETS and ALB_SG, saved before the first delete.
export AWS_DEFAULT_REGION=us-east-1; source ~/alb.env
if aws elbv2 describe-load-balancers --names alb-attendance >/dev/null 2>&1; then echo 'ALB already there'; else
A=$(aws elbv2 create-load-balancer --name alb-attendance --type application --scheme internet-facing --subnets $ALB_SUBNETS --security-groups $ALB_SG --query 'LoadBalancers[0].LoadBalancerArn' --output text)
TG=$(aws elbv2 describe-target-groups --names tg-attendance --query 'TargetGroups[0].TargetGroupArn' --output text)
aws elbv2 create-listener --load-balancer-arn $A --protocol HTTP --port 80 --default-actions Type=forward,TargetGroupArn=$TG >/dev/null
aws elbv2 wait load-balancer-available --load-balancer-arns $A; fi
echo "WEBSITE: http://$(aws elbv2 describe-load-balancers --names alb-attendance --query 'LoadBalancers[0].DNSName' --output text)"
