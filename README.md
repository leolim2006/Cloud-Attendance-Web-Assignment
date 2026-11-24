# AMIT3253 Cloud Computing for Business (202609): Student Attendance System on AWS

Group: Leo Lim (leader), Lee Wei Jian, Poh Cuang Xu.

- [`student-attendance/`](student-attendance/) is our app: PHP + MySQL. Lecturers open check-in
  and get a 6-digit code and a QR code; students check in with the code; lecturers can also
  mark attendance by hand. See its README for features, demo logins and how to run it.
- [`student-attendance/deploy/`](student-attendance/deploy/) has the scripts we use on AWS
  (server setup, user data, release build, pause, rolling update, load balancer rebuild).
- [`AMIT3253 Assignment (202609).md`](AMIT3253%20Assignment%20(202609).md) is the assignment brief.

## Run it on your own PC

1. Install XAMPP and start Apache and MySQL.
2. Copy `student-attendance` into `C:\xampp\htdocs\`.
3. In phpMyAdmin, import `student-attendance/schema.sql`.
4. Open http://localhost/student-attendance/login.php and log in with `2600001` / `admin123` (all logins are in student-attendance/README.md).

## Put a new version on AWS

Zip the contents of `student-attendance` (no `.env`, no `.pem`) as `attendance-app.zip`, upload it
to `s3://attendance-release/release/`, then run `bash ~/s7.sh v<next number>` in CloudShell.
