# Document Request System

A web-based Document Request System that allows enrolled students to request school documents online. 

## Features

### For Students
- Student Registration and Login using Student Number
- Request documents online (TOR, Certificate of Enrollment, Good Moral, etc.)
- Track request status in real-time
- FAQ page and Forgot Password

### For Admin
- Admin Dashboard (admindashboard.php)
- View and Manage Document Requests (admin_requests.php)
- Verify student enrollment status using Enrollment Database
- Approve / Reject requests with reason
- Auto-expiry check for pending requests (check_expired.php)

## Verification Process
1. Student registers using their official Student Number.
2. System checks if the Student Number exists in the Enrollment Database.
3. If enrolled, the student can request documents.
4. Admin reviews the request with the student's enrollment profile before approving.

## Technologies Used
- PHP
- MySQL
- HTML, CSS, JavaScript
- Composer / PHPMailer for email notifications
- XAMPP

## How to Run
1. Clone this repository:
   git clone https://github.com/nellediamsay-cell/document_system
2. Copy the folder to `C:\xampp\htdocs\`
3. Open phpMyAdmin and import dashboard_db.sql
4. Update database connection in db.php if needed
5. Run on browser: http://localhost/document_system

## Database File
Use dashboard_db.sql as the final database file. The other SQL files (dashboard_db (2).sql, dashboard_db_update.sql) are backup / update files during development.

## Main Files
- admindashboard.php - Admin Dashboard
- admin_requests.php - Admin Request Management
- db.php - Database Connection
- functions.php - System Functions
- check_expired.php - Auto-expiry of Requests
- forgot_password.php - Forgot Password
- faq.html - FAQ Page
