# Delete the load balancer to save lab credit (it has no stop button). alb_up.sh rebuilds it.
export AWS_DEFAULT_REGION=us-east-1
A=$(aws elbv2 describe-load-balancers --names alb-attendance --query 'LoadBalancers[0].LoadBalancerArn' --output text 2>/dev/null)
[ -z "$A" ] || [ "$A" = None ] && { echo 'ALB already gone'; exit 0; }
aws elbv2 delete-load-balancer --load-balancer-arn $A && aws elbv2 wait load-balancers-deleted --load-balancer-arns $A && echo ALB-DELETED
