#!/bin/bash
# Proves load balancing: 20 requests through the ALB, counts which
# instance / AZ answered each one.  Usage: ./lb_check.sh <ALB-DNS-NAME>
for i in $(seq 1 20); do curl -s "http://$1/whoami.php"; done \
 | python3 -c "import sys,json,collections; c=collections.Counter((j['instance_id'],j['availability_zone']) for j in map(json.loads,sys.stdin)); [print(f'{n:>3} requests -> {i} ({az})') for (i,az),n in c.items()]"
