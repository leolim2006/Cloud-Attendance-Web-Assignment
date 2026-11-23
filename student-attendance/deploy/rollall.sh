# Replace every server in the Auto Scaling group one at a time (the Learner Lab blocks instance refresh)
TG=$(aws elbv2 describe-target-groups --names tg-attendance --query 'TargetGroups[0].TargetGroupArn' --output text)
for i in $(aws autoscaling describe-auto-scaling-groups --auto-scaling-group-names asg-attendance --query 'AutoScalingGroups[0].Instances[].InstanceId' --output text); do
 aws autoscaling terminate-instance-in-auto-scaling-group --instance-id $i --no-should-decrement-desired-capacity >/dev/null && echo "term $i"
 sleep 90
 until [ "$(aws elbv2 describe-target-health --target-group-arn $TG --query "length(TargetHealthDescriptions[?TargetHealth.State=='healthy'])" --output text)" = "2" ]; do sleep 15; done
 echo "healthy after $i"
done
echo ROLL-DONE
