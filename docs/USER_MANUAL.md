# User Manual
## BSCS Academic Advising System
Silay Institute, Incorporated

### 1. Purpose

The BSCS Academic Advising System helps authorized academic staff maintain BSCS student records, review grades, check curriculum requirements and prerequisites, monitor academic standing, and record advising activities.

The system provides decision support. Program Heads remain responsible for reviewing the results and making academic decisions. Students do not sign in to this application.

### 2. User roles

| Role | Main responsibilities |
|---|---|
| Super Admin | View system-wide administration information, review Program Head accounts and activity logs, and manage available audit-log entries. |
| Program Head | Manage BSCS student records, sections, curriculum data, teacher assignments, transfer credits, advising records, audits, and reports. |
| Teacher | Access assigned classes, record attendance and assessment scores, save drafts, submit grading periods, and respond to assigned advising requests. |

Use only the account assigned to you. Do not share passwords.

### 3. Accessing the system

1. Open the system URL supplied by the system administrator.
2. Program Heads and Super Admins use the main sign-in page.
3. Teachers use the separate Teacher Login page.
4. Enter your assigned username and password.
5. Select the sign-in button.
6. After successful authentication, the system opens the dashboard for your role.
7. Select Logout when you finish.

If sign-in fails, check your username and password. Contact the system administrator if your account is missing, inactive, or locked.

### 4. Program Head workflow

#### 4.1 Dashboard
1. Sign in through the main login page.
2. Review the dashboard summaries and academic monitoring information.
3. Use the navigation menu to open the required module.

#### 4.2 Student records
1. Open Students.
2. Search for a student or review the student list.
3. Select the available action to add or edit a record.
4. Enter the required student information.
5. Review the information before saving.
6. Use the available status controls to manage the student roster.

Keep student numbers and names consistent with the official school records.

#### 4.3 Batch student enrollment
1. Open Batch Student Enrollment.
2. Download the CSV template.
3. Enter student information using the template's exact column headers.
4. Save the completed file as CSV.
5. Upload the file and review the preview.
6. Correct invalid rows using the displayed error report.
7. Confirm the import only after reviewing the valid records.

Do not upload a spreadsheet containing unrelated columns or unsupported formats. Use fictional data for demonstrations.

#### 4.4 Sections and teacher assignments
1. Open Manage Sections or Teacher Management.
2. Select the academic year, year level, section, and subject as applicable.
3. Add or update the required assignment.
4. Confirm the selected teacher and class details before saving.

Teachers can work only with active assignments associated with their accounts.

#### 4.5 Curriculum and prerequisites
1. Open Curriculum.
2. Review the course code, title, units, year level, and semester.
3. Review prerequisite relationships.
4. Make changes only when authorized and supported by the approved BSCS curriculum.

Incorrect prerequisite data can affect course audit results.

#### 4.6 Student academic audit
1. Open Students or Audit.
2. Select the student whose record you need to review.
3. Open the academic audit.
4. Review recorded grades and course statuses.
5. Check unmet direct and multi-level prerequisites.
6. Review failed, incomplete (INC), dropped (DRP), and credited courses.
7. Review the risk classification and its explanation.
8. Review unit-load checks and suggested advising actions.

An ungraded course may appear as ELIGIBLE. The system displays unmet prerequisites separately as advising information. Do not interpret ELIGIBLE as confirmation that all prerequisites have been completed.

#### 4.7 Risk classification guide
The current Rules Engine uses these conditions:

- HIGH: at least three failed subjects AND a one-decimal GWA of at least 3.5.
- MEDIUM: one or two failed subjects, an INC or DRP record, or a one-decimal GWA of at least 3.1, when the HIGH condition does not apply.
- LOW: none of the MEDIUM or HIGH conditions apply.

A high GWA alone does not produce HIGH risk. The system keeps failed, INC, and DRP counts distinct in its explanation. Year 4 back-subject or summer-class advice is shown as a separate advisory. Always review the displayed explanation and the underlying academic record.

#### 4.8 Transfer credits
1. Open Transfer.
2. Find the student.
3. Enter the transfer-course information.
4. Review the equivalency and supporting details.
5. Set the credit status only after the required institutional review.
6. Save the record.

Approved CREDITED records can satisfy prerequisite checks. They are excluded from the GWA calculation. Follow institutional policy before approving any transfer credit.

#### 4.9 Advising records and teacher referrals
1. Open the student's audit or advising page.
2. Review the identified academic concern.
3. Record the advising session or follow-up information.
4. If teacher assistance is needed, create a teacher advising request for the appropriate assigned subject teacher.
5. Review the request status and response history.

A teacher referral does not change grades, GWA, or risk classification by itself.

#### 4.10 Reports and exports
1. Open Reports or Export.
2. Select the available report or student/section filters.
3. Review the displayed information.
4. Use the browser print option to print or save a report as PDF when available.
5. Store exported files securely because they may contain student information.

### 5. Teacher workflow

#### 5.1 Sign in and select a class
1. Open the Teacher Login page.
2. Enter your assigned teacher credentials.
3. Open the Teacher Portal.
4. Select an active subject and section assignment.

If an assignment is missing, contact the Program Head. Do not use another teacher's account.

#### 5.2 Record attendance and assessment scores
1. Open the assigned class.
2. Select the grading period or activity.
3. Enter the attendance marks and assessment scores for the correct students.
4. Review every entry.
5. Save as Draft if you need to continue later.
6. Submit the grading period only when the entries are complete and checked.

The system's configured grading components and attendance rules should be followed. Refer to the institution's approved grading policy when entering marks.

#### 5.3 Submit and correct grades
1. Review the period summary.
2. Submit the completed grading period.
3. Check the confirmation message.
4. If the Program Head requests a correction, open the relevant correction request.
5. Correct the specified entries and resubmit them.

A complete grading-period submission is automatically approved and added to the academic audit in the current workflow. Confirm the result with the Program Head if the submission status is unclear.

#### 5.4 Respond to advising requests
1. Open the Teacher Portal's advising requests section.
2. Select a request assigned to your account.
3. Review the student's concern and request details.
4. Enter your response or intervention notes.
5. Submit the response.
6. Confirm that the request history shows your response.

Respond only to requests assigned to you.

### 6. Super Admin workflow

1. Sign in through the main login page using the Super Admin account.
2. Open Administration.
3. Review Program Head account information.
4. Review system activity and audit logs.
5. Select log entries only when removal is necessary and authorized.
6. Confirm the action when prompted.
7. Log out after administration tasks.

The current Administration page is read-only for Program Head account details. It does not provide general deletion of Program Head accounts.

### 7. Understanding course statuses

| Status | Meaning |
|---|---|
| PASSED | The course is recorded as passed or credited. |
| FAILED | A numeric grade is recorded below the passing threshold. |
| INC | The course has an incomplete grade record. |
| DRP | The course has a dropped grade record. |
| ELIGIBLE | No grade is recorded for the course. Review prerequisite information separately. |

The system's current numeric passing threshold is 75. Special grade records such as INC, DRP, and CREDITED are handled separately from numeric grades.

### 8. Security and data handling

- Keep your password private.
- Log out after using a shared computer.
- Do not share student records through public links or personal social media.
- Use anonymized or fictional records during demonstrations.
- Store printed reports and exported files in an approved secure location.
- Report unexpected access, missing records, or incorrect results to the system administrator.

### 9. Common problems

| Problem | Action |
|---|---|
| Login is rejected | Check credentials and confirm that your account is active. |
| Page returns to login | Sign in again. Contact the administrator if the issue continues. |
| Student record is missing | Check the student number and ask the Program Head to verify the roster. |
| Course audit looks incorrect | Ask the Program Head to verify grades, curriculum entries, and prerequisite links. |
| Teacher cannot see a class | Ask the Program Head to verify the active teacher assignment. |
| Report does not display | Refresh the page and check the selected filters. Contact the administrator if it persists. |
| Database or server error | Stop repeated submissions and contact the system administrator. |

### 10. Support

For account, installation, database, or system errors, contact the designated system administrator or the BSCS Program Head. Include the page name, time of the issue, and a short description. Do not send passwords or real student data in an unsecured message.
