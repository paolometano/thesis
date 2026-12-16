# Installation Manual
## BSCS Academic Advising System
Silay Institute, Incorporated

### 1. Purpose

This manual describes how to prepare and run the BSCS Academic Advising System in a local Windows environment using XAMPP.

The repository contains the PHP application source code and automated Rules Engine tests. The current repository documentation states that it does not include a database dump. A database export or approved SQL schema and seed file from the working development installation is therefore required before a clean installation can be completed.

### 2. Requirements

#### Software
- Windows 10 or Windows 11.
- XAMPP with Apache, PHP 8.x, and MySQL/MariaDB.
- A modern web browser.
- Git (optional, if cloning from GitHub).
- phpMyAdmin (included with XAMPP) or another MySQL administration tool.

#### Recommended local environment
- PHP 8.x compatible with the project.
- MySQL or MariaDB supported by the installed XAMPP release.
- Apache with PHP enabled.
- A local database account with permission to create and modify the project database.

### 3. Prepare the installation files

1. Obtain the complete project source from the official project repository:
   https://github.com/paolometano/thesis
2. Download the repository as a ZIP file or clone it using Git.
3. Extract or copy the project folder to the XAMPP web directory:
   `C:\\xampp\\htdocs\\thesis`
4. Confirm that the folder contains at least:
   - `home.php`
   - `index.php`
   - `teacher_login.php`
   - `teacher_portal.php`
   - `config/`
   - `models/`
   - `views/`
   - `assets/`
   - `scripts/`
   - `docs/`

Do not copy only the PHP entry files. The application depends on the supporting folders.

### 4. Start XAMPP

1. Open XAMPP Control Panel.
2. Start Apache.
3. Start MySQL.
4. Confirm that both services show a running status.
5. If a service fails to start, resolve the port conflict or configuration error before continuing.

### 5. Create and import the database

1. Open phpMyAdmin at:
   `http://localhost/phpmyadmin`
2. Create the database using the database name configured for the installation. The repository's project README identifies `advising` as the current local database name.
3. Import the approved SQL database export supplied by the development team.
4. Wait for the import to finish.
5. Confirm that the required tables and curriculum data exist.

Important: The public repository does not currently include a database dump. Do not continue with a blank database. Obtain a fresh SQL export from the working development database, or obtain the approved schema and seed data from the project maintainers. Use fictional or anonymized student records for the submission/demo copy. Never place real student data or production credentials in the public repository.

### 6. Configure the database connection

1. Open `config/app.php`.
2. Locate the database connection settings.
3. Set the database host, port, database name, username, and password for the local XAMPP installation.
4. Use the local database account created for this installation.
5. Save the file.
6. Keep real credentials out of Git and out of public documentation.

Do not copy production hosting credentials into the local configuration.

### 7. Open the application

1. Open a browser.
2. Visit:
   `http://localhost/thesis/home.php`
3. The main login page should appear.
4. Teachers use:
   `http://localhost/thesis/teacher_login.php`
5. Sign in with credentials created through the approved account setup process.

Do not assume a default username or password. Obtain the authorized initial account credentials from the system administrator. Change temporary credentials immediately after the first login.

### 8. Initial verification

After installation, verify the following:

- [ ] Apache and MySQL remain running.
- [ ] The main login page loads.
- [ ] The Teacher Login page loads.
- [ ] A valid Super Admin account can sign in.
- [ ] A valid Program Head account can sign in.
- [ ] A valid Teacher account can sign in.
- [ ] Unauthorized users cannot open protected pages.
- [ ] Student records load.
- [ ] Curriculum and prerequisite data load.
- [ ] Student audit displays course statuses.
- [ ] Risk classification displays an explanation.
- [ ] Teacher assignments and class rosters load.
- [ ] Grade entry and submission workflow works.
- [ ] Reports can be viewed or printed.
- [ ] No unexpected PHP or database errors appear in the application logs.

Use test records only. Do not verify the installation using real student data unless the institution has authorized it.

### 9. Run the Rules Engine verification tests

Open Command Prompt or PowerShell and change to the project folder:

```powershell
cd C:\xampp\htdocs\thesis
C:\xampp\php\php.exe scripts\test_rules_engine.php
```

Review the output. The expected final status is:

```text
RULES ENGINE STATUS: ALL AUTOMATED TESTS PASSED
```

The script checks rule-based risk classification, GWA boundaries, INC/DRP warnings, Year 4 advisory handling, prerequisite chains, and unit-load limits. It explicitly marks the advising-record database integration test as NOT RUN because that test requires an isolated MySQL integration environment. Do not describe this script as proof that every application module has passed end-to-end testing.

### 10. Common installation problems

| Problem | Possible cause and action |
|---|---|
| Apache will not start | Check whether another program uses port 80 or 443. |
| MySQL will not start | Check whether another MySQL service uses port 3306. |
| Database connection error | Confirm MySQL is running and the settings in `config/app.php` match the imported database. |
| Unknown database | Create the configured database and import the approved SQL dump. |
| Missing table error | Confirm that the correct database export and required migrations were imported. |
| Login fails | Confirm that the account exists and that its credentials are correct. |
| Blank or error page | Check PHP compatibility and review the application log files. |
| CSS or JavaScript is missing | Confirm that the complete `assets/` directory was copied and that the project URL is correct. |

### 11. Backup and maintenance

Before changing the database or application files:

1. Stop users from making changes.
2. Export the database using phpMyAdmin.
3. Copy the complete project folder.
4. Store the backup in a restricted location.
5. Apply changes to a separate test copy first.
6. Verify the system before returning it to use.

Do not run destructive database upgrades on the only copy of the database. Review migration instructions and back up the database before applying any migration.

### 12. Removal

1. Back up the database if records must be retained.
2. Stop Apache and MySQL if the local environment is no longer needed.
3. Remove the project folder from `htdocs` only after confirming that the backup is complete.
4. Remove the local database only when the institution authorizes its deletion.

### 13. Installation handover record

Complete this record during the actual installation:

- Installation date: ____________________
- Computer / workstation: ____________________
- Windows version: ____________________
- XAMPP version: ____________________
- PHP version: ____________________
- MySQL/MariaDB version: ____________________
- Database name: ____________________
- Project folder: ____________________
- Rules Engine test result: ____________________
- Installed by: ____________________
- Verified by: ____________________

Do not write passwords in this document.
