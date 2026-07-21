# FleetKM - Fleet Odometer Tracking & Management System

FleetKM is a lightweight web application designed for mileage tracking and checklist inspection management in operational environments. It allows field operators to submit verified odometer logs on the move while providing management with full oversight over fleet status, historical data corrections, and audit trails.

Built for compatibility with standard local environments running **PHP 5.6+**, **MySQL via PDO**, **BCRYPT password hashing**, and strict server-side validation.

---

## Key Modules & Core Functions

### 1. Role-Based Access Control (RBAC)
* **Access Profiles**: Supports three explicit user roles: `admin` (Administrator), `manager` (Responsible), and `agent` (Field Operator).
* **Account Enforcement**: Suspended user accounts lose active access immediately, terminating their session and clearing local cookies.
* **Credential Invalidation**: Changing a password (either via self-service or through an admin reset) invalidates active sessions across other devices on the next request.
* **Data Security**: All database queries execute exclusively through prepared PDO statements.

### 2. Operational Dashboard
* **Scoped Metrics**: Administrators and Managers receive enterprise-wide statistics (active vehicle counts, open checklists, unresolved alerts). Field Agents see a streamlined view limited strictly to their assigned tasks.
* **Quick Navigation**: Field agents can navigate directly from their dashboard to the first unread vehicle within an assigned list.

### 3. Vehicle Registry
* **Read-Only Odometers**: Current mileage cannot be edited directly on a vehicle's profile sheet; it updates solely through valid reading submissions.
* **Plate Normalization**: Registration numbers are stripped of spaces and hyphens before conversion to uppercase to maintain database uniqueness constraints.
* **Asset Details**: Registers VIN codes, assigned driver names, ownership structures (Company-owned vs. Rental), operational statuses, and deployment dates.

### 4. Checklist & Tournée Management
* **Flexible Assignment**: Managers can assign vehicles to a reading list individually or in batches (filtered by Department or Category)[cite: 1].
* **Scheduling**: Set specific start dates and overdue deadlines for each checklist[cite: 1].
* **Transactional Writes**: Database insertions for `reading_lists` and `reading_list_vehicles` execute inside MySQL transactions to guarantee data integrity[cite: 1].

### 5. Odometer Logging & OCR Simulation
* **Mobile Layout**: Form layout optimized for smartphone screens to facilitate field entries[cite: 1].
* **OCR Counter Scanning**: Simulates character recognition on a dashboard photograph. The agent triggers the analysis, then reviews the suggested figure before confirming[cite: 1].
* **Anomaly Safeguards**: A mandatory explanation comment is required whenever a reported mileage jump exceeds 1,000 km from the previous record[cite: 1].
* **Automated Completion**: Checklist progress updates in real time, shifting a list status to `completed` once all listed vehicles receive a valid entry[cite: 1].

### 6. Audit Trail, Reading Corrections & Data Export
* **Historical Master Log**: A complete chronological register recording all submitted readings, complete with input mode badges, distance deltas, operator notes, and timestamps[cite: 1].
* **Audited Corrections**: Admins and Managers can correct historical entries by submitting a justification reason[cite: 1]. Modifying a past entry automatically recalculates the vehicle's current odometer value[cite: 1].
* **Reports Directory (`reports/`)**:
  - `reports/export-vehicles.php`: Generates a downloadable CSV listing active fleet vehicles[cite: 1].
  - `reports/export-readings.php`: Exports mileage log history matching applied date, agent, or plate filters to CSV format[cite: 1].

### 7. Interface Theme Engine
* Includes a navbar theme switcher (light/dark mode).
* Executes theme scripts early in the header to prevent background flashes during page load.
* Features Bootstrap UI components styled for dark mode grids.

---

## Automated Schema Synchronization

The application includes a startup schema checker built into `config/database.php`. On every initial request, the script checks the database structure against expected tables. It automatically adds missing columns (e.g., `email`, `status` in `users`; `vin`, `dummy_driver`, `ownership_type` in `vehicles`) and creates support tables (such as `activity_logs`) without requiring manual migration scripts.

---

## 🔌 REST API Reference

FleetKM includes a secure REST API for external applications. 

### Authentication
Every API request must be authenticated with a user-specific **API Key**. Pass the key using one of the following methods:
* **HTTP Header (Recommended)**: `X-API-KEY: your_api_key_here`
* **Query Parameter**: `?api_key=your_api_key_here`

*Invalid keys return `401 Unauthorized`. Suspended accounts return `403 Forbidden`.*

### Endpoints

#### 1. Vehicles Endpoint (`/api/vehicles.php`)
* **GET `/api/vehicles.php`**: Fetches active vehicles.
  * *Parameters*: `id` (optional, for a single vehicle), `plate` (optional, search filter), `department_id` (optional, filter).
* **POST `/api/vehicles.php`** *(Admin/Manager Only)*: Creates or modifies a vehicle.
  * *Input*: JSON raw body or url-encoded form.
  * *Parameters*: `id` (provide to edit, omit to create), `plate` (required), `vin`, `model_id` (required), `type_vehicule`, `department_id`, `dummy_driver`, `ownership_type`, `status`.

#### 2. Readings Endpoint (`/api/readings.php`)
* **GET `/api/readings.php`**: Fetches readings history.
  * *Parameters*: `plate`, `agent_id`, `date_from`, `date_to`. (Agents only receive their own submissions).
* **POST `/api/readings.php`**: Submits a new odometer reading.
  * *Input*: JSON raw body or url-encoded form.
  * *Parameters*: `vehicle_id` (required), `list_id` (optional), `mileage_value` (required, positive number), `comment` (required if mileage gap is > 1000 km).

---

## Project Directory Structure

```text
c:/xampp/htdocs/fleetkm/
│
├── api/                     # REST API endpoints
│   ├── auth.php             # API key auth logic
│   ├── readings.php         # Readings REST router
│   └── vehicles.php         # Vehicles REST router
│
├── assets/                  # Local CSS, JS, and icons
│   ├── css/
│   │   └── bootstrap.min.css
│   └── js/
│       └── bootstrap.min.js
│
├── config/                  # Database connection & schema integrity scripts
│   └── database.php
│
├── includes/                # Shared authentication guards and navigation layouts
│   └── auth.php
│
├── reading_lists/           # Inspection tour management
│   ├── create.php           # Checklist builder
│   ├── index.php            # Active lists directory
│   └── view.php             # Progress tracking view
│
├── readings/                # Odometer records
│   ├── create.php           # Mobile log entry form (includes OCR simulation)
│   ├── correct.php          # Audit entry correction page
│   └── history.php          # Master mileage log
│
├── reports/                 # Data export scripts
│   ├── export-vehicles.php  # CSV vehicle exporter
│   └── export-readings.php  # CSV log exporter
│
├── users/                   # Account management
│   ├── create.php           # New user registration (BCRYPT)
│   ├── edit.php             # User profile and permissions editor
│   ├── reset_password.php   # Credential reset form
│   └── index.php            # User directory
│
├── sql/                     # Master SQL schema files
│   ├── schema.sql
│   └── seed.sql
│
├── dashboard.php            # Primary workspace view
├── login.php                # User login screen
├── logout.php               # Session termination script
└── README.md                # System documentation