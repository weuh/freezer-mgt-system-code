# Freezer Asset Management System

A role-based mobile and web application designed to track freezer assets, manage routine inspections, and streamline fault reporting and repairs across retail outlets.

## User Roles & Features

The system supports four distinct user roles with dedicated dashboards and permissions:

* **Admin**
  * Manage system users and assign roles.
  * Schedule routine freezer inspections for field officers.
  * Assign reported repair jobs to technicians.
* **Field Officer**
  * Register new freezer assets into the system.
  * View and carry out scheduled inspections.
  * Submit completed inspection reports.
* **Outlet Owner**
  * View freezers assigned to their outlet.
  * Report freezer faults and track repair status.
* **Technician**
  * View assigned freezer repair jobs.
  * Accept repair tasks and submit detailed repair reports upon completion.

## Tech Stack

* **Frontend:** HTML, CSS (Mobile-responsive interface)
* **Backend:** PHP
* **Database:** MySQL *(XAMPP)*

## Setup & Installation

1. **Clone or Download** this repository into your local server directory (e.g., `htdocs` for XAMPP or `www` for WAMP).
2. **Database Setup:**
   * Open phpMyAdmin (or your SQL client).
   * Create a new database (e.g., `freezer_management`).
   * Import the `.sql` database file included in this repository *(update the exact filename here)*.
3. **Configure Connection:**
   * Open your database connection file (e.g., `config.php` or `db.php`) and update the host, username, password, and database name to match your local setup.
4. **Run the Application:**
   * Start Apache and MySQL in your local server environment.
   * Open your browser (or mobile emulator) and navigate to `http://localhost/your-folder-name`.
