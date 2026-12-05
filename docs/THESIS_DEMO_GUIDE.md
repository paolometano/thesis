# Thesis Demonstration Guide

## Recommended demonstration order

1. Open the login page.
2. Show required username and password validation.
3. Show a failed login and the validation message.
4. Log in as a Program Head.
5. Show the BSCS dashboard and its academic risk summaries.
6. Open the student list.
7. Add or edit a student.
8. Open academic advising.
9. Enter sample grades.
10. Show prerequisite evaluation.
11. Open the audit page.
12. Show GWA, failed subjects, risk classification, and explanation.
13. Show a Year 4 HIGH risk example with one failed subject and a low GWA, then contrast it with Years 1–3 where 1–2 failed subjects are MEDIUM and 3 failed subjects are HIGH.
14. Show the recommendation result.
15. Demonstrate transfer credit if needed.
16. Show report/export output.
17. Log out.

## What to explain during the demo

Focus on the relationship between the database, rule engine, and user interface.

```text
Database
   |
   v
Student + Grade + Curriculum Data
   |
   v
RulesEngine
   |
   v
Risk + Eligibility + Recommendations
   |
   v
Program Head Interface
```

## Evidence of system quality

Use concrete examples. For example:

- Year 4 is HIGH with at least 1 failed, INC, or dropped subject; any year is HIGH with at least 3 failed (or 3 combined) subjects or a GWA >= 3.6.
- Any year is MEDIUM with at least 1 failed, INC, or dropped subject or a GWA >= 3.1, unless a HIGH condition applies.
- LOW is returned when neither the MEDIUM nor HIGH condition is met.
- Expected boundary scenarios: Years 1–3 with 0 failures/GWA 2.4 = LOW; Years 1–3 with 1 failure/GWA 2.4 = MEDIUM; Years 1–3 with 3 failures/GWA 2.4 = HIGH; Year 4 with 1 failure/GWA 2.4 = HIGH.
- A course with an unmet prerequisite should show the missing prerequisite information.
- An unknown student ID should be rejected, and administrator routes should enforce their role check.
