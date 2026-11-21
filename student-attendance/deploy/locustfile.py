"""
Load test for the Student Attendance System (run from a laptop or a temporary
t3.micro "load generator" in a PUBLIC subnet - never from inside the ASG).

  pip install locust
  locust -f locustfile.py --host http://<ALB-DNS-NAME>

Open http://localhost:8089 and use a STEP pattern, e.g. 50 -> 150 -> 300
users (spawn rate 10/s), ~5 min per step. Watch in CloudWatch:
ASG GroupInServiceInstances, EC2 CPUUtilization (average), ALB
RequestCountPerTarget, TargetResponseTime, HTTPCode_Target_5XX_Count.

Login uses bcrypt (CPU heavy on purpose) - realistic for "everyone logs in
at the start of class", and it is what pushes average CPU over 50%.
"""
import random
from locust import HttpUser, task, between

STUDENTS = ["student@example.com", "weiming@example.com", "aisyah@example.com",
            "rajesh@example.com", "jiahui@example.com"]


class StudentUser(HttpUser):
    wait_time = between(1, 3)

    def on_start(self):
        # Each simulated user keeps its own cookie jar = its own PHP session,
        # stored in RDS, so any instance behind the ALB can serve it.
        self.client.post("/login.php", {"email": random.choice(STUDENTS), "password": "student123"},
                         name="POST /login.php")

    @task(4)
    def home(self):
        self.client.get("/index.php", name="GET /index.php")

    @task(3)
    def my_attendance(self):
        self.client.get("/my_attendance.php", name="GET /my_attendance.php")

    @task(2)
    def checkin(self):
        # DEMO42 is the seeded open class; repeat check-ins hit the UNIQUE key
        # and return "already checked in" - exercises the write + lock path.
        self.client.post("/checkin.php", {"code": "DEMO42"}, name="POST /checkin.php")

    @task(1)
    def absences(self):
        self.client.get("/absence_requests.php", name="GET /absence_requests.php")

    @task(1)
    def relogin(self):
        # Simulates new students arriving (bcrypt = CPU load).
        self.client.post("/login.php", {"email": random.choice(STUDENTS), "password": "student123"},
                         name="POST /login.php")
