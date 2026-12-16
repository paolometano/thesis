# Flash Drive and System Handover Checklist
## BSCS Academic Advising System

Prepare one flash drive for the group submission. Use this folder structure:

```text
SPECIAL_PROJECT_2/
├── 01_RESEARCH_DOCUMENTS/
│   ├── Final_Thesis_Manuscript.docx
│   ├── Final_Thesis_Manuscript.pdf
│   ├── Signed_Evaluation_Criteria/
│   ├── Signed_Approval_Sheet/
│   └── Grammarian_Certificate/
├── 02_USER_MANUAL/
│   └── USER_MANUAL.pdf
├── 03_SOFTWARE_PROGRAMS/
│   ├── Source_Code/
│   └── README.txt
├── 04_ACTUAL_SYSTEM/
│   ├── BSCS_Academic_Advising_System.zip
│   ├── database/
│   │   └── approved_database_export.sql
│   └── TEST_RESULTS/
│       └── rules_engine_test_results.txt
└── 05_INSTALLATION_MANUAL/
    └── INSTALLATION_MANUAL.pdf
```

## Before copying

- [ ] Download or clone the latest approved source code.
- [ ] Include the complete project folders and files.
- [ ] Obtain a fresh, approved SQL database export or schema and seed package. The current public repository does not include a database dump.
- [ ] Remove real student information from the demonstration database. Use authorized anonymized or fictional records.
- [ ] Remove database passwords, hosting credentials, API keys, and other secrets from the package.
- [ ] Include the User Manual and Installation Manual.
- [ ] Include the Rules Engine test output and identify any tests marked NOT RUN.
- [ ] Test installation from a clean folder or a separate computer.
- [ ] Scan the flash drive and verify that the copied files open.

## Important

The source code alone is not a complete runnable installation. The database schema and required initial curriculum/reference data must also be supplied. Do not include production credentials or unapproved personal student records.
