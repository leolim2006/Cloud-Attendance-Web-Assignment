<?php
// Load-balancing demo: shows which EC2 instance and Availability Zone served
// this request. Refresh (or curl in a loop) through the ALB and the answer
// alternates between instances in us-east-1a and us-east-1b.
// No database access and no login (like healthz.php), so it's cheap to call.
date_default_timezone_set('Asia/Kuala_Lumpur');
require 'helpers.php';
$id = server_identity();
header('Content-Type: application/json');
header('Cache-Control: no-store');
echo json_encode(['instance_id' => $id['instance_id'], 'availability_zone' => $id['az'], 'time' => date('c')]), "\n";
