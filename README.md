# GOQII – Task Management API (Assignment Submission)

This repository contains my solution to the GOQII backend assignment: a **task management REST API** with user registration and login, JWT authentication, role-based access (admin / user) and full CRUD for tasks.

Every endpoint returns JSON in the same shape, starting with `success`, `statusCode` and `message`. Validation errors, authentication failures and uncaught exceptions use the same shape.

---

## What you need

I built the assignment on **CakePHP 5.4** (PHP >= 8.2; developed and tested on **PHP 8.3 + MySQL** using **Laragon** on Windows).

## Features Implemented

- **User registration and login**, with passwords hashed using `password_hash`.
- **JWT access tokens**, plus a **30-day refresh token**:
  - Each user has one refresh token, stored on their `users` row as a SHA-256 hash (`refresh_token`, `refresh_token_expires`). Logging in again replaces it, which ends the previous session.
  - When the access token expires, call `POST /api/users/refresh` with the expired access token and the refresh token. Each refresh token can be used once and is replaced by a new one.
  - If the refresh token is missing, expired or wrong (including an already-used one), the stored token is cleared and the user is logged out.
- **Logout** clears the stored refresh token. Access tokens issued with it stop working immediately.
- **Roles:** `admin` and `user`.
  - An admin can access everything.
  - A regular user can only see and change the tasks they own.
- **Tasks CRUD**, plus a dedicated status update endpoint.
  - `status`: `todo` | `in-progress` | `done`
  - `priority`: `low` | `medium` | `high` | `urgent`
  - `due_date` is accepted and returned in **`DD-MM-YYYY`** format.
- **Admin-only user search** (`GET /api/users?search=`), used to pick the owner of a task.

---

## Environment Variables

Create a config/.env file in the project root. Plz check the config/.env.example

```env
export APP_NAME=GOQII
export APP_ENV=development
export DEBUG=true

export DB_HOST=localhost
export DB_PORT=3306
export DB_NAME=goqii
export DB_USER=root
export DB_PASSWORD=
export JWT_SECRET=
```
---

## Local Setup

1. **Clone the repository**

   ```bash
   git clone <repository-url> goqii
   cd goqii
   ```

2. **Install dependencies**

   ```bash
   composer install
   ```

3. **Create the database**

   ```sql
   CREATE DATABASE goqii CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```

4. **Configure the database connection** if your MySQL credentials are different from `root` with no password. Either set the environment variables listed above or edit the `Datasources.default` section of `config/app_local.php`.

5. **Run the migrations.** This creates all the tables and seeds the roles and the demo users.

   ```bash
   bin/cake migrations migrate
   ```

   On Windows, use `bin\cake migrations migrate`.

6. **Start the application**

   - **Laragon:** put the project in `C:\laragon\www\goqii` and open `http://goqii.test`. The API is available at `http://goqii.test/api/...`.
   - **Built-in server:**

     ```bash
     bin/cake server -p 8765
     ```

     The API is then available at `http://localhost:8765/api/...`.

7. **Check that it works** by logging in with the seeded admin account:

   ```bash
   curl -X POST http://localhost:8765/api/users/login \
        -H "Content-Type: application/json" \
        -d '{"email":"admin@example.com","password":"Admin@123"}'
   ```

   The response contains `data.token` (send it as `Authorization: Bearer <token>`) and `data.refresh_token`.

### Demo Accounts (seeded by migration)

| Role | Email | Password |
|---|---|---|
| Admin | `admin@example.com` | `Admin@123` |
| User | `user@example.com` | `User@123` |

---

Useful commands:

```bash
bin/cake migrations migrate     # run all pending migrations
bin/cake migrations status      # see which migrations have been applied
bin/cake migrations rollback    # roll back the last migration
```

---

## API Endpoints

Base URL: `/api`. Every route except register and login needs the header `Authorization: Bearer <token>`. For refresh, the token may be expired.

| Method | Endpoint | Access | Description |
|---|---|---|---|
| POST | `/api/users/register` | Public | Register a user (`firstname`, `lastname`, `email`, `password`) |
| POST | `/api/users/login` | Public | Log in and get an access token and a refresh token |
| POST | `/api/users/refresh` | Public | Send the (possibly expired) access token as `Authorization: Bearer <token>` and `refresh_token` in the body; returns a new pair of tokens, or logs the user out if the refresh token is invalid |
| GET | `/api/users/me` | Admin, User | Get the logged-in user's profile |
| POST | `/api/users/logout` | Admin, User | Clear the user's refresh token, which ends the session |
| GET | `/api/users?search=` | Admin | Search users (at most 50 results) |
| GET | `/api/tasks` | Admin, User | List tasks. Admins see all tasks; users see only their own. |
| POST | `/api/tasks` | Admin, User | Create a task |
| GET | `/api/tasks/{id}` | Admin, Owner | View a task |
| PUT / PATCH | `/api/tasks/{id}` | Admin, Owner | Update a task |
| DELETE | `/api/tasks/{id}` | Admin, Owner | Delete a task |
| PATCH | `/api/tasks/{id}/status` | Admin, Owner | Update only the task's `status` |

Example task payload:

```json
{
  "title": "Prepare weekly report",
  "description": "Collect metrics and share with the team",
  "status": "todo",
  "priority": "high",
  "due_date": "20-12-2026"
}
```

Response format:

```json
{
  "success": true,
  "statusCode": 200,
  "message": "Login successful",
  "data": { "...": "..." }
}
```

---

## TASK 3
```
CREATE TABLE users (
    id INT PRIMARY KEY AUTO_INCREMENT,
    firstname VARCHAR(255) NOT NULL,
    lastname VARCHAR(255) NOT NULL,
    email VARCHAR(255) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    refresh_token VARCHAR(100) NULL,
    refresh_token_expires DATETIME DEFAULT CURRENT_TIMESTAMP,
    created DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

CREATE TABLE roles (
    id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(255) NOT NULL,
    slug VARCHAR(255) NOT NULL,
    description VARCHAR(255) NOT NULL,
    created DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

CREATE TABLE tasks (
    id INT PRIMARY KEY AUTO_INCREMENT,
    title VARCHAR(255) NOT NULL,
    description TEXT NULL,
    status ENUM('todo', 'in-progress', 'done') DEFAULT 'todo',
    priority ENUM('low', 'medium', 'high', 'urgent') DEFAULT 'medium',
    due_date DATE NULL,
    owner_id INT NOT NULL,
    created DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_tasks_owner FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_tasks_owner (owner_id),
    INDEX idx_tasks_owner_status (owner_id, status)
);

CREATE user_role (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NULL,
    role_id INT NULL.
    CONSTRAINT fk_user_id FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_role_id FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE
)
```
## Optimized Query

 1. A user's tasks by status.

 ```
 SELECT id, title, description, status, priority, due_date, created
 FROM tasks
 WHERE owner_id = 1
 AND status = 'todo'
 ORDER BY created ASC
 LIMIT 20
 ```

 2. An admin's view of all tasks with owner info.

 ```
 SELECT t.id, t.title, t.status, t.priority, t.due_date, t.created,
 u.id as owner_id, u.firstname, u.lastname, u.email
 FROM tasks t
 INNER JOIN users u ON u.id = t.owner_id
 ORDER BY T.created DESC
 LIMIT 20;
 ```

 3. Task counts per user

 ```
 SELECT u.id, u.firstname, u.lastname,
 COUNT(t.id) AS total_tasks,
 COALESCE(SUM(t.status = 'todo'), 0) AS todo_tasks,
 COALESCE(SUM(t.status = 'in-progress'),0) AS in_progress_tasks,
 COALESCE(SUM(t.status = 'done'),0) AS completed_tasks
FROM users u
LEFT JOIN tasks t
    ON t.owner_id = u.id
GROUP BY
    u.id,
    u.firstname,
    u.lastname
ORDER BY total_tasks DESC;
 ```