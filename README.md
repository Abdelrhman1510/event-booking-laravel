# Event Booking System - Backend API

A comprehensive Laravel-based REST API for managing events, tickets, bookings, and payments with role-based access control.

## Quick Start (2 minutes)

```bash
# 1. Install dependencies
composer install

# 2. Setup environment
cp .env.example .env
php artisan key:generate

# 3. Database setup
php artisan db:create
php artisan migrate --seed

# 4. Start server
php artisan serve
```

**API ready at**: `http://localhost:8000`

## Quick Login Credentials (From Seeded Data)

| Role | Email | Password |
|------|-------|----------|
| Admin | admin@example.com | password |
| Organizer | organizer@example.com | password |
| Customer | customer@example.com | password |

## Quick Test

```bash
# Run all tests
php artisan test


```

**Status**: ✅ 117 tests passing


## Postman Collection

Import `postman_collection.json` for quick API testing.

Thanks 
By : Abderlrhman Mohamed Ali 
