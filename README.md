# BSCS Academic Advising System

A web-based, rule-based decision support system for monitoring BSCS student academic records and supporting academic advising at Silay Institute.

## Project overview

The system helps authorized academic staff review student grades, evaluate course prerequisites, identify academic deficiencies, and prepare advising reports.

### Main modules

- Program Head Dashboard: reviews student academic records and advising information.
- Teacher Portal: supports grade entry for assigned classes.
- Rules Engine: evaluates grades, prerequisites, academic risk, and unit-load limits.
- Reports: presents academic assessment information for advising.

## System architecture

```mermaid
flowchart TD
    A["Program Head / Teacher"] --> B["Web Interface"]
    B --> C["PHP Backend"]
    C --> D["Authentication and Session Management"]
    C --> E["Academic Advising Modules"]
    E --> F["Rules Engine"]
    F --> G["Prerequisite Checking"]
    F --> H["Grade Evaluation"]
    F --> I["Risk Classification"]
    D --> J[("MySQL Database")]
    G --> J
    H --> J
    I --> J
    E --> K["Program Head Dashboard"]
    E --> L["Teacher Portal"]
    L --> M["Grade Entry"]
    M --> J
    K --> N["Student Academic Records"]
    K --> O["Advising Reports"]
```

## Technology stack

- PHP
- MySQL / MariaDB
- Bootstrap 5
- HTML, CSS, and JavaScript
- XAMPP for local development
- GitHub Actions for automated PHP checks

## Local setup

1. Install XAMPP with PHP and MySQL.
2. Clone or copy this repository into your XAMPP `htdocs` directory.
3. Create a local MySQL database. The current configuration uses the database name `advising`.
4. Import your approved database schema and test data. Do not use real student records in a public repository.
5. Review `config/app.php` and set the database host, name, username, and password for your local environment.
6. Start Apache and MySQL from the XAMPP Control Panel.
7. Open the project through `http://localhost/thesis/` if the folder is named `thesis`.

The repository currently does not include a database dump. You must provide the schema separately to run the system.

## Run the automated Rules Engine tests

From the project root, run:

```bash
php scripts/test_rules_engine.php
```

GitHub Actions also runs the Rules Engine test script and checks PHP syntax when code is pushed to `main` or a pull request targets `main`.

See the [Actions tab](https://github.com/paolometano/thesis/actions) for results.

## Documentation

- [Thesis manuscript](THESIS_PAPER.md)
- [Security guide](docs/SECURITY_GUIDE.md)

## Security and data privacy

This repository is public. Before deploying or sharing the system:

- Change any default administrator password.
- Do not commit database passwords, API keys, private keys, or production credentials.
- Do not commit real student names, grades, sections, or other personal records.
- Use fictional or anonymized records for demonstrations.
- Keep production configuration outside version control.

See [docs/SECURITY_GUIDE.md](docs/SECURITY_GUIDE.md) for additional guidance.

## Project status

This repository contains the thesis system source code. The system is intended to support academic staff decisions. Final academic policies and risk thresholds must match the approved thesis methodology and institutional rules.
