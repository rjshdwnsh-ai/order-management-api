# Order Management API

A RESTful Order Management API built with Laravel 11, PHP 8.2+, and MySQL. It supports customer authentication, product management, order processing, payment webhooks, queued email notifications, and sales reporting.

## Tech Stack

- PHP 8.2+
- Laravel 11
- MySQL
- Laravel Sanctum
- Laravel Queues (database driver)
- Laravel Scheduler
- PHPUnit

## Features

### Authentication
- Customer registration and login.
- Token-based authentication using Laravel Sanctum.
- Admin and customer roles.
- Protected API routes.

### Products
- Admin-only product creation, update, and deletion.
- Soft deletes.
- Product listing with pagination and name/SKU search.
- Customers can view active products.

### Orders
- Customers can place orders with multiple products.
- Stock validation and decrement inside database transactions.
- Row locking to prevent overselling.
- Order item prices are stored as snapshots.
- Order statuses: pending, paid, cancelled, shipped.

### Payments
- HMAC-SHA256 webhook signature validation.
- Payment processing and order status updates.
- Idempotency using unique transaction IDs.

### Email Notifications
- Order confirmation email dispatched through a queued job.
- Three job attempts configured.
- Database queue driver supported.

### Sales Report
- Admin-only top five products by quantity sold.
- Date range filtering.
- Aggregated database query to avoid N+1 queries.
- Only paid and shipped orders are counted.

### Scheduled Tasks
- Cancels pending orders older than 30 minutes.
- Restores product stock when an order is cancelled.

## Installation

### Requirements
- PHP 8.2+
- Composer
- MySQL
- Laravel-compatible PHP extensions

### Setup

Clone the repository:

```bash
git clone https://github.com/rjshdwnsh-ai/order-management-api.git
cd order-management-api
```

Install dependencies:

```bash
composer install
```

Create environment configuration:

```bash
copy .env.example .env
```

Generate application key:

```bash
php artisan key:generate
```

Configure your MySQL database in `.env`:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=order_management_api
DB_USERNAME=root
DB_PASSWORD=
```

Configure queue and email:

```env
QUEUE_CONNECTION=database
MAIL_MAILER=log
```

Configure the payment webhook secret:

```env
PAYMENT_WEBHOOK_SECRET=your-secure-secret
```

Run migrations and seeders:

```bash
php artisan migrate --seed
```

Clear configuration cache:

```bash
php artisan config:clear
```

Start the application:

```bash
php artisan serve
```

## Default Local Accounts

The database seeder creates these development accounts:

| Role | Email | Password |
|---|---|---|
| Admin | admin@example.com | Admin@12345 |
| Customer | customer@example.com | Customer@12345 |

These are development credentials only. Change them before using the application outside a local environment.

## API Endpoints

Base URL: `http://127.0.0.1:8000/api`

### Authentication

| Method | Endpoint | Description |
|---|---|---|
| POST | `/register` | Register customer |
| POST | `/login` | Login |
| GET | `/me` | Current authenticated user |
| POST | `/logout` | Logout |

### Products

| Method | Endpoint | Description |
|---|---|---|
| GET | `/products` | List products |
| POST | `/products` | Create product (admin) |
| GET | `/products/{id}` | View product |
| PUT/PATCH | `/products/{id}` | Update product (admin) |
| DELETE | `/products/{id}` | Soft-delete product (admin) |

Product listing supports pagination and search by product name or SKU.

### Orders

| Method | Endpoint | Description |
|---|---|---|
| GET | `/orders` | List customer's orders |
| POST | `/orders` | Place an order |
| GET | `/orders/{id}` | View an order |

### Payment Webhook

| Method | Endpoint | Description |
|---|---|---|
| POST | `/webhooks/payment` | Process payment notification |

The webhook requires an `X-Signature` header containing the HMAC-SHA256 signature of the raw JSON request body, generated using `PAYMENT_WEBHOOK_SECRET`.

Example request body:

```json
{
  "order_id": 1,
  "transaction_id": "TXN-10001",
  "amount": 1000
}
```

### Admin Sales Report

| Method | Endpoint | Description |
|---|---|---|
| GET | `/admin/reports/top-products` | Top five products by quantity sold |

Example:

```text
GET /api/admin/reports/top-products?from_date=2026-11-01&to_date=2026-11-29
```

Only administrators can access this endpoint.

## Queue Worker

Run the queue worker in a separate terminal:

```bash
php artisan queue:work
```

Emails use the log mail driver in local development. Check `storage/logs/laravel.log` for generated email content.

## Scheduler

The application schedules expired-order cancellation every minute.

For local development, run:

```bash
php artisan schedule:work
```

In production, configure Laravel's scheduler to execute `php artisan schedule:run` every minute using the server's task scheduler or cron.

## Running Tests

Run the complete test suite:

```bash
php artisan test
```

Current verified test results:

- 7 tests passed.
- 18 assertions passed.

Tests cover order stock reduction, insufficient stock, order ownership authorization, invalid webhook signatures, and webhook idempotency.

## Design Decisions

- **Database transactions:** Order creation and stock updates are performed atomically.
- **Row locking:** Product rows are locked during order placement to reduce overselling risk.
- **Price snapshots:** Order items retain their purchase-time prices even if product prices change later.
- **Enums:** Order statuses use a PHP backed enum.
- **Policies and authorization:** Access is controlled according to user roles and resource ownership.
- **Webhook security:** HMAC-SHA256 verifies webhook authenticity.
- **Idempotency:** Unique transaction IDs prevent duplicate payment processing.
- **Queues:** Email notifications run asynchronously.
- **Query optimization:** Sales reports use SQL aggregation and joins.

## Potential Improvements

- Add comprehensive automated tests for product CRUD, sales reports, and scheduled cancellation.
- Add integration with a real email provider.
- Add payment-provider integration and webhook event logging.
- Add API rate limiting and monitoring.
- Add structured logging and production deployment automation.
- Add OpenAPI/Swagger documentation.

## AI Tools

AI coding assistance was used during development for implementation guidance, debugging, code review, and test preparation. All generated code was reviewed and tested as part of the development process.
