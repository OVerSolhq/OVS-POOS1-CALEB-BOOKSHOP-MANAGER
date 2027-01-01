# O'VerSol Bookshop

The shop's back office: catalogue, stock ledger and a shared sales engine.

**Laravel 13 · Livewire 4 · Flux UI · Tailwind CSS v4 · PostgreSQL**

---

## 1. What you need before you start

| Tool | Version | Notes |
| --- | --- | --- |
| PHP | 8.3 or newer | 8.5 is what this was built and tested on |
| Composer | 2.x | |
| Node.js | 20 or newer (22 tested) | only needed to build the front-end assets |
| PostgreSQL | 14 or newer (18 tested) | the app's database |
| Git | any recent version | |

PHP extensions the app needs: `pdo_pgsql`, `pdo_sqlite`, `mbstring`, `openssl`,
`tokenizer`, `xml`, `ctype`, `json`, `bcmath`, `curl`, `fileinfo`.

Two ways to get the stack quickly:

- **Laravel Herd** — one install gives you PHP, Composer, Node and a local
  PostgreSQL. Drop the project in your Herd folder and it is served at
  `http://<project>.test`.
- **Docker + Sail** — Sail is a dev dependency, but the project has no
  compose file yet. Run `php artisan sail:install --with=pgsql` once to
  create it, then `php artisan sail up`.

Either way you still need the steps below.

---

## 2. Get the code

```bash
git clone https://github.com/OVerSolhq/OVS-POOS1-CALEB-BOOKSHOP-MANAGER.git
cd OVS-POOS1-CALEB-BOOKSHOP-MANAGER
git checkout feature/custom-rbac
git pull origin feature/custom-rbac
```

The work lives on the **`feature/custom-rbac`** branch — `main` is the older
code. If you are picking this up fresh, branch from it rather than committing
to it directly:

```bash
git checkout -b feature/your-name
```

---

## 3. Install

```bash
composer install
npm install
cp .env.example .env          # Windows: copy .env.example .env
php artisan key:generate
```

---

## 4. Point it at your database

Edit `.env`:

```dotenv
APP_URL=http://localhost:8000
APP_CURRENCY=NGN

DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=oversol_bookshop
DB_USERNAME=postgres
DB_PASSWORD=your-password
```

Then create the database itself (once):

```bash
createdb -U postgres oversol_bookshop
```

`.env.example` ships configured for SQLite so the project starts with no
setup. That is fine for a quick look, but **PostgreSQL is what the locking
and ledger behaviour is verified against**, so use it for real work.

---

## 5. Build the database

```bash
php artisan migrate
php artisan db:seed
```

`db:seed` creates the three roles (`manager`, `staff`, `technical_admin`),
the 23 permissions across 6 modules, a small demonstration catalogue
(6 categories, 10 products, 9 prices), opening stock and three sales. It
also creates a throwaway `test@example.com` account (password `password`).
It holds no role, so the app is empty for it — ignore it.

Each part is its own seeder, so you can run them one at a time:

```bash
php artisan db:seed --class=RBACSeeder       # roles and permissions
php artisan db:seed --class=CatalogueSeeder  # 6 categories, 10 products, 9 prices
php artisan db:seed --class=InventorySeeder  # opening stock, 111 copies
php artisan db:seed --class=SaleSeeder       # three sales
```

All four are safe to run twice — they never duplicate anything.

> **Coming from an older checkout?** The schema no longer has branches or
> holds, so an existing database has to be rebuilt rather than migrated:
>
> ```bash
> php artisan migrate:fresh --seed
> ```

---

## 6. Make yourself an account

Nobody can sign in until a manager exists, and the app requires a verified
email before it will let you past the dashboard. One command does both:

```bash
php artisan manager:create you@example.com --name="Your Name"
```

It prints the email and a generated password — **copy it, it is not shown
again**. To choose your own password, add `--password="..."`. Running the
command against an address that already exists resets its password and gives
it the manager role rather than creating a second account.

From then on, add staff accounts from **Staff Accounts** in the sidebar.

---

## 7. Run it

```bash
php artisan dev
```

That starts three things at once — the app on <http://localhost:8000>, the
queue worker and the Vite dev server (hot reload for CSS and JS).

Prefer to run them yourself? Two terminals:

```bash
php artisan serve      # terminal 1
npm run dev            # terminal 2
```

For a production-style check, build the assets once and serve them:

```bash
npm run build
php artisan serve
```

---

## 8. Check your work before you push

```bash
composer test
```

That runs the style check, the static analysis and the test suite. The tree
should come back with **149 passing tests, 922 assertions, 2 skipped**, and
no errors from Pint or PHPStan.

Run them one at a time while you work:

```bash
vendor/bin/pint                                     # fix the style
vendor/bin/pint --test                              # check the style
vendor/bin/phpstan analyse --no-progress --memory-limit=1G
php artisan test
```

On Windows use `vendor\bin\pint` and `vendor\bin\phpstan`.

The test suite runs against an in-memory SQLite database, so `php artisan test`
needs no PostgreSQL of your own — only the PostgreSQL race tests below do.

> **If PHPStan crashes or hangs under Herd**, run it serially instead:
> `vendor/bin/phpstan analyse --no-progress --debug --memory-limit=1G`
> (`vendor\bin\phpstan ...` on Windows)

### The PostgreSQL race tests

These prove the row locks work for real, using two live connections. They are
opt-in because they write to the database in `.env` (and clean up after
themselves), and they must be run on their own — never as part of the suite:

```bash
CONCURRENCY_TESTS=1 php artisan test tests/Feature/Integrity/PostgresConcurrencyTest.php
```

```powershell
$env:CONCURRENCY_TESTS='1'; php artisan test tests/Feature/Integrity/PostgresConcurrencyTest.php
```

---

## 9. How the code is laid out

```
app/
  Console/Commands/      CreateManager
  Livewire/              Catalogue/, Inventory/, Sales/, Dashboard.php
  Models/                Category, Product, ProductPrice, StockLevel,
                         StockMovement, Sale, SaleItem
  Policies/              one policy per model
  Services/              CatalogueService, InventoryService, SalesService,
                         AuditLogger, UserManagementService
  Support/Money.php      money as integer minor units
resources/views/
  livewire/              one Blade file per screen
  layouts/app/           the shell: sidebar, header
database/
  migrations/            the schema
  seeders/               RBAC, Catalogue, Inventory, Sale
tests/
  Unit/                  MoneyTest
  Feature/               Catalogue/, Inventory/, Sales/, Integrity/
  Concerns/              CreatesActors (makes a user holding exact permissions)
```

Screens live at `/catalogue/products`, `/catalogue/categories`,
`/inventory/stock`, `/inventory/movements` and `/sales`.

---

## 10. The rules of this codebase

Read this before you change anything — the tests will hold you to it.

1. **The ledger is the truth.** `stock_movements` is append-only and
   `stock_levels` is a materialised balance. Every quantity change writes a
   movement, and `Σ movements = balance` must always hold — the tests assert
   it. Movements are immutable: the model throws if you try to update or
   delete one. Do not "fix" a count by editing history; write an adjustment.

   **One store, one balance.** The shop has a single store, so a product has
   a single balance — there is no branch and no location column anywhere.
   The ledger still carries two dimensions: `on_hand` (what is physically on
   the shelf) and `reserved` (what is set aside), and every movement records
   both the change and the balance after it. `reserved` stays at zero until
   the order desk arrives; the split is already in place for it.

2. **Money is integer minor units** (kobo for NGN). Never floats, never
   decimals in the database. Use `App\Support\Money` to parse and format.

3. **Locks are taken in one order.** Stock rows are locked ascending by
   product id inside the transaction, so two sales running at once can never
   deadlock each other. Keep it that way if you add a lock.

4. **Sales take an idempotency key.** A repeated request must never book the
   same sale twice.

5. **Permissions come from the database**, not from `if ($user->isAdmin())`.
   Guard a screen with `@can('create', App\Models\Sale::class)` and a route
   with `->middleware('can:viewAny,App\Models\Sale')`. Add new permissions to
   `RBACSeeder` and give them to the right roles.

6. **Use Flux components** (`flux:button`, `flux:card`, `flux:modal`, …).
   Do not hand-roll something the library already provides.

7. **Tailwind v4** — the theme lives in the `@theme` block in
   `resources/css/app.css`. There is no `tailwind.config.js`. **After adding
   new classes to a Blade file, run `npm run build`**, otherwise the styles
   will not be there.

8. **Livewire 4 view naming.** `App\Livewire\Sales\Index` renders
   `resources/views/livewire/sales.blade.php` — the `Index` segment is
   dropped. A class named `App\Livewire\Inventory\Stock` renders
   `resources/views/livewire/inventory/stock.blade.php`.

9. **One store.** The shop has a single store and there is no branch
   concept anywhere in the code or the schema. Stock, movements and sales
   belong to the shop itself.

---

## 11. If something goes wrong

| Symptom | What it usually means |
| --- | --- |
| `File does not exist at path .../livewire/x.blade.php` | The Blade file is not where Livewire 4 expects it. Check rule 8. |
| New classes have no effect | `npm run build` — the bundle is stale. |
| "Only N copies are available" | The count really is that low. Check the Stock ledger screen; do not work around it. |
| `403` inside a Livewire action | The actor is missing the permission. The error surfaces confusingly as "Invalid Livewire snapshot structure". |
| Cannot sign in | The account needs a role and a verified email. Use `manager:create`. |
| Stale config, routes or views | `php artisan optimize:clear` |
| PHPStan crashes under Herd | Run it serially with `--debug` (see section 8). |

---

## 12. Where to ask

Ask in the project channel rather than opening an issue for a question. If
you find a bug, please say what you expected, what happened, and how to
reproduce it — the ledger and audit trail are usually enough to work it out
from the steps.