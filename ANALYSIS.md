# Forsa Job Board API — Technical Analysis

## Table of Contents

1. [Project Overview](#1-project-overview)
2. [Security Risks and Implemented Protections](#2-security-risks-and-implemented-protections)
3. [Entities and Relationships](#3-entities-and-relationships)
4. [Entity Relationship Diagram](#4-entity-relationship-diagram)
5. [Authorization Matrix](#5-authorization-matrix)
6. [Job Lifecycle](#6-job-lifecycle)
7. [Application Lifecycle](#7-application-lifecycle)
8. [Business Rules](#8-business-rules)

---

## 1. Project Overview

### Purpose

Forsa is a RESTful API that connects job seekers (candidates) with employers. It manages the full lifecycle of job postings and job applications, from company registration through candidate submission and employer review, while maintaining a complete audit trail.

### Architecture

The system is a **Laravel 12 API-only application** with no frontend rendering. All responses are JSON. Authentication is stateless and token-based using Laravel Sanctum. Background work is handled via Redis queues and Laravel Horizon.

```
Client (Postman / Frontend)
         │
         ▼
   HTTP Request
         │
   Laravel Router ──► Throttle Middleware ──► Auth Middleware ──► Role Middleware
         │
   Controller ──► Policy (authorization) ──► Service (business logic) ──► Model
         │                                                                     │
         │                                                             Observer (side effects)
         │                                                                     │
         ▼                                                               AuditLog / Cache
   JSON Resource
```

### Main Modules

| Module | Responsibility |
|---|---|
| **Authentication** | Register, login, logout, token management via Sanctum |
| **Company Management** | Create companies, manage membership (owner/HR roles), admin verification |
| **Job Management** | Create, update, publish, close jobs; skill tagging; search and filtering; caching |
| **Candidate Management** | Profile, skill inventory, skill-matched job feed |
| **Applications** | Submit, withdraw, employer review, status transitions |
| **File Management** | CV upload with PDF validation and ClamAV scanning; protected download |
| **Notifications** | Queued database notifications to employers and candidates |
| **Audit Logging** | Immutable log of application status changes and company verification changes |
| **Scheduled Tasks** | Auto-expire jobs; weekly company application reports |

---

## 2. Security Risks and Implemented Protections

This section documents the security risks that the implementation addresses. The protections are built into the codebase, not patched after an incident.

### 2.1 Unauthenticated Access

**Risk:** All API operations could be accessed without authentication, exposing user data and enabling manipulation.

**Protection:** Every route except `POST /api/register` and `POST /api/login` is wrapped in the `auth:sanctum` middleware. Requests without a valid Bearer token receive HTTP 401.

```php
Route::middleware('auth:sanctum')->group(function () { ... });
```

---

### 2.2 Unauthorized Role Escalation

**Risk:** A user could register with an `admin` or `employer` role by supplying extra fields in the registration payload.

**Protection:** `AuthController::register()` ignores any role-related fields in the request. The only action taken is to attach the `candidate` role unconditionally after user creation:

```php
$candidateRole = Role::where('slug', 'candidate')->firstOrFail();
$user->roles()->attach($candidateRole->id);
```

The registration validation also does not accept `role` or `is_admin` fields. Automated tests verify this.

---

### 2.3 Missing Object-Level Authorization (Broken Object Level Authorization)

**Risk:** A user could read, modify, or delete resources belonging to another user or company by guessing or enumerating IDs.

**Protection:** Every controller action that operates on a specific resource calls `$this->authorize()` backed by a dedicated Policy class:

| Resource | Policy | Key checks |
|---|---|---|
| `Company` | `CompanyPolicy` | `view`: must be a company member or admin. `update`: must be the owner or admin. `verify`: admin only. |
| `Job` | `JobPolicy` | `create/update/publish/close`: must be owner or HR of the job's company, or admin. `delete`: owner only or admin. |
| `Application` | `ApplicationPolicy` | `create`: candidate role, not employer, job must be published. `updateStatus/downloadCv`: employer in the application's company (owner or HR), or admin. `withdraw`: the applicant only, status must be `submitted`. |

---

### 2.4 Cross-Company Job Manipulation

**Risk:** An employer from Company B could update or publish a job belonging to Company A.

**Protection:** `JobPolicy::update()`, `publish()`, and `close()` call `canManageCompany()`, which queries the `company_user` pivot table to confirm the authenticated user is an owner or HR of the specific job's company. No cross-company match means the check returns false and Laravel responds with HTTP 403.

---

### 2.5 Mass Assignment of Sensitive Application Fields

**Risk:** A candidate could submit a crafted payload to set their own application status to `accepted` or override `user_id`.

**Protection:** `Application` fillable fields are limited to `user_id`, `job_id`, `cover_letter`, `status`, and `applied_at`. The `ApplicationService::submit()` method hard-codes `status = 'submitted'` and `user_id` from the authenticated session, ignoring any user-supplied values for those fields. Tests verify this.

---

### 2.6 Duplicate Applications

**Risk:** A candidate could submit multiple applications to the same job, flooding the employer's inbox.

**Protection:** A unique constraint on `applications(user_id, job_id)` is enforced at the database level. At the service level, `ApplicationService::ensureNotApplied()` checks for an existing row before insert and throws a `ValidationException` if one exists.

---

### 2.7 Unsafe File Uploads (Malicious File Execution)

**Risk:** A user could upload an executable file disguised as a PDF to trigger server-side execution or store malware.

**Protection:** `FileUploadService::upload()` applies four sequential checks before storing any file:

1. **Extension check:** `strtolower($file->getClientOriginalExtension()) !== 'pdf'` → reject.
2. **MIME type check:** `$file->getMimeType() !== 'application/pdf'` → reject.
3. **Magic bytes check:** `str_starts_with(file_get_contents($file->getRealPath()), '%PDF-')` → reject if the file content does not begin with the PDF signature. This prevents executables (Windows PE `MZ`, Linux ELF `\x7fELF`, etc.) disguised with a `.pdf` extension.
4. **ClamAV antivirus scan:** `FileScannerInterface::scan()` → reject if the scanner reports infection (exit code 1 from `clamscan`).

All rejected uploads return HTTP 422 with a `cv` validation error. No file is stored until all four checks pass.

---

### 2.8 Unauthorized CV Access

**Risk:** A candidate could download another candidate's CV, exposing personal documents.

**Protection:** CVs are stored on the **`private`** filesystem disk (`storage/app/private`), which is not symlinked into the public web root. The only download route is `GET /api/applications/{application}/cv`, protected by `ApplicationPolicy::downloadCv()`, which allows only admins and employer users who are owner or HR of the application's company. All candidates, including the applicant who uploaded the file, are denied this route. Direct HTTP access via `/storage/cvs/...` requires a valid signed URL; without one, the framework returns HTTP 403 (non-production) or 404 (production).

---

### 2.9 Company Verification Manipulation

**Risk:** A company owner could elevate their own company's verification status to `verified` by sending `verification_status` in the update payload.

**Protection:** `CompanyController::update()` validates only `name`, `slug`, `description`, `website`, and `industry`. The `verification_status` field is absent from the validated array, so `$company->update($validated)` can never touch it through that route.

`CompanyPolicy` defines a `verify` method that restricts the action to admins only. However, this gate method is **not wired to any route** in `routes/api.php` — there is no `PATCH /api/companies/{id}/verify` endpoint and no controller calls `$this->authorize('verify', $company)`. The `verify` gate therefore exists as a defined policy but has no active HTTP path.

`CompanyObserver::updated()` fires whenever any `Company` model is saved and its `verification_status` has changed. It creates an audit log record regardless of how the change was triggered. Since no HTTP endpoint exposes this field, the observer would only run if the value is changed outside the API (for example, via `php artisan tinker` or a future admin endpoint).

---

### 2.10 Brute Force and Abuse via Rate Limiting

**Risk:** Endpoints accepting credentials or high-frequency requests could be abused through automated scripts.

**Protection:** Five rate limiters are registered in `AppServiceProvider::boot()`:

| Limiter name | Limit | Key | Applied to |
|---|---|---|---|
| `login` | 5 req/min | IP address | `POST /api/login` |
| `register` | 3 req/min | IP address | `POST /api/register` |
| `apply` | 5 req/min | `user:{id}` | `POST /api/jobs/{job}/applications` |
| `public-search` | 60 req/min | user ID or IP | `GET /api/jobs`, `GET /api/jobs/{slug}` |
| `admin-operations` | 30 req/min | `user:{id}` | Job/company creation, updates, member management, status changes |

All limiters return HTTP 429 with a human-readable JSON message on breach.

---

### 2.11 Reflected/Injected Security Headers

**Risk:** Browsers could interpret API responses as executable content, enable framing, or leak referrer information.

**Protection:** `SecurityHeadersMiddleware` appends four headers and removes one on every response:

| Header | Value |
|---|---|
| `X-Content-Type-Options` | `nosniff` |
| `X-Frame-Options` | `DENY` |
| `Referrer-Policy` | `strict-origin-when-cross-origin` |
| `Content-Security-Policy` | `default-src 'self'; frame-ancestors 'none'; object-src 'none';` |
| `X-Powered-By` | *(removed)* |

This middleware is registered globally via `bootstrap/app.php`.

---

### 2.12 Horizon Dashboard Exposure

**Risk:** The Laravel Horizon dashboard (`/horizon`) could be accessed by unauthenticated users or non-admin employees.

**Protection:** `HorizonServiceProvider::gate()` defines a `viewHorizon` gate that checks `$user !== null && $user->hasRole('admin')`. Any other user, including authenticated employers and candidates, receives a 403.

---

### 2.13 Insecure Application Status Transitions

**Risk:** An employer could skip forward (e.g., `submitted` → `accepted`) or revert a decision (e.g., `accepted` → `rejected`), or a candidate could manipulate their own status.

**Protection:** `ApplicationService::updateStatus()` enforces a strict state machine (see [Section 7](#7-application-lifecycle)). Any invalid or backwards transition returns `null`, which the controller converts to HTTP 422. The `updateStatus` controller action additionally validates that the submitted status value is within `['under_review', 'interview', 'accepted', 'rejected']`, blocking `submitted` and `withdrawn` as employer-settable targets.

---

## 3. Entities and Relationships

### Core Entities

| Entity | Table | Description |
|---|---|---|
| User | `users` | A person with an account. Can hold multiple roles and belong to multiple companies. |
| Role | `roles` | System-wide role (candidate, employer, admin). Identified by `slug`. |
| Company | `companies` | An employer organization. Has members with company-specific roles. |
| Job | `jobs` | A position advertised by a company. Has a lifecycle of statuses. |
| Skill | `skills` | A named technical or professional skill. Shared across users and jobs. |
| Application | `applications` | A candidate's submission to a specific job. |
| CandidateProfile | `candidate_profiles` | Optional profile data for a candidate. One-to-one with User. |
| Attachment | `attachments` | A stored file (CV) linked to an Application via polymorphic morph. |
| AuditLog | `audit_logs` | Immutable record of important state changes. |
| Notification | `notifications` | Laravel database notifications sent to users. |

### Pivot Tables

| Table | Entities linked | Extra columns |
|---|---|---|
| `role_user` | User ↔ Role | — |
| `company_user` | User ↔ Company | `role` (owner \| hr) |
| `user_skill` | User ↔ Skill | `proficiency_level` |
| `job_skill` | Job ↔ Skill | `is_required` |

### Relationships Summary

```
User  ──< role_user >──  Role
User  ──< company_user >──  Company   [pivot: role = owner|hr]
User  ──<  Applications  (one per user per job)
User  ──1  CandidateProfile
User  ──< user_skill >──  Skill      [pivot: proficiency_level]
Company  ──<  Jobs
Company  ──< Attachments (polymorphic)
Job  ──<  Applications
Job  ──< job_skill >──  Skill        [pivot: is_required]
Application  ──< Attachments (polymorphic, collection = 'cv')
AuditLog  ──  auditable (polymorphic → Application or Company)
Notification  ──  notifiable (polymorphic → User)
```

### Cardinalities

| Relationship | Cardinality | Notes |
|---|---|---|
| User → Roles | many-to-many | A user registered through the API always starts with `candidate` |
| User → Companies | many-to-many | A user can be a member of multiple companies with different company roles |
| Company → Jobs | one-to-many | A job belongs to exactly one company |
| Job → Applications | one-to-many | A candidate may apply to a job only once (unique constraint) |
| User → Applications | one-to-many | A user can apply to many jobs |
| User → CandidateProfile | one-to-one | Optional; created separately after registration |
| Application → Attachments | one-to-many (morph) | Collection = `cv`; latest is used for download |
| AuditLog → auditable | polymorphic | Tracks `Application` (status changes) and `Company` (verification changes) |

---

## 4. Entity Relationship Diagram

```mermaid
erDiagram
    users {
        bigint id PK
        string name
        string email UK
        timestamp email_verified_at
        string password
        string phone
        timestamp created_at
        timestamp updated_at
    }

    roles {
        bigint id PK
        string name
        string slug UK
        text description
        timestamp created_at
        timestamp updated_at
    }

    role_user {
        bigint user_id FK
        bigint role_id FK
    }

    companies {
        bigint id PK
        string name
        string slug UK
        text description
        string website
        string industry
        enum verification_status
        timestamp created_at
        timestamp updated_at
    }

    company_user {
        bigint id PK
        bigint company_id FK
        bigint user_id FK
        enum role
        timestamp created_at
        timestamp updated_at
    }

    skills {
        bigint id PK
        string name UK
        string slug UK
        timestamp created_at
        timestamp updated_at
    }

    user_skill {
        bigint user_id FK
        bigint skill_id FK
        string proficiency_level
        timestamp created_at
        timestamp updated_at
    }

    jobs {
        bigint id PK
        bigint company_id FK
        bigint created_by FK
        string title
        string slug
        longtext description
        text requirements
        string location
        enum employment_type
        enum workplace_type
        decimal salary_min
        decimal salary_max
        string salary_currency
        enum status
        timestamp published_at
        timestamp expires_at
        timestamp created_at
        timestamp updated_at
    }

    job_skill {
        bigint job_id FK
        bigint skill_id FK
        boolean is_required
        timestamp created_at
        timestamp updated_at
    }

    applications {
        bigint id PK
        bigint user_id FK
        bigint job_id FK
        text cover_letter
        enum status
        timestamp applied_at
        timestamp created_at
        timestamp updated_at
    }

    candidate_profiles {
        bigint id PK
        bigint user_id FK UK
        string headline
        text summary
        string location
        tinyint years_of_experience
        timestamp created_at
        timestamp updated_at
    }

    attachments {
        bigint id PK
        string attachable_type
        bigint attachable_id
        bigint uploaded_by FK
        string collection
        string disk
        string path
        string original_name
        string mime_type
        bigint size
        timestamp created_at
        timestamp updated_at
    }

    audit_logs {
        bigint id PK
        bigint user_id FK
        string auditable_type
        bigint auditable_id
        string action
        json old_values
        json new_values
        string ip_address
        text user_agent
        timestamp created_at
        timestamp updated_at
    }

    notifications {
        uuid id PK
        string type
        string notifiable_type
        bigint notifiable_id
        text data
        timestamp read_at
        timestamp created_at
        timestamp updated_at
    }

    users ||--o{ role_user : ""
    roles ||--o{ role_user : ""
    users ||--o{ company_user : ""
    companies ||--o{ company_user : ""
    users ||--o{ user_skill : ""
    skills ||--o{ user_skill : ""
    companies ||--o{ jobs : "has many"
    users ||--o{ jobs : "created_by"
    jobs ||--o{ job_skill : ""
    skills ||--o{ job_skill : ""
    users ||--o{ applications : "submits"
    jobs ||--o{ applications : "receives"
    users ||--o| candidate_profiles : "has one"
    applications ||--o{ attachments : "cv (attachable)"
    companies ||--o{ attachments : "attachable"
    users ||--o{ attachments : "uploaded_by"
    applications ||--o{ audit_logs : "auditable"
    companies ||--o{ audit_logs : "auditable"
    users ||--o{ audit_logs : "user_id"
    users ||--o{ notifications : "notifiable"
```

---

## 5. Authorization Matrix

### System Roles

| Role slug | Assigned by | Description |
|---|---|---|
| `candidate` | Automatically on registration | Can search jobs, apply, manage own profile and CV |
| `employer` | Manual seeding / admin | Enables company creation; company membership grants further permissions |
| `admin` | Manual seeding | Full platform access; Horizon dashboard access |

Company membership adds an internal company role on top of the system role:

| Company role | Who holds it |
|---|---|
| `owner` | First member; assigned on company creation; can manage members |
| `hr` | Added by an owner; can manage jobs but not company details or members |

### Route Authorization Table

| Method | Route | Auth required | Role / Policy check |
|---|---|---|---|
| POST | `/api/register` | No | — |
| POST | `/api/login` | No | — |
| POST | `/api/logout` | Yes | Any authenticated user |
| GET | `/api/me` | Yes | Any authenticated user |
| POST | `/api/companies` | Yes | `CompanyPolicy::create` — employer or admin |
| GET | `/api/companies/{id}` | Yes | `CompanyPolicy::view` — company member or admin |
| PUT | `/api/companies/{id}` | Yes | `CompanyPolicy::update` — company owner or admin |
| GET | `/api/companies/{id}/members` | Yes | `CompanyPolicy::view` — company member or admin |
| POST | `/api/companies/{id}/members` | Yes | `CompanyPolicy::update` — owner or admin |
| PUT | `/api/companies/{id}/members/{user}` | Yes | `CompanyPolicy::update` — owner or admin |
| DELETE | `/api/companies/{id}/members/{user}` | Yes | `CompanyPolicy::update` — owner or admin |
| POST | `/api/jobs` | Yes | `JobPolicy::create` — owner/HR of given company, or admin |
| GET | `/api/jobs` | Yes | `JobPolicy::viewAny` — any authenticated user; global scope limits results to published and non-expired |
| GET | `/api/jobs/{slug}` | Yes | `JobPolicy::viewAny` — any authenticated user; slug-based lookup |
| PUT | `/api/jobs/{id}` | Yes | `JobPolicy::update` — owner/HR of job's company, or admin |
| PATCH | `/api/jobs/{id}/publish` | Yes | `JobPolicy::publish` — owner/HR of job's company, or admin |
| PATCH | `/api/jobs/{id}/close` | Yes | `JobPolicy::close` — owner/HR of job's company, or admin |
| PUT | `/api/jobs/{id}/skills` | Yes | `JobPolicy::update` — owner/HR of job's company, or admin |
| GET | `/api/candidate/profile` | Yes | `role:candidate` middleware |
| POST | `/api/candidate/profile` | Yes | `role:candidate` middleware |
| PUT | `/api/candidate/profile` | Yes | `role:candidate` middleware |
| GET | `/api/candidate/skills` | Yes | `role:candidate` middleware |
| PUT | `/api/candidate/skills` | Yes | `role:candidate` middleware |
| GET | `/api/candidate/jobs` | Yes | `role:candidate` middleware |
| POST | `/api/jobs/{id}/applications` | Yes | `role:candidate` middleware (blocks non-candidates including admins at HTTP level) + `ApplicationPolicy::create` — candidate only (not employer), job published and not expired |
| GET | `/api/candidate/applications` | Yes | `role:candidate` middleware — own applications only |
| PATCH | `/api/candidate/applications/{id}/withdraw` | Yes | `role:candidate` + `ApplicationPolicy::withdraw` — applicant only, status must be `submitted` |
| POST | `/api/candidate/applications/{id}/cv` | Yes | `role:candidate` + ownership check in controller — applicant only |
| GET | `/api/applications/{id}/cv` | Yes | `ApplicationPolicy::downloadCv` — owner/HR of company, or admin |
| PATCH | `/api/applications/{id}/status` | Yes | `ApplicationPolicy::updateStatus` — owner/HR of company, or admin |

### Permission Summary by Role

| Action | admin | employer (owner) | employer (HR) | candidate |
|---|---|---|---|---|
| Register / login | ✓ | ✓ | ✓ | ✓ |
| Create company | ✓ | ✓ | ✓ | ✗ |
| View own company | ✓ | ✓ | ✓ | ✗ |
| Update company details | ✓ | ✓ (own) | ✗ | ✗ |
| Manage company members | ✓ | ✓ (own) | ✗ | ✗ |
| Change verification_status | ✗ (no HTTP route implemented) | ✗ | ✗ | ✗ |
| Create / update / publish job | ✓ | ✓ (own company) | ✓ (own company) | ✗ |
| Delete job | ✓ | ✓ (own company) | ✗ | ✗ |
| Search published jobs | ✓ | ✓ | ✓ | ✓ |
| Apply for job | ✗ (blocked by `role:candidate` middleware) | ✗ | ✗ | ✓ |
| Withdraw application | ✗ | ✗ | ✗ | ✓ (own, submitted only) |
| Update application status | ✓ | ✓ (own company) | ✓ (own company) | ✗ |
| Upload CV | ✗ | ✗ | ✗ | ✓ (own application) |
| Download CV | ✓ | ✓ (own company) | ✓ (own company) | ✗ |
| Access Horizon dashboard | ✓ | ✗ | ✗ | ✗ |

> **Note on admin and application submission:** `ApplicationPolicy::create()` returns `true` for admins at the policy level. However, `POST /api/jobs/{job}/applications` is placed inside the `role:candidate` middleware group in `routes/api.php`. The `EnsureUserHasRole` middleware checks whether the authenticated user holds the `candidate` role slug. An admin user who does not also have the `candidate` role will receive HTTP 403 from the middleware before the policy is evaluated. In practice, admins cannot submit job applications through the HTTP API unless they are also assigned the `candidate` role.

---

## 6. Job Lifecycle

### Statuses

Defined in `App\Enums\JobStatus`:

| Value | Meaning |
|---|---|
| `draft` | Created but not visible to candidates. Default on creation. |
| `published` | Visible to all authenticated users via `PublishedJobScope`. Open for applications if not expired. |
| `closed` | Manually closed by the employer. No longer accepts applications. |
| `expired` | Automatically set by the `jobs:close-expired` command when `expires_at` has passed. |

### Allowed Transitions

```
draft ──────► published ──────► closed
                  │
                  └──────────────► expired  (by scheduled command only)
```

| From | To | Mechanism | Rule enforced |
|---|---|---|---|
| `draft` | `published` | `PATCH /api/jobs/{id}/publish` | `JobPolicy::publish`; job must have `status = draft`; `expires_at` must not be in the past |
| `published` | `closed` | `PATCH /api/jobs/{id}/close` | `JobPolicy::close`; job must have `status = published` |
| `published` | `expired` | `jobs:close-expired` command | Automated; `expires_at <= now()` and `expires_at IS NOT NULL` |

There are no transitions back to `draft`. A closed or expired job cannot be re-opened through any implemented route.

### Slug Generation

Slugs are generated automatically by `JobObserver::creating()` from the job title using `Str::slug()`. If the same company already has a job with that slug, a numeric suffix is appended (`-1`, `-2`, etc.). The slug is re-generated when the title changes (`updating` event). Jobs are looked up by slug via `GET /api/jobs/{slug}`, not by ID.

### Visibility Rules (`PublishedJobScope`)

The global scope applied to all `Job::query()` calls filters to rows where:
- `status = 'published'` **AND**
- `expires_at IS NULL` OR `expires_at >= now()`

This means an expired job (past `expires_at` but still `published` in the database, before the command runs) is already invisible to candidates. The command changes its status to `expired` for data integrity.

### Caching

- `Job::index()` without filters or pagination caches the result under key `jobs.active` for 300 seconds.
- `Job::show()` caches individual jobs under `jobs.{slug}` for 300 seconds.
- `JobObserver::updated()` and `deleted()` invalidate both the `jobs.active` key and the job's own slug key on any update or deletion.

---

## 7. Application Lifecycle

### Statuses

Defined in `App\Enums\ApplicationStatus`:

| Value | Set by | Meaning |
|---|---|---|
| `submitted` | System on creation | Initial state for every new application |
| `under_review` | Employer | Employer has opened the application |
| `interview` | Employer | Candidate invited to interview |
| `accepted` | Employer | Offer extended — terminal |
| `rejected` | Employer | Application declined — terminal |
| `withdrawn` | Candidate | Candidate retracted — terminal |

### Allowed Transitions (State Machine)

Enforced by `ApplicationService::updateStatus()`:

```
submitted ──────► under_review ──────► interview ──────► accepted (terminal)
    │                  │                   │
    │                  ├──────────────────►┘
    │                  │
    │                  ├───────────────────────────────► accepted (terminal)
    │                  │
    │                  └───────────────────────────────► rejected (terminal)
    │                                      │
    │                                      └──────────► rejected (terminal)
    │
    └──────────────────────────────────────────────────────► rejected (terminal)

submitted ──────► withdrawn (terminal, by candidate only)
```

| From | To | Who can trigger | Mechanism |
|---|---|---|---|
| `submitted` | `under_review` | Employer (owner/HR) | `PATCH /api/applications/{id}/status` |
| `submitted` | `rejected` | Employer (owner/HR) | `PATCH /api/applications/{id}/status` |
| `under_review` | `interview` | Employer (owner/HR) | `PATCH /api/applications/{id}/status` |
| `under_review` | `accepted` | Employer (owner/HR) | `PATCH /api/applications/{id}/status` |
| `under_review` | `rejected` | Employer (owner/HR) | `PATCH /api/applications/{id}/status` |
| `interview` | `accepted` | Employer (owner/HR) | `PATCH /api/applications/{id}/status` |
| `interview` | `rejected` | Employer (owner/HR) | `PATCH /api/applications/{id}/status` |
| `submitted` | `withdrawn` | Candidate (applicant only) | `PATCH /api/candidate/applications/{id}/withdraw` |

**Terminal statuses:** `accepted`, `rejected`, `withdrawn`. No transition out of these states is permitted. Any attempt returns `null` from the service and HTTP 422 from the controller.

**Employer input validation:** The `updateStatus` controller validates the submitted `status` as one of `['under_review', 'interview', 'accepted', 'rejected']`. This prevents employers from setting `submitted` or `withdrawn` directly.

### Duplicate Prevention

A unique database constraint on `applications(user_id, job_id)` and a service-level check (`ensureNotApplied`) together prevent a candidate from applying twice to the same job. The service check runs before insert and returns HTTP 422 with a `job_id` validation error.

### Application Events and Notifications

```
Candidate submits application
        │
        ▼
ApplicationSubmitted::dispatch($application)
        │
        ▼ (queued listener — ShouldQueue)
NotifyCompanyAboutNewApplication
        │
        ▼
NewApplicationNotification ──► database channel ──► all owner/HR users of the company


Employer changes status
        │
        ▼
ApplicationStatusChanged::dispatch($application, $oldStatus, $newStatus)
        │
        ▼ (queued listener — ShouldQueue)
NotifyCandidateAboutStatusChange
        │
        ▼
ApplicationStatusNotification ──► database channel ──► the applicant
```

Both listeners implement `ShouldQueue` and are processed asynchronously via Redis queues when the queue worker is running. In the testing environment (`QUEUE_CONNECTION=sync`), they run synchronously.

### Audit Logging on Status Change

`ApplicationObserver::updated()` fires whenever an application is saved. If `status` changed, it creates an `AuditLog` record with:
- `user_id`: the authenticated user who made the change (nullable)
- `auditable_type` / `auditable_id`: polymorphic reference to the application
- `action`: `status_changed`
- `old_values`: `{"status": "<previous_value>"}`
- `new_values`: `{"status": "<new_value>"}`
- `ip_address` and `user_agent` from the current request

---

## 8. Business Rules

### 8.1 Company Ownership and Membership

- Any user with the `employer` role can create a company. The creating user is automatically attached as `owner` in the `company_user` pivot.
- A company must always have at least one `owner`. The API prevents removing the last owner via both the update-role and remove-member endpoints (HTTP 422).
- Membership roles within a company are `owner` and `hr`. These are independent of system roles.
- Only an `owner` (or admin) can add, update, or remove members.
- A `slug` is auto-generated on company creation as `Str::slug($name) . '-' . Str::lower(Str::random(6))`.

### 8.2 Job Publishing and Expiration

- All jobs start as `draft`. They are only visible in the public job feed after being published.
- Publishing requires the job's `expires_at` to either be null or in the future.
- An optional `expires_at` timestamp can be set at creation or update. The validation rule is `after:today`.
- The `jobs:close-expired` command runs daily at midnight. It selects all `published` jobs with a non-null `expires_at <= now()` and sets their status to `expired`.
- The `PublishedJobScope` additionally excludes jobs with a past `expires_at` from all `Job::query()` results, so expired-but-not-yet-processed jobs become invisible before the command runs.
- Job slugs are unique per company (composite unique constraint on `company_id, slug`).

### 8.3 Candidate Eligibility to Apply

A candidate may apply to a job if **all** of the following are true (enforced by `ApplicationPolicy::create`):

1. The user has the `candidate` role.
2. The user does **not** have the `employer` role.
3. The job has `status = published`.

Additionally enforced at the controller level:
4. The job's `expires_at` is either null or in the future (HTTP 422 if expired).
5. The candidate has not already applied to this job (HTTP 422 if duplicate).

The `apply` rate limiter allows a maximum of 5 application submissions per minute per user.

### 8.4 Skill Matching

The candidate job feed (`GET /api/candidate/jobs`) returns all published jobs sorted by a **match percentage**. The calculation is performed by `SkillMatchService::calculate(array $candidateSkills, array $jobSkills): float`:

```
match_percentage = (count of job's required skills the candidate has) / (total job required skills) × 100
```

- If the job has no required skills, the result is `0.0`.
- Only skills marked `is_required = true` in `job_skill` are considered.
- The result is rounded to two decimal places.
- Each `JobResource` includes a `match_percentage` field when this value is set.

### 8.5 CV Upload Rules

Enforced by `FileUploadService::upload()`:

| Rule | Constraint |
|---|---|
| File extension | Must be `.pdf` (case-insensitive) |
| MIME type | Must be `application/pdf` as reported by the server |
| Magic bytes | File content must begin with `%PDF-` |
| Maximum size | 5 MB (5 × 1,024 × 1,024 bytes) — additionally validated by the controller at 5,120 KB |
| Virus scan | Must pass `FileScannerInterface::scan()` (ClamAV in production) |
| Storage | Stored on the `private` disk under `cvs/{application_id}/{uuid}.pdf` |
| Authorization | Only the application owner may upload |
| Response | Path and disk are never returned in the upload response |

### 8.6 CV Download Rules

Enforced by `ApplicationPolicy::downloadCv()` and `CvController::download()`:

| Rule | Constraint |
|---|---|
| Authorization | Only the company's owner, HR, or an admin may download |
| Disk verification | The attachment must be stored on the `private` disk |
| File existence | The file path must exist on the disk |
| Response | Returns `response()->download()` with `Content-Type: application/pdf` |

### 8.7 Audit Logging

The system records two categories of change automatically via model observers:

| Observer | Trigger | Action recorded |
|---|---|---|
| `ApplicationObserver` | `Application::updated` when `status` changed | `status_changed` on `applications` |
| `CompanyObserver` | `Company::updated` when `verification_status` changed | `verification_status_changed` on `companies` |

Audit log records are written synchronously within the same request. The `user_id` column is nullable (`ON DELETE SET NULL`), so logs survive user deletion. The `auditable_type`/`auditable_id` columns use a nullable polymorphic morph, so they survive model deletion without breaking referential integrity.

### 8.8 Weekly Company Reports

The `companies:weekly-report` command runs every Monday at 08:00. For each company, it:

1. Counts applications submitted in the last 7 days grouped by `status`.
2. Structures the report across five statuses: `submitted`, `under_review`, `interview`, `accepted`, `rejected`.
3. Sends a `WeeklyCompanyReportMail` to every `owner` and `hr` member of the company.

The command uses `withoutOverlapping()` and `onOneServer()` scheduling guards.

### 8.9 Notifications Storage

Both notification types (`NewApplicationNotification`, `ApplicationStatusNotification`) use the `database` channel exclusively. Notifications are stored in the `notifications` table as JSON `data` payloads with a UUID primary key. No email or SMS delivery is implemented.

### 8.10 Verification Status

Company verification is managed outside the standard update flow. The `verification_status` column defaults to `pending`. The standard `PUT /api/companies/{id}` endpoint excludes `verification_status` from its validation rules, so this field cannot be changed through that route by any user.

`CompanyPolicy` defines a `verify` method (`admin` only), but this gate is **not wired to any route** in `routes/api.php`. There is no implemented HTTP endpoint for changing verification status. If the field is changed by any mechanism (for example, via `php artisan tinker`), `CompanyObserver::updated()` fires and creates an audit log record capturing the old and new values.
