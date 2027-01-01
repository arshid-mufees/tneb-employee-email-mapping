# Project report — Employee Email Mapping and Management System

**Academic portfolio reconstruction** · PHP / MySQL / XAMPP · Windows app-mode launcher

## Abstract
This system centralizes employee contact and identity mapping. It provides a searchable directory, separates access according to responsibility, and requires a manager's endorsement followed by an administrator's decision before changing existing employee information. Request decisions, account changes and exports are audited. In-app notifications are generated transactionally with decisions; optional mail is queued separately.

## Sample structure and data minimization
The supplied reference CSV contained 1,000 records and 13 headings. The project uses only its organizational concepts; it generates independently fictional records rather than copying employee data.

| Reference concept | System equivalent |
|---|---|
| Employee ID, Full Name | employee_code, full_name |
| Job Title | designation |
| Department, Business Unit | departments, business_units |
| Hire Date, Country, City | hire_date, country, city |
| Position ID, official/personal email, mobile | Added to meet project requirements |
| Gender, ethnicity, age, annual salary, bonus | Intentionally excluded as unnecessary for email mapping |

## Architecture
```mermaid
flowchart TD
 U[End user / Manager / Admin] --> W[Windows browser app-mode or browser]
 W --> A[Apache + PHP controller]
 A --> S[Session, CSRF, validation, RBAC]
 S --> L[Directory, requests, administration]
 L --> D[(MySQL / InnoDB)]
 D --> Q[Email outbox]
 Q --> E[CLI mail worker]
```

## Entity relationship
```mermaid
erDiagram
 DEPARTMENTS ||--o{ EMPLOYEES : department
 BUSINESS_UNITS ||--o{ EMPLOYEES : unit
 EMPLOYEES ||--o{ EMPLOYEES : manages
 EMPLOYEES ||--o{ CHANGE_REQUESTS : subject
 EMPLOYEES ||--o{ CHANGE_REQUESTS : requester
 EMPLOYEES ||--o{ CHANGE_REQUESTS : reviewer
 EMPLOYEES ||--o{ NOTIFICATIONS : receives
 EMPLOYEES ||--o{ EMAIL_OUTBOX : recipient
 EMPLOYEES ||--o{ AUDIT_LOG : actor
 EMPLOYEES {
   bigint id PK
   varchar employee_code UK
   varchar position_code UK
   varchar official_email UK
   varchar password_hash
   int department_id FK
   int unit_id FK
   bigint manager_id FK
   enum role
   boolean active
 }
 CHANGE_REQUESTS {
   bigint id PK
   bigint employee_id FK
   bigint requester_id FK
   bigint manager_id FK
   text old_values
   text new_values
   enum status
   bigint admin_id FK
 }
```

## Access matrix

| Capability | End User | Manager | Admin |
|---|---|---|---|
| View/export records | Own | Own + direct reports | All |
| Submit field correction | Own | Own / direct reports | Not a request originator |
| Review manager stage | No | Assigned reports only | No |
| Final decision | No | No | Yes, independent |
| Create/archive account and roles | No | No | Yes (not own role/status) |
| Manage organization references | No | No | Yes |
| Bulk import and audit | No | No | Yes |
| Own notifications / password | Yes | Yes | Yes |

## State machine
```mermaid
flowchart LR
 A[Employee submits] --> B[Pending manager]
 B -->|Approve| C[Pending admin]
 M[Manager submits and endorses team change] --> C
 B -->|Reject| R[Rejected]
 C -->|Reject| R
 C -->|Approve and revalidate| D[Approved + DB update]
```
Employee data and transitions are validated server-side. A pending request captures old and proposed values; only final approval mutates existing profile values.

## Security & limitations
- Password hashing with PHP's PASSWORD_DEFAULT; no plaintext stored. Temporary credentials must be changed outside shared local demonstration mode.
- Prepared PDO statements, escaped HTML, CSRF tokens, HttpOnly SameSite session cookie, 30-minute idle timeout, session regeneration and account auth-version invalidation.
- Rate-limit failed logins per identifier and IP. Database uses unique IDs and official emails, foreign keys and InnoDB transactions. Final approval locks records and rechecks the snapshot.
- CSV export neutralizes spreadsheet-formula prefixes. Bulk import size/row limits; no uploaded file is retained. This is CSV support, not native XLSX.
- App directory protection via Apache .htaccess; CLI-only setup and mail scripts. App database user does not have DDL or GRANT permission; database operators still have access, so audit logs are not cryptographically immutable, and storage-at-rest encryption is not provided by the application.
- In public/production environments add verified HTTPS, secret management, real identity lifecycle, monitoring, password recovery policy, abuse detection, database encryption/backups and independent security review. Do not use the demo with real employee data.
- Demo email domain is reserved and non-deliverable. Placeholder mobiles are not real telephone numbers. Head manager/admin profile governance requires a separate independent reviewer. The Windows launcher is an app-mode web window, not a natively compiled desktop binary.
- No real TNEB server access, no claim that this is an official implementation.

## Acceptance checklist
1. Install XAMPP, import schema, generate 100 fictional records. Login by EMP ID and official email.
2. End User sees only own records; attempts to open another ID fail.
3. Manager views only direct reports and cannot review other teams.
4. Admin sees all and cannot approve a pending-manager request.
5. End User submits a mapping change; manager approves; admin approves; new value visible only after final approval.
6. Reject at manager or admin stage; data unchanged; required rejection reason.
7. Try a duplicate official email, duplicate employee/position ID and duplicate pending request; database and service reject.
8. Check notices, audit events, account disabling and forced password reset.
9. Export scoped CSV, import a new account via exact template, verify rollback on any invalid CSV row.
10. Back up to private storage and restore the backup in an isolated test environment.
11. Test email only with a private authorized non-demo configuration and verified SMTP transport.
12. Run PHP lint and integration tests in the provided GitHub workflow. Record actual results rather than assuming passes.

## Interview description
Reconstructed an employee email mapping application using PHP, PDO and MySQL. Designed normalized employee and organizational data tables, three user roles, scoped access controls, and a two-stage change-approval workflow. Implemented relational constraints, password hashing, session security, CSV data exchange, audit history and notification queues using fictional data.
