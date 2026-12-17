# Timo Bot PHP Admin Panel (`/timo-admin`)

A self-contained, zero-dependency **PHP 8.1+ & MySQL** admin panel designed to run cleanly inside any subdirectory of a WordPress or shared hosting account (cPanel / DirectAdmin), e.g.:

`https://yourdomain.com/timo-admin/`

## Requirements

- PHP **8.1+** with extensions: `pdo_mysql`, `curl`, `json`, `mbstring`, `openssl`
- MySQL **5.7+** or **8.0+** / MariaDB **10.3+**
- Existing **Supabase** project with `public.users` and `public.auto_replies` tables
- Telegram Bot Token from `@BotFather`

## Shared Hosting Installation (cPanel / DirectAdmin)

1. Upload the `timo-admin` folder into your WordPress site root (`public_html/timo-admin/`).
2. In cPanel/DirectAdmin, create a MySQL database and MySQL user, and grant **All Privileges** to that user on the database.
3. Visit `https://yourdomain.com/timo-admin/` in your browser — you will be automatically guided to `install.php`.
4. Enter:
   - Your MySQL database host (`localhost`), database name, username, and password
   - Your **Supabase URL** and **Supabase Service Role / Secret Key**
   - Your **Telegram Bot Token**, Video Channel (`@timovid`), Video Message ID (`2`), and Results Channel Link
   - Your first Superadmin panel username & strong password
5. Submit the installer. It creates the MySQL tables automatically, tests Supabase & Telegram connections, writes `config.php` (`0600`), and permanently locks `install.php` once an admin exists.
6. Sign in at `https://yourdomain.com/timo-admin/login.php`.

## WordPress Subdirectory Notes

- All routes, redirects, cookies, CSS/JS assets, and forms compute their base path dynamically from the current subdirectory—no hardcoded `/` root paths.
- `.htaccess` blocks direct HTTP access to `config.php`, `sql/`, `includes/`, `views/`, and `storage/`.
- Ensure `public.users` and `public.auto_replies` exist in Supabase (`supabase/schema.sql`).
