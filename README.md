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

- PHP 8.2 or higher.
- Composer.
- MySQL.
- Redis.
- PHP extensions required by Laravel and the installed Composer packages.
- PHP `pcntl` and `posix` extensions for running Horizon in production.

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

Configure your MySQL database credentials in `.env`:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=forsa_job_board
DB_USERNAME=root
DB_PASSWORD=
```

### 4. Configure Redis

Set the following environment variables:

```env
QUEUE_CONNECTION=redis

REDIS_CLIENT=predis
REDIS_HOST=127.0.0.1
REDIS_PASSWORD=null
REDIS_PORT=6379
REDIS_DB=0
REDIS_CACHE_DB=1
```

Make sure Redis is running and accessible from the application environment.

### 5. Run Database Migrations

Create the database specified in `.env`, then run:

```bash
php artisan migrate
```

### 6. Start the Application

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

For production deployments, run Horizon under a process manager such as Supervisor to keep it running.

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

Configure a working mail driver and email credentials in `.env` before sending reports in production.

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

Run the complete test suite:

```bash
php artisan test
```

The automated tests cover authentication, authorization, job management, applications, CV uploads, security, observers, events, and notification listeners.

## License

This project is developed as a backend training assignment.