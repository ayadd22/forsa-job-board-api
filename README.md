# Forsa - Job Board API

Forsa is a RESTful Job Board API built with Laravel. It connects candidates with employers and provides functionality for company management, job publishing, candidate profiles, job applications, and application tracking.

## Tech Stack

- PHP 8.2+
- Laravel 12
- MySQL
- Laravel Sanctum
- Redis
- Laravel Horizon
- Predis
- PHPUnit

## Main Features

- Authentication and authorization using Laravel Sanctum.
- Role-based access control for candidates, employers, and administrators.
- Company and job management.
- Candidate profiles and skills management.
- Job matching based on required skills.
- Job application submission, tracking, and withdrawal.
- Secure CV uploads and protected downloads.
- Rate limiting and security headers.
- Model observers and audit logging.
- Job caching and cache invalidation.
- Event-driven notifications using queued listeners.
- Background job processing using Redis and Laravel Horizon.

## Requirements

- PHP 8.2 or higher with the extensions required by Laravel 12 (mbstring, openssl, pdo, tokenizer, xml, ctype, json, bcmath, fileinfo, curl, dom).
- Composer 2.x.
- MySQL (any version supported by Laravel 12's PDO driver; the project has no MySQL-version-specific requirements).
- Redis (required for the queue worker and Horizon in production; not required to run the test suite).
- PHP `pcntl` and `posix` extensions for running Horizon in production (Linux only).

> **Testing only:** The test suite uses an SQLite in-memory database and a synchronous queue driver. MySQL and Redis do not need to be running to execute `php artisan test`.

## Installation

### 1. Clone the Repository

```bash
git clone <repository-url>
cd forsa-job-board-api
```

### 2. Install Dependencies

```bash
composer install
```

### 3. Configure Environment

Copy the example environment file:

```bash
cp .env.example .env
```

Generate the application key:

```bash
php artisan key:generate
```

Open `.env` and set your application details:

```env
APP_NAME=Forsa
APP_ENV=local
APP_DEBUG=true
APP_URL=http://127.0.0.1:8000
```

### 4. Configure the Database

Create a MySQL database, then set the credentials in `.env`:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=forsa_job_board
DB_USERNAME=root
DB_PASSWORD=
```

### 5. Configure Redis

Redis is used for the queue worker and Horizon. Set the following in `.env`:

```env
QUEUE_CONNECTION=redis

REDIS_CLIENT=predis
REDIS_HOST=127.0.0.1
REDIS_PASSWORD=null
REDIS_PORT=6379
REDIS_DB=0
REDIS_CACHE_DB=1
```

Make sure Redis is running and accessible before starting the application.

### 6. Configure the Cache and Session Store

The default `.env.example` stores cache and sessions in the database:

```env
CACHE_STORE=database
SESSION_DRIVER=database
```

Both tables are created by `php artisan migrate` (see the next step). No separate action is required.

### 7. Run Database Migrations

```bash
php artisan migrate
```

This creates all application tables including users, roles, jobs, applications, notifications, and the cache and session tables.

### 8. Link Public Storage

```bash
php artisan storage:link
```

This creates the symlink `public/storage` → `storage/app/public`, as defined in `config/filesystems.php`. It makes files stored on the `public` disk accessible through the web server. CV files are stored on the separate `private` disk (`storage/app/private`) and are **not** exposed by this command.

### 9. Start the Application

```bash
php artisan serve
```

The API will be available at:

`http://127.0.0.1:8000`

## Background Notifications

Forsa uses Laravel Events and queued Listeners to process notifications asynchronously.

### Events

- `ApplicationSubmitted`: Dispatched when a candidate submits a job application.
- `ApplicationStatusChanged`: Dispatched when an application's status changes.

### Listeners

- `NotifyCompanyAboutNewApplication`: Notifies company owners and HR users about new applications.
- `NotifyCandidateAboutStatusChange`: Notifies candidates when their application status changes.

Notifications are stored using Laravel's database notification channel.

### Queue Processing with Redis

Queued listeners are processed through Redis instead of delaying API responses.

The queue connection is configured in `.env`:

```env
QUEUE_CONNECTION=redis
```

### Laravel Horizon

Horizon monitors and manages Redis queue workers.

Start Horizon using:

```bash
php artisan horizon
```

The Horizon dashboard is available at:

`http://127.0.0.1:8000/horizon`

Access is restricted to authenticated users with the `admin` role.

For production deployments, run Horizon under a process manager such as Supervisor to keep it running. A minimal Supervisor configuration looks like:

```ini
[program:horizon]
process_name=%(program_name)s
command=php /path-to-your-project/artisan horizon
autostart=true
autorestart=true
user=www-data
redirect_stderr=true
stdout_logfile=/path-to-your-project/storage/logs/horizon.log
stopwaitsecs=3600
```

## Automated Tasks & Scheduler

Forsa uses Laravel Artisan Commands and Scheduler to automate periodic operations.

### Artisan Commands

**1. Close Expired Jobs**

The `jobs:close-expired` command automatically changes published jobs to `expired` when their application deadline has passed.

Run manually:

```bash
php artisan jobs:close-expired
```

**2. Weekly Company Reports**

The `companies:weekly-report` command generates and emails a weekly applications report to company owners and HR users.

The report includes applications submitted during the last 7 days, grouped by their current status:

- New applications (`submitted`).
- Under review (`under_review`).
- Interviews (`interview`).
- Accepted applications (`accepted`).
- Rejected applications (`rejected`).

Run manually:

```bash
php artisan companies:weekly-report
```

Configure a working mail driver and email credentials in `.env` before sending reports in production:

```env
MAIL_MAILER=smtp
MAIL_HOST=your-smtp-host
MAIL_PORT=587
MAIL_USERNAME=your-username
MAIL_PASSWORD=your-password
MAIL_FROM_ADDRESS="noreply@example.com"
MAIL_FROM_NAME="${APP_NAME}"
```

### Scheduled Tasks

Both commands are registered in `routes/console.php`:

| Task | Schedule |
|---|---|
| Close expired jobs | Daily at 00:00 |
| Send weekly company reports | Every Monday at 08:00 |

Both scheduled tasks use:

- `withoutOverlapping()` to prevent overlapping executions.
- `onOneServer()` to prevent duplicate execution across multiple application servers.

These features require a cache store that supports atomic locks. When running multiple application servers, they must share the same cache backend.

### Running the Scheduler

For local development, start the scheduler worker:

```bash
php artisan schedule:work
```

For Linux production servers, configure a Cron Job to execute Laravel's scheduler every minute:

```bash
* * * * * cd /path-to-your-project && php artisan schedule:run >> /dev/null 2>&1
```

Replace `/path-to-your-project` with the actual project directory.

To inspect registered scheduled tasks:

```bash
php artisan schedule:list
```

## Running Tests

The test suite uses an SQLite in-memory database and a synchronous queue driver configured in `phpunit.xml`. MySQL and Redis do not need to be running.

Run the complete test suite:

```bash
php artisan test
```

Run only the Unit test suite:

```bash
php artisan test --testsuite=Unit
```

Run only the Feature test suite:

```bash
php artisan test --testsuite=Feature
```

### Last Verified Test Results

The following results were obtained by running `php artisan test` on the codebase as of the last verification:

```
Tests:  105 passed (332 assertions)
Duration: ~2.3 s
Failures: 0
```

The 105 tests are distributed across two suites:

| Suite | Test files | Coverage areas |
|---|---|---|
| Unit | `SkillMatchServiceTest`, `SkillMatchTest`, `ApplicationEligibilityTest`, `ApplicationStatusTest`, `JobExpirationTest` | Skill matching percentages, candidate eligibility policy, application status transitions, job expiration logic |
| Feature | `ApplicationControllerTest`, `AuthControllerTest`, `CompanyObserverTest`, `CvControllerTest`, `JobControllerTest`, `JobObserverTest`, `ScheduledCommandsTest`, `SecurityHeadersTest`, `ExampleTest`, `Api/JobControllerTest`, `Authorization/CompanyControllerTest`, `Authorization/CompanyMemberTest`, `Authorization/JobAuthorizationTest`, `Authorization/PolicyTest` | HTTP endpoints, authorization, rate limiting, file upload/download, observers, events, scheduled commands |

### Test Coverage

Code coverage measurement is **not available** in the current environment. Neither PCOV nor Xdebug is loaded by the PHP CLI (`extension_loaded('pcov')` and `extension_loaded('xdebug')` both return false). `phpunit.xml` does not configure a `<coverage>` element.

Running `php artisan test --coverage` will fail with:

```
No code coverage driver is available
```

To enable coverage reporting, install one of the following:

- **PCOV** (recommended for CI — coverage only, lower overhead): install the `pcov` extension and add `extension=pcov` to `php.ini`.
- **Xdebug 3** (also provides step debugging): download the matching DLL from [xdebug.org](https://xdebug.org/download) for your PHP version and add `zend_extension=xdebug` to `php.ini`.

Once a driver is loaded, add a `<coverage>` element to `phpunit.xml` and run:

```bash
php artisan test --coverage --coverage-html=coverage-report
```

## Security Protections

The following protections are implemented in the application code and apply to every request.

### Response Security Headers

Applied globally by `SecurityHeadersMiddleware` on every HTTP response:

| Header | Value | Purpose |
|---|---|---|
| `X-Content-Type-Options` | `nosniff` | Prevents browsers from MIME-sniffing a response away from the declared content type |
| `X-Frame-Options` | `DENY` | Blocks the API from being embedded in a frame or iframe |
| `Referrer-Policy` | `strict-origin-when-cross-origin` | Limits referrer information sent on cross-origin requests |
| `Content-Security-Policy` | `default-src 'self'; frame-ancestors 'none'; object-src 'none';` | Restricts resource loading and prevents framing |
| `X-Powered-By` | *(removed)* | Suppresses server technology disclosure |

### Rate Limiting

Configured in `AppServiceProvider` and applied via route middleware. All limiters return HTTP 429 on breach.

| Limiter | Limit | Key | Routes |
|---|---|---|---|
| `login` | 5 req / min | IP address | `POST /api/login` |
| `register` | 3 req / min | IP address | `POST /api/register` |
| `apply` | 5 req / min | Authenticated user ID | `POST /api/jobs/{job}/applications` |
| `public-search` | 60 req / min | User ID or IP address | `GET /api/jobs`, `GET /api/jobs/{slug}` |
| `admin-operations` | 30 req / min | Authenticated user ID | Job/company creation, updates, member management, status changes |

### CV File Upload Security

CV uploads are validated by `FileUploadService` using four sequential checks before any file is stored:

| Check | Rule |
|---|---|
| File extension | Must be `.pdf` (case-insensitive) |
| MIME type | Must be `application/pdf` as reported by the server |
| Magic bytes | File content must begin with `%PDF-` (blocks executables disguised with a `.pdf` name) |
| Antivirus scan | Must pass `FileScannerInterface::scan()` — uses ClamAV (`clamscan`) in production |

Files that fail any check are rejected with HTTP 422. No file is written to disk until all four checks pass.

### Private File Storage

CV files are stored on the `private` disk, whose root is `storage/app/private` (configured in `config/filesystems.php` with `'serve' => false`). This directory is not symlinked into the web root, so its contents have no direct HTTP path.

The only way to download a CV is through `GET /api/applications/{application}/cv`, which is protected by `ApplicationPolicy::downloadCv()`. The controller reads the file using `Storage::disk('private')` and returns it via `response()->download()`. Access is limited to company owners, HR members, and admins.

### Authentication and Authorization

- All routes except `/api/register` and `/api/login` require a valid Sanctum Bearer token.
- Role-based access is enforced by the `role:candidate` and `role:admin` middleware and by dedicated Policy classes (`ApplicationPolicy`, `JobPolicy`, `CompanyPolicy`).
- Registration always assigns the `candidate` role regardless of any role-related fields in the request payload.
- Application status transitions are enforced by a strict state machine in `ApplicationService::updateStatus()`. Terminal statuses (`accepted`, `rejected`, `withdrawn`) cannot transition further.
- The Horizon dashboard (`/horizon`) is restricted to users with the `admin` role via a Gate definition in `HorizonServiceProvider`.

## License

This project is developed as a backend training assignment.
