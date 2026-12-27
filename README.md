# Questionnaire

A Symfony web application for creating and managing questionnaires. Organizers can
create questionnaires with steps and questions, publish them for people to browse,
and collect responses from participants.

## Technology

- PHP 8.4.29
- Symfony 7.4 LTS
- Doctrine ORM and Doctrine Migrations
- MySQL-compatible database (the migrations use MySQL syntax)
- Twig templates

## Requirements

- PHP and the extensions required by Composer
- PHP GD with FreeType support (used to generate CAPTCHA images)
- Composer
- MySQL or MariaDB

## Local setup

1. Create a `.env.local` file in the project root. This file is ignored by Git.
   Set the application secret and a database connection string for your local
   database:

   ```dotenv
   APP_ENV=dev
   APP_SECRET=replace-with-a-random-secret
   DATABASE_URL="mysql://db_user:db_password@127.0.0.1:3306/questionnaire?serverVersion=8.0.32&charset=utf8mb4"
   ```

   Replace the database credentials and `serverVersion` with values for your
   local MySQL or MariaDB server. URL-encode special characters in the database
   credentials. You can generate a secret with:

   ```sh
   php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
   ```

2. Install PHP dependencies:

   ```sh
   composer install
   ```

3. Create the `questionnaire` database (or create a database matching the name
   in `DATABASE_URL`), then apply the migrations:

   ```sh
   php bin/console doctrine:migrations:migrate
   ```

4. Start the PHP development server:

   ```sh
   php -S 127.0.0.1:8000 -t public public/index.php
   ```

   Open <http://127.0.0.1:8000> in your browser.

## Docker / database memory

The `database` service in `docker-compose.yml` uses `mysql:8.4`. Without tuning it
reserves roughly 430 MiB (mostly `performance_schema` and InnoDB's default
128 MiB buffer pool + 64 MiB log buffer). `docker/mysql/zz-minimal.cnf` is mounted
read-only into `/etc/mysql/conf.d/` and lowers those defaults, bringing steady-state
usage down to about 100 MiB. `MALLOC_ARENA_MAX=2` keeps glibc from creating one malloc
arena per CPU core, and `mem_limit: 160M` caps the container as a safety net.
Raise these values if the workload grows.

## Inactive account cleanup

The `users` table tracks `created_at`, `updated_at` and `last_login_at`. The
janitor command removes accounts whose latest login (or creation date, if the
account has never been used for a login) is older than the threshold, together
with their questionnaires, steps, questions, suggestions, answers, participant
records, sessions and log entries via `UserDeletionService`:

```sh
php bin/console app:users:delete-inactive --dry-run
php bin/console app:users:delete-inactive
php bin/console app:users:delete-inactive --days=180
```

By default the threshold is 90 days. Admin accounts and accounts with no
timestamps (e.g. imported before this feature) are skipped so they can be
reviewed manually. If statutory retention obligations apply to particular
records, handle those accounts separately instead of running the janitor on
them.

Schedule it daily with cron, for example:

```cron
15 3 * * * cd /var/www/html/questionnaire && php bin/console app:users:delete-inactive --no-interaction >> /var/log/questionnaire-janitor.log 2>&1
```

## Tests

Run the PHPUnit test suite with:

```sh
vendor/bin/phpunit
```

## Project layout

- `src/Controller/` — page, user, questionnaire, step, question, and response controllers
- `src/Entity/` — Doctrine entities
- `templates/` — Twig views
- `migrations/` — database schema migrations
- `config/` — Symfony and Doctrine configuration
- `public/` — web document root and static assets
