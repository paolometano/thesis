# A Rule-Based Decision Support System for Student Academic Advising

## A Thesis

Presented to the Faculty of the College of Computer Studies
Silay Institute, Incorporated

In Partial Fulfillment of the Requirements for the Degree  
Bachelor of Science in Computer Science

**By:**  
Guevarra, Eliezer  
Metano, Paolo  
Ostan, Ma. Evenelyn

**May 2026**

---

## Approval Sheet

This thesis entitled, “A Rule-Based Decision Support System for Student Academic Advising,” has been prepared and submitted by Eliezer Guevarra, Paolo Metano, and Ma. Evenelyn Ostan in partial fulfillment of the requirements for the degree of Bachelor of Science in Computer Science at Silay Institute, Incorporated.

**Thesis Adviser:** Mark Joemine Renegado

**Panel of Examiners**

Final defense result: ____________________

Panel Member ____________________  
Panel Member ____________________  
Panel Member ____________________  
Panel Chairperson _______________

For acceptance and approval in partial fulfillment of the requirements for the degree of Bachelor of Science in Computer Science.

Authorized Academic Official ___________________

## Acknowledgement

The researchers express their gratitude to the individuals and institutions who supported the preparation of this study.

The researchers thank their thesis adviser, Mark Joemine Renegado, for the guidance and review provided during the preparation of the research and system. They also acknowledge the faculty and staff of the College of Computer Studies at Silay Institute, Incorporated, for their academic support and assistance.

The researchers are grateful to their families, classmates, and friends for their encouragement and understanding throughout the study.

## Abstract

This study documents a web-based Rule-Based Decision Support System for academic advising of Bachelor of Science in Computer Science (BSCS) students at Silay Institute, Incorporated. Program Heads use it to monitor academic progress, review prerequisite information, examine rule-based risk classifications, and review advising recommendations. Super Admin and Teacher accounts support separate administration and subject-teaching workflows; students do not have login accounts.

The system evaluates student records against the encoded BSCS curriculum. Numeric raw grades are converted to GPE; grades of 75 or higher pass, while grades below 75 fail. INC and DRP are handled as special nonnumeric grade records. An ungraded course is shown as ELIGIBLE, with unmet prerequisites listed as advisory information. Other functions include combined-condition risk classification, failed-course retake recommendations, section monitoring, approved transfer-credit handling, advising history, teacher referrals, and teacher grade-submission and correction workflows. Audit reports are rendered as printable HTML; a user can print or save them as PDF through the browser.

The implemented application uses PHP 8.x, MySQL through PDO, Bootstrap, and XAMPP as a local development environment. The Rules Engine is the sole source of academic risk classifications in the current application. The Python `ml/` directory containing the prediction script and trained model assets has been removed. Although a PHP bridge remains in the source, it cannot produce predictions without those assets, and the application does not display a Decision Tree comparison. The manuscript reports limited consultation-form information in Chapter V; it does not claim that those responses establish operational accuracy or predictive performance.

## Table of Contents

- Chapter I: Introduction
- Chapter II: Review of Related Literature and Studies
- Chapter III: Theoretical Background
- Chapter IV: Design and Methodology
- Chapter V: Results and Discussion
- Chapter VI: Summary, Conclusions, and Recommendations

## List of Tables

- Table 2. Risk Classification Criteria
- Table 3. Academic Standing Classification by GWA
- Table 4. IPO Conceptual Framework
- Table 5. Core Database Entities and Relationships
- Table 6. Core Schema Data Dictionary
- Table 7. Functional Algorithm Test Cases
- Table 8. Functional Algorithm Test Execution Results

## List of System Flow Diagrams

- Figure 4.1. Staff role and application flow
- Figure 4.2. Login and authentication flow
- Figure 4.3. Course audit and prerequisite flow
- Figure 4.4. Risk classification flow
- Figure 4.5. Teacher grade submission and advising-request flow

# Chapter I: Introduction

Academic advising plays an important role in helping students complete their degree requirements, maintain good academic standing, and graduate on time. In many higher education institutions, advising is still handled manually using paper records, spreadsheets, and individual consultations. These traditional processes can consume time and are vulnerable to errors in prerequisite checking, grade evaluation, and curriculum tracking. In Bachelor of Science in Computer Science (BSCS) programs, advising becomes more difficult because subjects are interconnected through prerequisite chains. A failed course may delay succeeding courses and affect a student’s academic path. Without organized monitoring, advisers may overlook progression issues until enrollment periods begin.

The reviewed literature describes systems for degree planning, course recommendations, prerequisite-aware learning, and academic risk prediction. However, the studies reviewed for this project do not describe the complete combination of curriculum-based prerequisite audits, explicit reasons for unmet requirements, deterministic risk explanations, failed-subject retake recommendations, transfer-credit review, and documented academic follow-up for one local BSCS program. This is a gap within the reviewed literature, not a claim that no comparable system exists elsewhere. The implemented system addresses this institutional need by presenting related academic decisions in one Program Head monitoring workflow.

The rationale of this study is to support academic advising within the BSCS program of Silay Institute, Incorporated. The system centralizes student records and automates curriculum audits, GWA calculations, risk classification, and advising summaries. It identifies failed courses and displays unmet prerequisites to support timely review. The system does not itself approve enrollment, establish that interventions are faster, or demonstrate improved retention or graduation outcomes.

The BSCS Academic Advising System is a web-based rule-based decision support system. Program Heads manage student and curriculum records, review audits and reports, record advising history, and create subject-specific teacher advising requests. Teachers sign in separately, work only with active subject/section assignments, enter attendance and assessment scores, and submit complete period grades. Complete submissions are automatically approved and entered into the academic grade table; Program Heads can request a correction, which the assigned teacher can make and resubmit. Super Admin functions manage Program Head accounts and administrative logs. Students have no portal login.

The application uses PHP 8.x, MySQL, PHP PDO, Bootstrap, HTML, CSS, and JavaScript. The Rules Engine evaluates course records and prerequisite relationships. A course without a grade remains ELIGIBLE in the audit; any unmet prerequisites are displayed as advisory information and do not change that status. The engine classifies risk using the combined failed-subject and GWA conditions, with separate INC/DRP warnings, as defined in Chapter III. Advising recommendations summarize progress, failed courses, failed choke-point courses, unmet prerequisites, and pending transfer credits. Section audits use batch data loading.

The current implementation does not include an operational predictive model. The Python `ml/` directory containing the prediction script and trained model assets has been removed, so risk classifications are produced only by the deterministic Rules Engine. No Decision Tree predictions or predictive-performance results are reported in this study.

## General Objective

The primary objective of the study was to implement and document a secure Rule-Based Decision Support System that supports the BSCS Program Head in monitoring student academic progress through prerequisite auditing, academic risk classification, and retake-focused advising recommendations at Silay Institute, Incorporated.

## Specific Objectives

The study specifically aimed to:

1. Identify and formalize the BSCS curriculum, prerequisite relationships, grade interpretation, and advising policies used by the BSCS Program Head.
2. Develop and maintain a secure web-based system for BSCS academic records, teacher grade submission and review, prerequisite auditing, academic monitoring, reporting, and role-based staff access.
3. Implement deterministic eligibility and risk-classification rules that provide understandable explanations, including unmet requirements and failed-subject indicators.
4. Generate Program Head-facing subject and retake recommendations based on curriculum eligibility, failed subjects, academic risk, and approved transfer credits.
5. Maintain Program Head advising records, transfer-credit review statuses, and subject-specific teacher advising requests and follow-up information through the implemented workflows.
6. Evaluate the system through functional testing and structured feedback from eligible BSCS respondents and at least three IT expert evaluators, reporting results only after data collection.
7. Distinguish the implemented rule-based risk classifications from predictive modeling and identify the validation requirements for any future predictive research.

## Significance of the Study

### Program Head

The system supports the BSCS Program Head in monitoring student academic records and prerequisite chains. It organizes multiple student records, identifies academic deficiencies, and highlights students who may need timely advising.

### Students

The system supports the Program Head in identifying students who need academic attention. Students may benefit indirectly when failed subjects, unmet prerequisites, and recommended retakes are identified earlier.

### Institution

The study supports institutional modernization through organized academic monitoring and centralized curriculum evaluation. The system is intended to support consistent review of academic records and advising decisions; improved accuracy has not been established by the available evaluation evidence.

### Future Researchers

The study may serve as a reference for future developers and researchers interested in academic advising systems, rule-based systems, and educational decision support technologies.

## Scope of the Study

The study documents the implemented web-based academic monitoring and decision-support system for BSCS students at Silay Institute, Incorporated. It covers Super Admin, Program Head, and Teacher staff workflows; student and curriculum management; teacher attendance and assessment entry; automatic approval of complete period-grade submissions and teacher resubmission after a Program Head correction request; course and prerequisite audits; GWA and rule-based risk classification; advising recommendations and history; approved transfer credits; teacher referrals; section monitoring; and printable audit reports. The scope does not include an operational predictive model; risk classifications are produced by the deterministic Rules Engine. The database is configured for the BSCS curriculum and does not connect directly to the Registrar’s or another institutional student information system. Students do not sign in to a student portal.

## Limitations of the Study

The system depends on the accuracy of records entered through staff workflows and on the correctness of the encoded curriculum and prerequisite relationships. Its academic monitoring and advising functions are limited to the configured BSCS records. It does not integrate directly with the Registrar’s or another external student information system, and teacher advising requests do not use a separate notification service. Approved transfer credits count as passed for prerequisites and earned units but are excluded from GWA; pending or rejected credits do not satisfy prerequisites. The current application does not provide predictive modeling: the Python `ml/` directory and its model assets have been removed. A PHP bridge remains in the source, but it is unavailable without those assets; the Rules Engine alone determines risk classifications.

## Definition of Terms

- **Academic Advising:** A process of guiding students in curriculum planning, subject selection, and academic progress monitoring.
- **BSCS Amended Curriculum:** The official curriculum structure implemented for BSCS students at Silay Institute, Incorporated.
- **Choke-Point Subject:** A course code configured in the Rules Engine and prioritized for retake review when it is failed.
- **General Weighted Average (GWA):** The one-decimal weighted average of numeric Grade Point Equivalents (GPEs) using course units; nonnumeric INC/DRP records and approved transfer credits do not enter its numerator or denominator.
- **Retake Recommendation:** A system-generated advising suggestion that identifies a failed subject for repetition and highlights dependent courses with unmet prerequisites.
- **Prerequisite Chain:** A sequence of courses connected by encoded prerequisite relationships; unmet relationships are shown as advisory information in the audit.
- **Risk Classification:** The categorization of students according to the combined GWA and failed-subject conditions defined in this study.
- **Rule-Based System:** A system that uses predefined IF-THEN rules to evaluate conditions and produce decisions.

# Chapter II: Review of Related Literature and Studies

## Overview

This chapter synthesizes literature relevant to a rule-based decision support system for BSCS academic advising. The themes include expert systems, advising decisions, prerequisites and course recommendation, academic risk, and the relationship between hand-authored rules and predictive models. The studies below were identified in the research notes produced through Anara AI. Bibliographic metadata and individual claims should be checked against publisher records and full texts before final submission.

## Rule-Based Decision Support Systems

Rule-based decision support uses explicit conditions and a knowledge base to reach decisions that users can inspect. Giarratano and Riley (2004) describe knowledge representation and inference in expert systems. Albulushi (2024) discusses a rule-based academic advising expert system that draws on course completion and prerequisite information. Alhabashneh (2021) investigates fuzzy association-rule learning for advising and reports classification results for enrollment risk. Ortega et al. (2023) examine a rule-based academic program completion platform using the Technology Acceptance Model. These sources support explicit academic-rule representation while reflecting different decision methods and evaluation aims.

In this system, rules govern course audits and risk explanations. They are not inferred automatically from the student dataset. This distinction matters because association-rule mining and fuzzy classification are related approaches, but they do not validate the correctness of this institution’s manually encoded curriculum rules.

## Academic Advising and Degree Planning

Ghoneim et al. (2021) describe a layered academic advising decision support system for course planning. Samaranayake et al. (2023) present an interactive decision support approach for exploring college degree paths. Méndez et al. (2023) study advisers’ use of grade-prediction tools during term planning and emphasize how academic history informs advising decisions. Taken together, these works support tools that organize information and present possible courses of action, without treating automated suggestions as substitutes for an adviser’s final judgment.

The system applies this approach through academic audits, failed-subject retake recommendations, prerequisite explanations, and advising follow-up records. It identifies subjects that require retaking and shows dependent courses with unmet requirements. The Program Head reviews these results and makes the final advising decision.

## Prerequisite Checking and Course Recommendation

Shatnawi et al. (2021) investigate association-rule mining from historical registrations for course advising. Alghamdi et al. (2022) describe association-rule-based academic recommendations. Wang et al. (2022) consider course enrollment recommendations using academic and contextual constraints, including prerequisites. Chanaa and El Faddouli (2024) investigate prerequisite-aware recommendation of learning objects, while Sun et al. (2024) use prerequisite graphs for course recommendation. These works illustrate that prerequisite dependencies and historical course patterns can contribute to recommendations, although not all studies address formal degree audits.

In the BSCS system, a prerequisite audit checks the encoded institutional curriculum. When a course has no recorded result, the system retains the ELIGIBLE display category and specifies unmet requirements in a “Needs:” remark. The recommendation module distinguishes course status from advising priority; it does not authorize or block registration.

## Academic Risk Classification

Alwarthan et al. (2022) explore explainable machine learning for identifying higher-education students at risk. Al-Sulami et al. (2023) investigate risk prediction from learning-management-system activity. Mary and Rose (2023) examine ensemble machine learning for student risk prediction. Pecuchová and Drlik (2023) study ensemble methods for identifying students at risk of dropping out of a course. Reyes et al. (2025) present a Philippine-context predictive analysis application. These studies motivate early risk identification but differ in features, datasets, institutional settings, and reported outcomes.

The present study does not claim prediction performance. Its risk levels are determined by explicit rules based on failed-subject count or GWA, and each result includes its triggering conditions. The current implementation does not include the Decision Tree comparison; any future model trained on rule-derived labels would not provide independent evidence of predictive validity.

## Rule-Based Advising and Accountability

The literature on association-rule recommendations and explainable risk analysis suggests multiple ways to make academic decisions more transparent. For this project, the manually configured rule engine is the sole source for curriculum checks and risk classification. No secondary predictive model is included in the current implementation. The Program Head remains responsible for interpreting circumstances and recording decisions, especially where incomplete grades, transfer credits, and institutional exceptions require review.

## Synthesis and Research Gap

The reviewed studies support prerequisite-aware planning, structured advising, and early identification of academic difficulty. Within this reviewed set, the combination of BSCS curriculum auditing, readable unmet-prerequisite remarks, deterministic risk explanations, failed-subject retake recommendations, transfer-credit review, and documented advising follow-up was not reported. This observation defines the specific integration gap addressed by the study, rather than establishing worldwide novelty. The system assists the BSCS Program Head in monitoring academic progress and reviewing advising recommendations within the BSCS curriculum of Silay Institute, Incorporated.

# Chapter III: Theoretical Background

## Rule-Based Decision Theory

The study is anchored on Rule-Based Decision Theory, which states that decisions can be produced automatically through predefined logical rules and conditions. In the system, academic evaluations are processed using IF-THEN logic. For example, if a student fails a prerequisite subject, the system identifies the unmet prerequisite and displays it in the subject remarks. This theory supports the development of an automated advising system capable of making consistent academic evaluations.

## Prerequisite Dependency Theory

The BSCS curriculum is modeled as a prerequisite dependency structure where courses are connected through required course relationships. The audit checks recorded prerequisite outcomes and reports any unmet requirements. A course without a grade remains ELIGIBLE in the audit even when its unmet prerequisites are listed; this display is advisory and does not authorize or block enrollment.

## Directed Acyclic Graph (DAG)

The curriculum structure can also be represented using a directed graph: courses are nodes and prerequisite relationships are directed edges. The system uses the encoded relationships to identify passed prerequisites and list unmet requirements. It does not process enrollment or enforce enrollment eligibility.

## Risk Classification Model

The system applies deterministic rules using failed-subject count, Incomplete (`INC`) marks, Dropped (`DRP`) marks, and one-decimal General Weighted Average (`GWA`). Year level does not change the LOW/MEDIUM/HIGH classification. It affects a separate advising status: a Year 4 student with at least one failed subject receives a “Needs Back Subject / Summer Class” advisory.

**Table 2. Risk Classification Criteria**

| Risk Level | Conditions |
|---|---|
| HIGH | `FAILED >= 3` AND rounded `GWA >= 3.5` |
| MEDIUM | `FAILED >= 1` OR `INC >= 1` OR `DRP >= 1` OR rounded `GWA >= 3.1`, unless both HIGH conditions are met |
| LOW | No failed subjects, no INC or DRP marks, and either no GWA or rounded `GWA < 3.1` |

The GWA is rounded to one decimal before classification. The configured thresholds are `MEDIUM_RISK_GWA_THRESHOLD = 3.1`, `HIGH_RISK_GWA_THRESHOLD = 3.5`, and `HIGH_RISK_FAILED_THRESHOLD = 3`. HIGH requires both at least three failed subjects and a GWA of at least 3.5. INC and DRP are separate warning conditions. They do not increase the failed-subject count and cannot independently trigger HIGH. The Rules Engine also checks semester unit-load caps: `MAX_REGULAR_UNIT_LOAD = 24`, `MAX_GRADUATING_UNIT_LOAD = 27`, and `MAX_AT_RISK_UNIT_LOAD = 18` units. These are configured advising rules, not independently validated predictive cutoffs.

## GWA Computation Formula

The system computes GWA from numeric grade records with a GPE, weighted by course units. The sum of GPE × units is divided by the total units of those numeric grade records, and the result is rounded to one decimal. INC and DRP records do not enter the calculation. Approved transfer credits count as passed units and satisfy prerequisites when no real grade exists for the equivalent course, but they do not enter the GWA calculation.

```text
GWA = round(Σ(GPE × course_units) / Σ(course_units for numeric grades), 1)
```

Raw numeric grades are converted using the configured lookup table: raw grade 75 maps to GPE 3.5, each higher raw-grade point maps to a GPE one tenth lower, and raw grade 100 maps to GPE 1.0. Grades below 75 map to GPE 5.0 and are failed. INC and DRP are special text records rather than numeric GWA inputs.

## Academic Standing Classification

**Table 3. Academic Standing Classification by GWA**

| GWA Range | Academic Standing |
|---|---|
| No GWA | No Grades Yet |
| ≤ 1.30 | Summa Cum Laude |
| > 1.30 and ≤ 1.50 | Magna Cum Laude |
| > 1.50 and ≤ 1.70 | Cum Laude |
| > 1.70 and ≤ 3.00 | Good Standing |
| > 3.00 and ≤ 3.50 | Academic Warning |
| > 3.50 | At Risk |

These are the labels returned by `getStanding()` after rounding GWA to one decimal. The advising assessment may instead show “High Risk,” “At Risk,” or “Needs Back Subject / Summer Class” under its separate year-level/grade-status rules. Those messages do not change the LOW/MEDIUM/HIGH risk result.

## Conceptual Framework

The conceptual framework follows an Input–Process–Output (IPO) model aligned with the implemented system modules and database schema.

**Table 4. IPO Conceptual Framework**

| Phase | System Components and Data Elements |
|---|---|
| INPUT | • **Student Profile Records (`students`):** Student number, full name, year level (`1–4`), section, and transferee indicator.<br>• **BSCS Curriculum & Prerequisite Graph (`courses`, `prerequisites`):** 53 BSCS courses, units, year/semester placement, and directed prerequisite edges.<br>• **Academic Grade & Credit Records (`grades`, `transfer_credits`):** Numeric grades (`0–100`), nonnumeric `INC`/`DRP` marks, and approved transfer-credit equivalencies.<br>• **Adviser Intervention Inputs (`advising_records`):** Agreed action plan, discussion notes, status (`OPEN`, `FOLLOW_UP`, `COMPLETED`), and follow-up date. |
| PROCESS | • **Authentication & Role-Based Access Control (`config/security.php`):** Session validation, CSRF verification, and route access for `super_admin`, `program_head`, and `teacher` accounts.<br>• **Grade Normalization & Transfer Credit Integration (`Grade::getForStudent()`):** Converts numeric grades to GPE (`1.0–5.0`), computes unit-weighted GWA rounded to one decimal, and merges approved transfer credits as passed units without altering GWA.<br>• **Multi-Level Prerequisite Traversal (`RulesEngine::getMultiLevelPrereqs()`):** Uses breadth-first search across prerequisite relationships to detect direct and transitive unmet prerequisite chains.<br>• **Risk, INC/DRP & Unit Cap Evaluation (`RulesEngine::classifyRisk()`, `evaluateUnitLoad()`):** Classifies `LOW`, `MEDIUM`, or `HIGH` risk, triggers INC/DRP warnings, and checks semester load caps (`18`/`24`/`27` units).<br>• **Intervention Logging (`AdvisingRecord::create()`):** Persists advising records with point-in-time GWA and risk snapshots. |
| OUTPUT | • **Curriculum Audit Matrix (`views/audit.php`):** Per-course status (`PASSED`, `FAILED`, `INC`, `DRP`, `CREDITED`, `ELIGIBLE`), choke-point indicators, and unmet prerequisite chains.<br>• **Risk Classification & Standing Summaries:** Risk labels, explainable trigger reasons, Academic Standing labels, and unit-load overload alerts.<br>• **Prioritized Advising Recommendations:** Guidance covering choke-point retakes, INC completion, DRP curriculum impact, and unit-load reductions.<br>• **Intervention History & Printable Reports (`views/export.php`):** Timestamped intervention logs with follow-up tracking and printable academic audit summaries. |

# Chapter IV: Design and Methodology

## Introduction

This chapter presents the design and development approach used for the implemented Rule-Based Decision Support System for Student Academic Advising at Silay Institute, Incorporated. It describes the system development methodology, operational framework, database design, data dictionary, system and algorithm flow descriptions, and the hardware and software requirements.

## System Development Methodology

A system development methodology is a structured approach used to plan, design, develop, test, and implement an information system. The project documentation identifies Rapid Application Development (RAD) as its development methodology. RAD emphasizes rapid development, prototyping, user feedback, and continuous improvement. The major phases are Requirements Planning, User Design, Construction, and Cutover.

### Requirements Planning

The first phase identifies the academic advising requirements of the BSCS program. Requirements include staff roles, student information, teacher grade records, curriculum structure, prerequisite relationships, academic standing rules, risk criteria, reports, and security. The system evaluates individual students and sections using the BSCS curriculum encoded in its database.

### User Design

The second phase translates the identified requirements into system designs, including the operational framework, database structure, user interfaces, system processes, and rule representations. Any claim about user feedback used during design should be supported by project records.

### Construction

The third phase involves programming and integration. The web application uses PHP 8.x and MySQL, with Bootstrap for the interface and XAMPP as a local development environment. The Rules Engine evaluates course status, prerequisite information, academic standing, and risk level. The advising recommendation process identifies failed courses for retake and lists dependent courses with unmet prerequisites.

### Cutover

The final phase covers system testing, correction of identified defects, validation of academic outputs, deployment, and preparation of user guidance. Testing focuses on whether the system correctly processes prototype student records, applies prerequisite rules, identifies failed subjects for retake, classifies academic risk, generates advising recommendations, and produces the required reports.

## Operational Framework

The operational framework follows the Input-Process-Output (IPO) model.

### Input

The input consists of student profiles, numeric and special grade records, year level, course and unit information, curriculum data, prerequisite relationships, approved transfer credits, and authenticated staff account data. The system uses the BSCS curriculum records encoded in its database.

### Process

The process begins with staff authentication and role authorization. Program Heads manage student/curriculum data, review academic records, enter advising history, and can request a correction to a submitted teacher grade; manual Program Head grade entry is disabled. Teachers work within active assignments, record attendance and assessments, and submit complete grading-period records. The system evaluates recorded grades and prerequisite relationships. The Rules Engine determines course status, GWA-based standing, and the separate LOW/MEDIUM/HIGH risk result from the student's recorded course history. Advising recommendations identify failed courses for retake and display unmet prerequisites.

### Output

The outputs include student academic standing, course status, unmet prerequisite information, failed-course retake recommendations, rule-based risk classifications and explanations, section risk summaries, advising history, teacher-referral status, teacher grade-review information, and printable audit reports. These outputs support Program Head review; they do not constitute enrollment approval.

## Entity Relationship Diagram and Core Schema

An Entity Relationship Diagram (ERD) represents the implemented database relationships. The core schema uses `students`, `courses`, `grades`, `prerequisites`, `program_heads`, `transfer_credits`, `advising_records`, `login_activity`, and `administrative_audit_logs`. Section and year-level values are stored on student records; there is no separate `sections` table in the core schema. Printable audit reports are rendered by the application and are not represented by an `Audit/Reports` table in `database.sql`.

**Table 5. Core Database Entities and Relationships**

| Entity | Primary Key | Implemented attributes and relationships |
|---|---|---|
| students | student_id | student_no, full_name, year_level, section, is_transferee, is_active; has grades, transfer credits, and advising records |
| courses | course_id | course_code, title, lec, lab, units, year_level, semester, prereq_text, is_active; referenced by grades and prerequisites |
| grades | grade_id | student_id, course_id, raw_grade, gpe, grade_text, is_passed, recorded_at; links a student to a course |
| prerequisites | prereq_id | course_id, required_course_id; links a course to its prerequisite course |
| program_heads | id | program_head_id, username, names, password_hash, is_active, password-change and login fields |
| transfer_credits | transfer_id | student_id, external_subject, equivalent_course_id, credited_by, notes, status, date_approved |
| advising_records | advising_id | student_id, adviser_name, advising_date, risk/GWA/failed-count snapshots, recommendation, action, notes, follow-up date, status |
| login_activity | login_activity_id | program_head_id, supplied_identifier, event_type, ip_address, occurred_at; login events linked to Program Head accounts when available |
| administrative_audit_logs | audit_id | actor_role, actor_name, action, target type/id, details, ip_address, occurred_at; administrative events |
| Teacher workflow tables | varies | Teacher accounts, active course/section assignments, period grades, activities, attendance, and teacher advising requests are added and maintained through the teacher migrations. |

Primary and foreign keys connect the student, course, grade, prerequisite, transfer-credit, and advising records. The complete ERD used for defense should be generated from the current `database.sql` and applied migrations, rather than from a conceptual schema with unimplemented entities.

## Data Dictionary

The following key fields match the core schema in `database.sql`. Teacher grading and advising tables are defined by their migration files.

**Table 6. Core Schema Data Dictionary**

| Table | Field | Type | Key | Meaning |
|---|---|---|---|---|
| students | student_id | INT UNSIGNED | PK | Student record identifier |
| students | student_no | VARCHAR(40) | UNIQUE | Student number |
| students | full_name | VARCHAR(120) | — | Student name |
| students | year_level | TINYINT | — | Year level, 1–4 |
| students | section | VARCHAR(30) | — | Section label |
| courses | course_id | INT UNSIGNED | PK | Course identifier |
| courses | course_code | VARCHAR(20) | UNIQUE | Course code |
| courses | title | VARCHAR(150) | — | Course title |
| courses | units | TINYINT | — | Course units |
| courses | year_level, semester | TINYINT | — | Curriculum placement |
| grades | grade_id | INT UNSIGNED | PK | Grade record identifier |
| grades | student_id, course_id | INT UNSIGNED | FK/UNIQUE | Student and course for the grade |
| grades | raw_grade | TINYINT | — | Numeric grade, nullable for INC/DRP |
| grades | gpe | DECIMAL(3,1) | — | Grade Point Equivalent |
| grades | grade_text | VARCHAR(10) | — | Special text grade such as INC or DRP |
| grades | is_passed | TINYINT | — | Pass indicator (`raw_grade >= 75`) |
| prerequisites | prereq_id | INT UNSIGNED | PK | Prerequisite relationship identifier |
| prerequisites | course_id, required_course_id | INT UNSIGNED | FK | Course and its required course |
| program_heads | id | INT UNSIGNED | PK | Program Head account row identifier |
| program_heads | program_head_id, username | VARCHAR | UNIQUE | Program Head identifiers |
| program_heads | password_hash, is_active | — | — | Authentication and account status |
| transfer_credits | transfer_id | INT UNSIGNED | PK | Transfer-credit record identifier |
| transfer_credits | student_id, equivalent_course_id | INT UNSIGNED | FK/UNIQUE | Student and mapped BSCS course |
| transfer_credits | status | ENUM | — | PENDING, APPROVED, or REJECTED |
| advising_records | advising_id | INT UNSIGNED | PK | Advising-history record identifier |
| advising_records | risk_level, gwa_snapshot, failed_count_snapshot | ENUM/DECIMAL/SMALLINT | — | Risk and academic snapshots recorded at advising |

## System Flow Diagram (Figure 4.1)

The application flow is role-based. The GitDiagram-style architecture view distinguishes the browser, PHP front controller, role-specific workflows, rules engine, and MySQL database. The interactive repository visualization is available at [GitDiagram for this thesis repository](https://gitdiagram.com/paolometano/thesis).

```mermaid
flowchart LR
    Browser["Browser<br/>HTML, CSS, JavaScript"] --> Login["Login Entry Points<br/>home.php / teacher_login.php"]
    Browser --> Portal["Authenticated Request<br/>index.php / teacher_portal.php"]
    Login --> Auth["config/security.php<br/>Session and Authentication"]
    Portal --> Auth
    Auth --> RBAC{"Role-Based Access"}
    RBAC -->|Super Admin| Admin["Account Administration<br/>Administrative Audit Logs"]
    RBAC -->|Program Head| PH["Students, Curriculum, Audit<br/>Advising, Reports, Teachers"]
    RBAC -->|Teacher| Teacher["Assigned Courses and Grades<br/>Attendance, Activities, Advising"]
    PH --> Models["PHP Models<br/>Student, Grade, Course, Advising"]
    Teacher --> Assessment["Teacher Assessment Model"]
    Models --> Rules["RulesEngine<br/>GWA, Risk, Prerequisites, Unit Load"]
    Assessment --> Rules
    Rules --> DB[("MySQL<br/>rulebased_advising")]
    Models --> DB
    Auth --> DB
```

Students do not sign in. The application does not transmit enrollment actions to a Registrar system.

## Application Rules Flow Diagrams

### Login and Authentication Flow (Figure 4.2)

The sign-in process validates credentials, establishes an authenticated session for a permitted staff role, and applies the configured login protections. Program Head/Admin and Teacher accounts use separate sign-in workflows; authorization checks limit each role to permitted routes. Students have no sign-in workflow.

```mermaid
flowchart TD
    Start(["Staff Sign-In"]) --> Choose{"Which Login?"}
    Choose -->|Program Head / Super Admin| PH["home.php"]
    Choose -->|Teacher| Teacher["teacher_login.php"]
    PH --> PHFields["Submit ID, Password, CSRF Token"]
    Teacher --> TFields["Submit Username, Password, CSRF Token"]
    PHFields --> PHValidate["Validate CSRF, Required Fields,<br/>Lockout and Account Status"]
    TFields --> TValidate["Validate CSRF and Required Fields"]
    PHValidate --> PHResult{"Credentials Valid?"}
    TValidate --> TResult{"Credentials Valid?"}
    PHResult -->|No| PHFail["Log FAILURE, Delay, Count Attempts"]
    TResult -->|No| TFail["Display Invalid Credentials"]
    PHFail --> PH
    TFail --> Teacher
    PHResult -->|Yes| PHSession["Store Role and Account in<br/>Regenerated Session"]
    TResult -->|Yes| TSession["Store Teacher Role in<br/>Regenerated Session"]
    PHSession --> PHRoute{"Role?"}
    PHRoute -->|Super Admin| Admin["index.php?page=admin"]
    PHRoute -->|Program Head| PHReset{"Password Change Required?"}
    PHReset -->|Yes| Reset["change_password.php"]
    PHReset -->|No| Dashboard["index.php?page=dashboard"]
    TSession --> TeacherPortal["teacher_portal.php"]
```

### Course Audit and Prerequisite Flow (Figure 4.3)

The prerequisite audit checks the curriculum dependency structure. A course with no grade is displayed as ELIGIBLE. If prerequisites are not recorded as passed, their course codes are listed as unmet prerequisite information; this does not change the ELIGIBLE status or prevent enrollment through an enrollment system.

```mermaid
flowchart TD
    Start(["Start Curriculum Audit"]) --> Course["Read Course and Curriculum Entry"]
    Course --> Record{"Grade or Approved<br/>Transfer Credit?"}
    Record -->|Passed Grade/Credit| Passed["Set PASSED or CREDITED"]
    Record -->|Failed/INC/DRP| Status["Set FAILED, INC, or DRP"]
    Record -->|No Record| Eligible["Set ELIGIBLE"]
    Passed --> Prereqs["Read Direct and Transitive Prerequisites"]
    Status --> Prereqs
    Eligible --> Prereqs
    Prereqs --> BFS["Breadth-First Traversal<br/>RulesEngine::getMultiLevelPrereqs"]
    BFS --> Compare["Compare Required Courses<br/>with Passed Grade/Credit Records"]
    Compare --> Unmet{"Unmet Prerequisites?"}
    Unmet -->|Yes| List["List Unmet Course Codes<br/>and Broken Prerequisite Chain"]
    Unmet -->|No| Complete["No Unmet Prerequisite Remarks"]
    List --> Display["Display Course Status, Audit Remarks,<br/>Risk and Advising Information"]
    Complete --> Display
    Display --> End(["End Audit"])
```

### Teacher Grade Submission

Teachers are limited to active subject and section assignments. For each Prelim, Midterm, or Finals grading period, teachers record performance activities, quizzes, examinations, and attendance (`P`, `L`, `A`, or `E`). Excused attendance receives full attendance credit and late attendance receives half credit. Performance PS is the average of performance-activity PS and attendance PS. The weighted components are Performance 30%, Quiz 30%, and Exam 40%. A complete set is required before submission. The initial grade is rounded to a whole-number raw grade, converted to GPE, and automatically approved and added to the academic grade table. A Program Head can request a correction; the assigned teacher edits and resubmits the grade.

### Teacher Advising Requests

A Program Head may create a course-specific teacher referral from the student audit when the student is HIGH risk, has at least one failed course, or has a GWA above 3.50. This referral-availability rule is separate from risk classification. Active teacher-course-section assignments determine teacher eligibility. A request can remain unassigned if no eligible teacher is available and can be reassigned by the Program Head. The assigned teacher records a response and recommendation in the Teacher Portal. These requests are separate from academic grades, GWA, and risk calculation.

**Teacher Grade Submission and Advising-Request Flow (Figure 4.5)**

```mermaid
flowchart TD
    Teacher(["Authenticated Teacher"]) --> Assignment{"Active Subject and<br/>Section Assignment?"}
    Assignment -->|No| Denied["Deny Access"]
    Assignment -->|Yes| Period["Select Prelim, Midterm, or Finals"]
    Period --> Entry["Record Activities, Quizzes, Exam,<br/>and Attendance"]
    Entry --> Complete{"Complete Grade Period?"}
    Complete -->|No| Entry
    Complete -->|Yes| Submit["Submit and Calculate Whole-Number Grade"]
    Submit --> Store["Store Approved Grade in Grades Table"]
    Store --> Audit["Refresh Academic Audit and Risk Results"]
    Audit --> Correction{"Program Head Requests Correction?"}
    Correction -->|Yes| Edit["Assigned Teacher Edits and Resubmits"]
    Correction -->|No| Referral["Program Head Reviews Advising Need"]
    Edit --> Store
    Referral --> Eligible{"HIGH Risk, Failed Course,<br/>or GWA Above 3.50?"}
    Eligible -->|No| End(["End Workflow"])
    Eligible -->|Yes| Assign["Find Eligible Teacher by<br/>Course and Section Assignment"]
    Assign --> Assigned{"Teacher Available?"}
    Assigned -->|Yes| Request["Create Assigned Teacher Request"]
    Assigned -->|No| Unassigned["Create Unassigned Request"]
    Request --> Response["Teacher Records Response and Recommendation"]
    Unassigned --> Reassign["Program Head Reassigns or Tracks Request"]
    Reassign --> Response
    Response --> End
```

### Academic Risk Classification, Multi-Level Prerequisite, and Unit Cap Algorithms

The Rules Engine executes three core deterministic algorithms during student and section audits:

1. **Multi-Level Prerequisite Chain Traversal (`RulesEngine::getMultiLevelPrereqs()`):** Breadth-first search (BFS) over the prerequisite map checks direct requirements and transitive upstream courses. An unpassed ancestor is included in the broken prerequisite chain.
2. **Risk Classification with INC/DRP Triggers (`RulesEngine::classifyRisk()`):** Evaluates failed subjects, `INC`, `DRP`, year level, and GWA rounded to one decimal.
3. **Semester Maximum Unit Load Validation (`RulesEngine::evaluateUnitLoad()`):** Sums term course units and flags a load above `18` units for HIGH-risk students, `24` units for regular students, or `27` units for graduating Year 4 students.

**Decision Table for Risk Classification**

| Failed Subjects | INC Count | DRP Count | Rounded GWA | Resulting Risk Level |
|---:|---:|---:|---|---|
| 0 | 0 | 0 | Unavailable or below `3.1` | **LOW** |
| 0 | 0 | 0 | `3.1` or higher | **MEDIUM** |
| 0 | At least 1 | Any | Any | **MEDIUM** |
| 0 | 0 | At least 1 | Any | **MEDIUM** |
| 1–2 | Any | Any | Any | **MEDIUM** |
| At least 3 | Any | Any | Below `3.5` or unavailable | **MEDIUM** |
| At least 3 | Any | Any | `3.5` or higher | **HIGH** |

**Pseudocode (`RulesEngine::classifyRisk`)**

```text
norm_gwa = round(GWA, 1) if GWA is available else null

if failed_subjects >= 3 AND norm_gwa is available AND norm_gwa >= 3.5:
    return HIGH

if failed_subjects >= 1
   OR inc_count >= 1
   OR drop_count >= 1
   OR (norm_gwa is available AND norm_gwa >= 3.1):
    return MEDIUM

return LOW
```

The classification is independent of year level. A separate advising-status function identifies Year 4 students with one or more failed subjects as needing a back subject or summer class. INC/DRP status is also displayed separately.

**Risk Classification Flow (Figure 4.4)**

```mermaid
flowchart TD
    Start(["Start Risk Evaluation"]) --> GWA["Round GWA to One Decimal"]
    GWA --> Load["Read Failed, INC, and DRP Counts"]
    Load --> High{"Failed >= 3 AND GWA >= 3.5?"}
    High -->|Yes| HIGH["Classify HIGH"]
    High -->|No| Medium{"Failed >= 1 OR INC >= 1<br/>OR DRP >= 1 OR GWA >= 3.1?"}
    Medium -->|Yes| MEDIUM["Classify MEDIUM"]
    Medium -->|No| LOW["Classify LOW"]
    HIGH --> Reasons["Build Explainable Trigger Reasons"]
    MEDIUM --> Reasons
    LOW --> Reasons
    Reasons --> Standing{"Year 4 and Failed >= 1?"}
    Standing -->|Yes| Back["Add Back-Subject / Summer-Class Advisory"]
    Standing -->|No| Output["Display Risk, Reasons, Standing,<br/>and Advising Recommendations"]
    Back --> Output
    Output --> End(["End Evaluation"])
```

### Expected Risk Classification Test Scenarios

Table 7 defines functional test scenarios for risk classification, prerequisite traversal, unit-load caps, and intervention persistence. Algorithm-only results can be reproduced with `php scripts/test_rules_engine.php`. The comprehensive verification script also exercised database persistence in a local test environment. Browser workflow checks remain outstanding.

**Table 7. Functional Algorithm Test Cases**

| Test ID | Test Scenario | Input Parameters | Expected System Behavior |
|---|---|---|---|
| **TC-01** | Good Standing baseline | `Year=3`, `GWA=1.9`, `Failed=0`, `INC=0`, `DRP=0` | `LOW` risk; Good Standing |
| **TC-02** | Academic Warning boundary | `Year=2`, `GWA=3.1`, `Failed=0`, `INC=0`, `DRP=0` | `MEDIUM` risk |
| **TC-03** | Choke-point INC warning | `Year=2`, `GWA=2.4`, `Failed=0`, `INC=1`, `DRP=0` | `MEDIUM` risk; INC warning and explanatory reason |
| **TC-04** | Dropped-subject warning | `Year=1`, `GWA=2.6`, `Failed=0`, `INC=0`, `DRP=1` | `MEDIUM` risk; DRP warning and explanatory reason |
| **TC-05** | Combined failed, INC, and DRP records | `Year=2`, `GWA=2.9`, `Failed=1`, `INC=1`, `DRP=1` | `MEDIUM` risk; deficiency types remain distinct |
| **TC-06** | Year 4 with one failed subject | `Year=4`, `GWA=2.3`, `Failed=1`, `INC=0`, `DRP=0` | `MEDIUM` risk plus “Needs Back Subject / Summer Class” advisory |
| **TC-07** | High GWA without failed subjects | `Year=3`, `GWA=3.6`, `Failed=0`, `INC=0`, `DRP=0` | `MEDIUM` risk; Academic Standing is “At Risk” |
| **TC-07A** | GWA 3.55 rounding boundary | `Year=3`, `GWA=3.55`, no deficiencies | Rounds to 3.6; `MEDIUM` risk because the HIGH failed-subject condition is not met |
| **TC-07B** | Both HIGH conditions met | `Year=3`, `GWA=3.5`, `Failed=3`, `INC=0`, `DRP=0` | `HIGH` risk |
| **TC-07C** | Three failures below HIGH GWA threshold | `Year=3`, `GWA=3.4`, `Failed=3`, `INC=0`, `DRP=0` | `MEDIUM` risk |
| **TC-07D** | Two failures with high GWA | `Year=3`, `GWA=3.8`, `Failed=2`, `INC=0`, `DRP=0` | `MEDIUM` risk |
| **TC-08** | Multi-level prerequisite chain | Missing `CSC 02` through the prerequisite path to `CSP 15` | Reports the full upstream prerequisite chain |
| **TC-09** | High-risk semester unit cap | `Year=3`, `HIGH` risk, `21` units | Overload warning; cap is `18` units |
| **TC-10** | Advising intervention persistence | Create, read, update, validate, and remove a test advising record in an isolated database | Comprehensive verification output reports the persistence operations completed |

## System Requirements

System requirements identify the hardware, software, development tools, frameworks, and libraries needed for successful system operation.

### Hardware Requirements

The source code does not establish a minimum processor, memory, or storage specification, and this study reports no load-test results from which to derive one. Hardware requirements should be determined for the deployment environment and validated through performance testing.

### Software Requirements

| Software | Recommended Version/Type | Purpose |
|---|---|---|
| Operating System | Windows with XAMPP for local development; compatible server OS for deployment | Hosts the application and database |
| PHP | PHP 8.x | Server-side application development |
| Database | MySQL-compatible database, configured through application settings | Stores student, curriculum, grade, account, and advising data |
| XAMPP | Compatible release, for local development | Provides a local Apache/PHP/database environment; not an application requirement |
| Web Browser | Chrome, Edge, Firefox, or equivalent | Accesses the web-based advising system |
| Code Editor | Visual Studio Code or equivalent | Used to write and maintain application source code |

### Frameworks and Libraries

- Bootstrap 5 for responsive interface components and layout.
- Bootstrap Icons for interface icons.
- PHP PDO for database access using prepared statements.
- Google Fonts and CSS for interface typography and visual styling.

## Security Requirements

The implemented staff roles are `super_admin`, `program_head`, and `teacher`; students have no account or portal. Program Heads manage academic records and advising, Teachers access their assigned teaching and referral workflows, and Super Admin access is restricted to administration. The application uses authenticated routes, password hashing, CSRF validation for state-changing requests, output sanitization, PDO prepared statements, session regeneration, and session timeouts.

## Respondents, Sampling, and Evaluation Plan

The planned student survey population is eligible BSCS students at Silay Institute, Incorporated. The study plan specified obtaining the official population size (N) and calculating a target sample using Slovin’s formula at a 5% margin of error: `n = N / (1 + N × 0.05²)`. However, the available research folder does not contain the official population count, a completed sample-size calculation, a student respondent list, or completed student questionnaires. The manuscript therefore does not claim that the planned student sampling was completed.

The available folder contains three scanned IT expert/faculty consultation forms. The forms are treated as a separate preliminary consultation group. The available scans do not provide a complete respondent roster or enough information to verify every evaluator’s qualifications. The ratings are summarized descriptively only. They are not combined with student survey results, and no pooled weighted mean is reported. A future formal evaluation should document evaluator qualifications, respondent eligibility, the instrument, scoring, and administration procedure before reporting aggregate results.

Functional tests should cover valid and invalid prerequisites, failed courses, INC/DROPPED records, authorized transfer-credit approval, exclusion of transferred grades from GWA, combined failed-subject/GWA risk boundaries, failed-subject retake recommendations, dependent-course prerequisite warnings, access-control failures, and report generation. Actual test outcomes, defects, and fixes belong in the results chapter rather than being reported as completed without test evidence.

## Predictive Modeling Scope and Reporting Limitations

The Python `ml/` directory containing the prediction script and trained model assets has been removed. A PHP integration bridge remains in the source, but the required assets are unavailable; consequently, the current application produces no Decision Tree predictions and includes no predictive-model comparison. The Rules Engine remains the sole source of risk classifications. This study reports no model accuracy, precision, recall, F1 score, or other predictive-performance metric. If a predictive model is pursued in future work, it should be trained and evaluated using real, authorized records with independently defined outcomes; agreement with synthetic labels derived from the Rules Engine would not establish predictive validity.

# Chapter V: Results and Discussion

## Introduction

This chapter interprets the available evidence for the Rule-Based Decision Support System for Student Academic Advising. It includes results from the local Rules Engine verification harness and three scanned IT expert/faculty consultation questionnaires. The forms assess a proposed system and include ratings for functional suitability, performance efficiency, usability, reliability, security, and maintainability. The evidence includes automated rule tests and a recorded local comprehensive verification run. However, the saved comprehensive log conflicts with the current verifier's expected result for the Year 4 seeded student with one failed subject. That log must be regenerated before its database-persistence, security, and performance results are treated as current. No browser-workflow or student-outcome evaluation is available.

## Functional Algorithm Verification Results

The targeted verification harness (`scripts/test_rules_engine.php`) checks deterministic risk classifications, INC/DRP warning status and explanations, Year 4 advising status, GWA rounding boundaries, a representative multi-level prerequisite map, and regular/high-risk unit caps. The recorded CI run reports that all named scenarios and supplementary assertions passed. The comprehensive verifier source (`scripts/chapter5_verification.php`) has also been corrected to use the approved independent risk oracle. However, the saved local output in `docs/CHAPTER5_TEST_LOG.txt` is not synchronized with that current source: it reports HIGH for the Year 4 seeded student with one failed subject, while the current verifier expects MEDIUM. The saved log must therefore be regenerated before its exhaustive, database-persistence, security, and performance results are reported as current. The CI run does not execute TC-10 because it requires a configured MySQL integration environment.

**Table 8. Functional Algorithm Test Execution Results**

| Test ID | Scenario Tested | Expected Output | Actual System Output | Status |
|---|---|---|---|---|
| **TC-01** | Good Standing (`GWA=1.9`, no deficiencies) | `LOW` risk | `LOW` risk | **PASSED** |
| **TC-02** | Academic Warning boundary (`GWA=3.1`) | `MEDIUM` risk | `MEDIUM` risk | **PASSED** |
| **TC-03** | INC mark (`INC=1`) | `MEDIUM` risk and INC alert explanation | `MEDIUM`; INC/Drop Alert status and INC explanation detected | **PASSED** |
| **TC-04** | Dropped mark (`DRP=1`) | `MEDIUM` risk and DRP alert explanation | `MEDIUM`; INC/Drop Alert status and DRP explanation detected | **PASSED** |
| **TC-05** | Combined deficiencies (`1 Failed + 1 INC + 1 DRP`) | `MEDIUM` risk | `MEDIUM`; separate deficiency explanation detected | **PASSED** |
| **TC-06** | Year 4 with one failed subject | `MEDIUM` risk plus back-subject advisory | `MEDIUM`; “Needs Back Subject / Summer Class” status | **PASSED** |
| **TC-07** | GWA `3.6` without failed subjects | `MEDIUM` risk | `MEDIUM` risk; Academic Standing is “At Risk” | **PASSED** |
| **TC-07B** | Three failures and GWA `3.5` | `HIGH` risk | `HIGH` risk | **PASSED** |
| **TC-07C** | Three failures and GWA `3.4` | `MEDIUM` risk | `MEDIUM` risk | **PASSED** |
| **TC-07D** | Two failures and GWA `3.8` | `MEDIUM` risk | `MEDIUM` risk | **PASSED** |
| **TC-08** | Multi-level prerequisite chain | Missing upstream courses are returned | Mock prerequisite map returned `CSC 02 → CSC 03 → CSC 04 → CSP 09 → CSP 10 → CSP 14` | **PASSED** |
| **TC-09** | High-risk load (`21` units; cap `18`) | Overload warning with `3` excess units | Overload detected; message reports `21` against `18` and `3` excess units | **PASSED** |
| **TC-10** | Advising intervention persistence | Create, read-back, update, validation, and cleanup in an isolated MySQL test database | CI run reports NOT RUN; the saved local log requires regeneration against the current verifier | **PENDING RE-VERIFICATION** |

Additional automated boundary checks in the targeted test suite confirmed that GWA `3.0` remains LOW/Good Standing, `3.05` rounds to `3.1` and MEDIUM, and `3.55` rounds to `3.6` and MEDIUM when fewer than three failed subjects are present. The `3.5` HIGH-GWA boundary produces HIGH only when at least three failed subjects are also present. The regular unit-cap check (`27` units against `24`) also passed. The targeted test script’s named scenarios and supplementary assertions passed, but this does not establish browser-workflow correctness or production readiness.

## Summary of Available Questionnaire Results

Three questionnaire sets were identifiable from the scanned pages. Across the visible marked items, “Agree” was the most frequent response, with some “Strongly Agree” selections and several “Neutral” selections. No “Disagree” or “Strongly Disagree” marks were apparent in the scanned rating grids. One form clearly marked “Recommended for implementation.” The overall recommendation boxes on the other two forms were blank or not clearly marked. The free-response recommendation lines were also blank in the available scans.

These responses indicate that the small group of reviewers generally viewed the proposed system design as suitable and feasible for academic advising. Neutral responses, including responses in security, reliability, and maintainability items, show that reviewers did not uniformly endorse every aspect. Because the questionnaire describes a proposed system and the scans do not include an independently verified item-level data file, this chapter does not report a pooled weighted mean or claim that the implemented system passed operational testing. The ratings are preliminary judgments of perceived design suitability.

The respondent count visible in the available folder is three consultation forms. Some profile details are incomplete. No official eligible-student population count, completed Slovin sample calculation, or student survey dataset was available for verification. The results should therefore be read only as limited expert/faculty consultation feedback, not as a representative survey of BSCS students or all eligible personnel.

## Panel Verdict and Chapter Presentation

The evaluator document referenced for this chapter indicates an **“Approved with Minor Revisions”** verdict. This means that the panel found the study and manuscript acceptable in principle, subject to minor documentary revisions. The indicated revisions should be identified and checked by every panel member before the final copy is approved.

For Chapter V, the manuscript must explicitly present the findings of the study, explain the meaning of those findings, and discuss the relationship of the results to the research objectives. The chapter must include the adopted and revised content, the available questionnaire evidence, the interpretation of that evidence, and the effect of the limitations on the conclusions. Presentation of favorable ratings alone is insufficient; each result must be accompanied by an analysis and discussion that identify what the evidence proves, what it does not prove, and what revisions or follow-up work are still required.

Accordingly, the questionnaire responses are presented in this chapter as preliminary expert feedback on the proposed system, not as proof of operational success. The “approved with minor revisions” decision is reported as a panel-status statement and does not replace the need for the functional testing, consistent evaluation data, and methodological documentation recommended below. Minor revisions may include the following adopted presentation corrections:

- Clearly distinguish preliminary consultation findings from operational test results.
- Present the questionnaire response evidence and panel verdict in separate, appropriately labeled sections.
- State the sample count and its limitations without overstating representativeness.
- Explain the analysis and discussion for each result instead of reporting only ratings or comments.
- Include recommendations and follow-up actions in the final chapter and verify that all requested revisions are incorporated.

## Meaning of the Results

The generally favorable ratings suggest that reviewers saw a practical fit between the proposed rule-based approach and the advising tasks described in the study: checking course prerequisites, viewing academic progress, and organizing advising information. The neutral ratings signal areas that require implementation evidence and clearer review, particularly data protection, dependable processing, and ease of future maintenance. Since the forms evaluate a proposal, neither the positive responses nor the single explicit implementation recommendation demonstrate that the system actually reduces advising time, prevents errors, or improves student outcomes.

## Implications for Computer Science Theory

For Rule-Based Decision Theory, the project illustrates how institutional advising knowledge can be represented as explicit IF-THEN conditions and presented with reasons that an adviser can inspect. This supports the theoretical value of transparent, deterministic decision support when the relevant rules are known and can be stated clearly. The consultation ratings indicate perceived appropriateness of this approach, but they do not validate the correctness of the rules or establish that the chosen risk thresholds predict future academic difficulty.

For prerequisite dependency modeling and directed acyclic graphs, the work shows how course relationships can be represented computationally to identify unmet requirements and explore a possible progression path. This is a useful application of graph structure to curriculum planning. The available questionnaires do not test complex curriculum cases or compare the graph-based audit with an independently audited set of student records, so the evidence supports feasibility in concept rather than verified completeness.

More broadly, the study supports a human-centered view of educational decision support: a system can organize evidence and explain rule outcomes while leaving the academic decision with the adviser. The results do not support replacing professional judgment with automated classification. The current implementation contains no operational predictive model, and the available results do not establish predictive performance on real students.

## Implications for Practice

For the BSCS Program Head, a centralized audit with visible prerequisite remarks and risk explanations can support consistent record review and preparation for student consultations. Recommendations should be checked against the student’s current record and institutional rules before action is taken. The system is an aid for prioritizing review and follow-up, not an enrollment approval mechanism or a substitute for academic judgment.

For software development practice, the results point to the need to keep academic rules configurable, versioned, and traceable to approved curriculum documents. Input validation, audit trails, role-based access, backups, and a clear correction process are essential because inaccurate source records can produce misleading outputs even when the code follows its rules exactly. Future deployment should follow testing with real workflows and realistic data volumes.

## Implications for Policy

At the institutional level, the system makes policy governance important. The institution should designate who approves and updates curriculum mappings, grade conversions, risk thresholds, and transfer-credit equivalencies; record the effective date and source of each change; and review the rules with authorized academic personnel before each curriculum cycle. Students and advisers should be able to identify why a recommendation was generated and how a record can be corrected.

Policies for student information should define authorized access, permitted use, retention, backup, incident handling, and accountability for changes to records. Risk labels should not be used as stand-alone grounds for sanctions, restricted enrollment, or other consequential decisions. Any future use for such decisions would require institutional approval, transparent criteria, human review, and validation against appropriate evidence of student outcomes.

## Implications for Key Stakeholders

### Students

Students may benefit from clearer explanations of unmet prerequisites and more structured follow-up. They may also be affected by incorrect or incomplete records and by risk labels that are misunderstood as definitive judgments. Advisers should explain the evidence behind a recommendation and provide a way to correct errors.

### Program Head

The Program Head may use the proposed audit to prioritize review, identify prerequisite bottlenecks, and document follow-up. The Program Head remains responsible for confirming data, considering individual circumstances, and making final academic decisions. The system should provide a defined process for escalating rule exceptions and correcting records.

### Institutional Administrators and IT Personnel

Administrators are responsible for approving the rules and deciding how the tool fits institutional workflows. IT personnel would need to maintain access controls, backups, security updates, change logs, and recovery procedures. The available results do not establish readiness for production deployment or concurrent use.

### Future Researchers and System Developers

Researchers and developers can use the work as a localized example of explainable rule-based decision support. They should distinguish rule-conformance testing from prediction, report the evaluation instrument and sample transparently, and validate any predictive model using real, authorized, independently labeled records.

## Limitations and Their Effects on the Results

The surviving evidence has several limitations that affect how the results can be interpreted:

1. **Small and incompletely documented respondent group.** Only three questionnaire sets were identifiable, and some profile fields were blank. The planned eligible population and Slovin computation could not be verified. This limits representativeness and makes the ratings sensitive to the opinions of a few reviewers.
2. **Proposal-focused questionnaire.** The form asks about the “proposed” system and its design. It does not establish that respondents completed standardized tasks using the final implementation. Consequently, favorable ratings may reflect expected usefulness rather than observed usability, accuracy, speed, reliability, or security.
3. **Instrument mismatch.** The surviving form rates six areas, including maintainability, while the methodology and blank Chapter V tables describe a different set of evaluation criteria and an additional PSSUQ-based instrument. This mismatch prevents valid pooling of the scans into the planned tables and weakens comparability across measures.
4. **Incomplete current integration evidence.** The CI test run does not execute TC-10 because it requires an isolated MySQL environment. A saved local comprehensive log reports persistence, security, and performance checks, but its seeded Year 4 result conflicts with the current verifier source. Regenerate and review that log before relying on those results. Browser workflows, repeated-session reliability, and subsequent academic outcomes remain unverified.
5. **Single-program, single-institution scope.** The rules and curriculum reflect the BSCS program at Silay Institute. Different institutions may use different curricula, grading scales, prerequisite exceptions, and advising practices. The findings cannot be generalized to other programs or institutions without adaptation and evaluation.
6. **Dependence on encoded data and configured rules.** Missing, outdated, or incorrect student records and curriculum mappings can change audit results. This limitation may lead to false risk flags or missed prerequisite requirements regardless of whether the software executes the programmed conditions correctly.
7. **Staff-managed records and no operational predictive model.** Student and curriculum information is maintained through staff workflows, and teachers submit grades through their assigned teaching workflows; direct integration with the Registrar’s information system is not part of the system. The Python `ml/` directory and its prediction assets have been removed. Although a PHP bridge remains in source, it cannot produce predictions without those assets. Risk classifications therefore come only from the deterministic Rules Engine, and no predictive value is evaluated.

## Future Research and Specific Recommendations

Future work should strengthen the evidence in a staged manner:

1. Reconcile the methodology and instrument. Use one clearly specified questionnaire aligned with the system that was actually demonstrated. Document the scale, items, scoring, respondent eligibility, and administration procedure in Chapter IV, then report item frequencies and weighted means from a verified response dataset. Do not combine the surviving consultation forms with a different evaluation instrument.
2. Recruit and document the appropriate respondent groups. Record the official student population count, sample-size calculation, respondent roles, and number of completed forms. Include at least three qualified IT expert evaluators from Computer Science faculty or staff as a separate expert group.
3. Conduct functional validation with independently prepared cases. Have the Program Head or qualified academic personnel verify expected outputs for grade conversion, GWA, standing, prerequisite chains, transfer credits, the combined failed-subject/GWA risk boundaries in Chapter III, failed-subject retake recommendations, and reports. Report the number of cases, pass rate, boundary cases, discrepancies, and corrections. Keep this rule-conformance result separate from prediction metrics.
4. Run usability and operational studies on the implemented system. Ask representative users to complete realistic advising tasks and measure completion, errors, time, and user feedback. Test realistic record volumes and concurrent access before making claims about performance or deployment readiness.
5. Validate security and data governance. Review access control, session handling, input protection, audit logging, backups, and recovery through documented security testing. Establish policies for data minimization, retention, authorized access, record correction, and incident response before using real student records.
6. Evaluate academic impact longitudinally. With institutional approval and appropriate privacy protections, compare relevant outcomes before and after deployment or across suitable comparison groups. Examine whether the Program Head identifies issues earlier, whether follow-up is completed, and whether student progression changes. Account for other factors that may influence those outcomes.
7. Improve retake-focused advising. Validate failed-subject recommendations and prerequisite explanations against the approved BSCS curriculum and institutional academic policies. Confirm that the system clearly identifies subjects requiring retakes and does not present dependent courses as eligible until required prerequisites are passed.
8. Treat machine learning as a separate research question. If a predictive model is pursued, train and validate it on real, authorized historical data with independently defined outcome labels, appropriate privacy safeguards, class-specific metrics, and a held-out or prospective evaluation set. Compare it with the rule-based baseline and retain human review.
9. Study transferability. Replicate the system in other academic programs or institutions only after mapping their rules and curriculum independently. Compare which components can be reused and which require local configuration.

# Chapter VI: Summary, Conclusions, and Recommendations


## Summary of the Study

This study developed and documented a web-based Rule-Based Decision Support System for academic monitoring and advising in the BSCS program of Silay Institute, Incorporated. The system supports curriculum and prerequisite auditing, student and teacher grade workflows, academic standing and risk classification, failed-course retake recommendations, transfer-credit review, advising records, and role-based staff access. It uses PHP, a MySQL-compatible database, Bootstrap, and a deterministic Rules Engine. It does not include an operational predictive model or direct integration with the Registrar's information system.

The system applies explicit academic rules to identify unmet prerequisites and explain risk classifications. HIGH risk requires at least three failed subjects AND a rounded GWA of at least 3.5. MEDIUM risk applies when there is at least one failed subject, an INC, a DRP, or a rounded GWA of at least 3.1, unless the HIGH condition is met. LOW applies when none of those warning conditions is present. INC and DRP remain separate warning conditions and are not counted as failed subjects. A Year 4 student with a failed subject also receives a separate back-subject or summer-class advisory.

The available evaluation evidence consists of automated Rules Engine tests in the CI workflow and three scanned IT expert/faculty consultation forms. The forms show generally favorable visible ratings, but they represent a small preliminary consultation group. The available material does not establish a completed representative student survey, a verified student sample calculation, or improved student academic outcomes.

## Test Proof and Results

The automated test proof is the CI execution of `php scripts/test_rules_engine.php`. The recorded GitHub Actions run completed successfully. Its log shows 13 named risk and boundary scenarios passing, together with 11 supplementary assertions covering warning explanations, Year 4 advisory behavior, risk explanations, academic-standing boundaries, prerequisite chains, and unit-load caps. The output ends with the status “RULES ENGINE STATUS: ALL AUTOMATED TESTS PASSED.”

**Table 9. Summary of Automated Test Evidence**

| Test Group | Test IDs / Evidence | Result |
|---|---|---|
| Risk classification and GWA boundaries | TC-01, TC-02, TC-02A, TC-02B, TC-05, TC-06, TC-07, TC-07A, TC-07B, TC-07C, TC-07D | 11 named scenarios passed |
| INC and DRP handling | TC-03, TC-04, TC-03A, TC-04A, TC-05A | 5 scenarios/assertions passed |
| Year 4 advising behavior | TC-06A, TC-06B, TC-06C | 3 supplementary assertions passed |
| Academic standing and HIGH-risk explanation | TC-02C, TC-07E | 2 supplementary assertions passed |
| Prerequisite and unit-load checks | TC-08, TC-09, TC-09A | 3 supplementary assertions passed |
| Advising-record database persistence | TC-10 | Not run in CI. Requires an isolated MySQL integration environment |
| Browser-based end-to-end workflows | Authentication, permissions, grade entry, audits, transfer review, and report generation | Not yet verified |

The risk tests confirm the intended boundaries. A GWA of 3.0 remains LOW when no other warning condition exists. A GWA of 3.05 rounds to 3.1 and produces MEDIUM. A GWA of 3.55 rounds to 3.6 but does not produce HIGH without at least three failed subjects. Three failed subjects with a rounded GWA of 3.5 produce HIGH. Three failed subjects with a GWA of 3.4, or two failed subjects with a GWA of 3.8, produce MEDIUM. A Year 4 student with one failed subject remains MEDIUM and receives a separate “Needs Back Subject / Summer Class” advisory.

The CI evidence establishes that the tested deterministic rule cases pass. It does not establish database persistence, complete browser workflows, production security, performance under load, or improved student outcomes. TC-10 was not executed in the CI run. The saved local comprehensive verification log also requires regeneration because its Year 4 seeded-student result conflicts with the corrected expected MEDIUM classification. Its previous persistence, security, and performance results are therefore not treated as current verified results.

## Overall Findings in Relation to the Hypothesis

The earlier chapters do not state a formal research hypothesis or null hypothesis. A statistical hypothesis therefore cannot be accepted or rejected from the available evidence. The passing automated tests support the narrower finding that the Rules Engine produced the expected outputs for the tested scenarios. The three consultation forms provide preliminary feedback about perceived suitability. Neither source proves that the system improves student performance, reduces advising time, or predicts academic difficulty.

## Conclusions

The study produced a localized rule-based decision-support implementation for BSCS academic monitoring and advising. The CI test evidence supports the correctness of the specific risk, prerequisite, warning, and unit-cap cases that were executed. The tests confirm the implemented HIGH, MEDIUM, and LOW boundaries and the separate Year 4 back-subject advisory.

The current evidence is not sufficient to conclude that the complete application is ready for institutional deployment. Database persistence testing, browser-based workflow testing, and a current comprehensive verification run remain necessary. The questionnaire evidence is preliminary and limited to three IT expert/faculty consultation forms. No representative student evaluation or longitudinal academic outcome data is available.

The system should therefore be used as an adviser-support tool only after the outstanding integration and user-acceptance tests are completed. Authorized academic personnel must verify student records, review system explanations, and make final academic decisions.

## Major Contributions to Research

First, the work contributes a localized knowledge representation of BSCS advising rules. It makes grading interpretations, prerequisite relationships, academic standing, combined risk thresholds, and recommendation priorities explicit enough to inspect and revise. This offers future educational decision-support research a concrete basis for studying how institutional advising knowledge can be encoded transparently.

Second, it contributes an integrated academic monitoring workflow rather than a stand-alone grade calculator. The design connects student records to curriculum audits, unmet-prerequisite explanations, section monitoring, transfer-credit review, failed-subject retake recommendations, and follow-up history. This provides a practical model for examining how decision-support functions can support the work of a Program Head.

Third, it demonstrates a human-centered use of rule-based computing. The system presents reasons for a risk label and possible prerequisite effects while reserving final decisions for authorized academic personnel. This distinction is relevant to research on explainability, accountability, and appropriate human oversight in educational systems.

Fourth, the study clarifies that deterministic rule matching tests implementation, while prediction requires independent outcomes and real data. The localized BSCS workflow also offers a baseline for replication and refinement, not evidence of generalized effectiveness.

## Recommendations

1. **Regenerate and archive the comprehensive test proof.** Run `scripts/chapter5_verification.php` using the corrected independent risk oracle. Confirm that the Year 4 case with one failed subject expects MEDIUM risk and a separate back-subject/summer-class advisory. Save the complete fresh output and update Chapter V and Chapter VI only from that run.
2. **Execute TC-10 in an isolated MySQL test database.** Verify advising-record creation, read-back, update, validation, and cleanup. Record the database setup, test data, expected results, actual results, and pass/fail status. Do not mark persistence as passed until this test has completed successfully.
3. **Complete browser-based end-to-end testing.** Test login and logout, role permissions, grade submission and correction, student audits, transfer-credit review, advising records, and report generation. Include valid, invalid, and unauthorized actions.
4. **Perform a security and recovery review before deployment.** Verify access controls, session handling, CSRF protection, input validation, audit logs, backup restoration, and error handling. Document the test evidence and address identified defects.
5. **Validate academic rules with authorized personnel.** Obtain approval for grade conversion, GWA rounding, risk thresholds, unit-load caps, prerequisite mappings, retake recommendations, and transfer-credit equivalencies. Compare the curriculum course count and prerequisite map with the official approved BSCS curriculum.
6. **Complete a properly documented user evaluation.** If the institution authorizes a student survey, obtain the official eligible population, calculate the sample using the approved method, document respondent selection, and retain the completed responses. Keep student feedback separate from the IT expert/faculty evaluation group.
7. **Evaluate usability and operational performance.** Ask representative Program Head and Teacher users to complete realistic tasks. Measure task completion, errors, completion time, and user feedback. Test realistic record volumes and concurrent access before making performance claims.
8. **Establish data governance.** Define authorized access, permitted use, retention, backups, incident handling, and procedures for correcting inaccurate student records. Keep risk labels advisory and require human review for consequential academic decisions.
9. **Study academic impact in future work.** With institutional approval and privacy safeguards, evaluate whether use of the system improves early identification and follow-up of academic issues. Use independently defined outcomes and an appropriate comparison or longitudinal design.
10. **Treat predictive modeling as separate future research.** If a predictive model is developed, train and validate it using real, authorized historical records and independent outcome labels. Compare it with the deterministic Rules Engine and report appropriate metrics. Do not claim predictive accuracy from the current rule-based tests.

## References

Albulushi, A. R. (2024). A rule-based expert system for academic advising and guidance toward undergraduate students. *Scholars Journal of Economics, Business and Management, 11*(3), 74–77. https://doi.org/10.36347/sjebm.2024.v11i03.001

Alghamdi, S., Sheta, O. E., & Adrees, M. (2022). A framework of prompting intelligent system for academic advising using recommendation system based on association rules. *IEEE ICEEE 2022*. https://doi.org/10.1109/ICEEE55327.2022.9772526

Alhabashneh, O. (2021). Fuzzy-based adaptive framework for module advising expert system. *Annals of Emerging Technologies in Computing, 5*(1), 13–27. https://doi.org/10.33166/aetic.2021.01.002

Al-Sulami, A., Al-Masre, M., & Al-Malki, N. (2023). Predicting at-risk students’ performance based on LMS activity using deep learning. *International Journal of Advanced Computer Science and Applications, 14*(6). https://doi.org/10.14569/IJACSA.2023.01406129

Alwarthan, S., Aslam, N., & Khan, I. U. (2022). An explainable model for identifying at-risk student at higher education. *IEEE Access, 10*, 107649–107668. https://doi.org/10.1109/ACCESS.2022.3211070

Chanaa, A., & El Faddouli, N. (2024). Prerequisites-based course recommendation: Recommending learning objects using concept prerequisites and metadata matching. *Smart Learning Environments, 11*, Article 16. https://doi.org/10.1186/s40561-024-00301-0

Ghoneim, A. S. E., Salah ElDin, S. E. I., & Hassanein, M. S. (2021). Enhancing academic advising in credit hours system using DSS. *Future Computing and Informatics Journal, 6*(2), 97–110. https://doi.org/10.54623/fue.fcij.6.2.4

Giarratano, J. C., & Riley, G. D. (2004). *Expert systems: Principles and programming* (4th ed.). Course Technology.

Mary, T. A. C., & Rose, P. J. A. L. (2023). Ensemble machine learning model for university students’ risk prediction and assessment of cognitive learning outcomes. *International Journal of Information and Education Technology, 13*(6), 948–958. https://doi.org/10.18178/ijiet.2023.13.6.1891

Méndez, G., Galárraga, L., Chiluiza, K., & Mendoza, P. (2023). Impressions and strategies of academic advisors when using a grade prediction tool during term planning. *Proceedings of the 2023 CHI Conference on Human Factors in Computing Systems*. https://doi.org/10.1145/3544548.3581575

Ortega, J. H. J. C., Lagman, A. C., De Angel, R. M., Alix, A. L., & Lagrazon, P. G. G. (2023). Analysis of a rule-based suggestion platform for academic program completion using the Technology Acceptance Model. *IEEE HNICEM 2023*. https://doi.org/10.1109/HNICEM60674.2023.10589051

Pecuchová, J., & Drlik, M. (2023). Predicting students at risk of early dropping out from course using ensemble classification methods. *Procedia Computer Science, 225*, 3223–3232.

Reyes, J., Ferrer, R. W., Epan, R. J., Villapando, M. A. L., Carse, M. G. F., & Garcia, A. M. B. (2025). Identifying academically at-risk student using predictive analysis model. *International Journal of Computer Applications, 187*(23), 61–65. https://doi.org/10.5120/ijca2025925385

Samaranayake, S., Gunawardena, A. D. A., & Meyer, R. R. (2023). An interactive decision support system for college degree planning. *Athens Journal of Education, 10*(1), 101–116. https://doi.org/10.30958/aje.10-1-6

Shatnawi, R., Althebyan, Q., Ghaleb, B., & Al-Maolegi, M. (2021). A student advising system using association rule mining. *International Journal of Web-Based Learning and Teaching Technologies, 16*(3), 65–78. https://doi.org/10.4018/IJWLTT.20210501.oa5

Sun, J., Mei, S., Yuan, K., Jiang, Y., & Cao, J. (2024). Prerequisite-enhanced category-aware graph neural networks for course recommendation. *ACM Transactions on Knowledge Discovery from Data, 18*(5), 1–21.

Wang, X., Cui, L., Bangash, M., Bilal, M., Rosales, L., & Chaudhry, W. (2022). A machine learning-based course enrollment recommender system. *Proceedings of the 14th International Conference on Computer Supported Education*, 436–443. https://doi.org/10.5220/0011109100003182
