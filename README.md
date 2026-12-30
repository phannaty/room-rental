# Serei Rooms

Room rental management for landlords in Cambodia. One system serves many landlord businesses, and each sees only its own data.

Built with Laravel 13, Vue 3, Inertia 3 and Tailwind 4.

**Live site:** https://stay.serei.me

## Screenshots

All names, phone numbers and amounts here are demo data.

**Home:** rooms rented, money owed and received, what to do now, and the last 6 months.

![Home page with cards, to-do list and money chart](docs/screenshots/home.png)

**Rooms in a building:** dark is rented, white is vacant, orange is in repair.

![Rooms in a building, by floor](docs/screenshots/building.png)

**Invoice:** rent, electricity and water, in dollars and riel.

![A paid invoice with its payment](docs/screenshots/invoice.png)

**Unpaid invoices:** who still has to pay, and how much.

![List of unpaid invoices](docs/screenshots/debts.png)

**Lease:** people in the room, deposit, meters and rent history.

![Lease page](docs/screenshots/lease.png)

**On a phone:** reading meters, and the home page in Khmer.

<p>
  <img src="docs/screenshots/phone-meters.png" alt="Reading meters on a phone" width="300">
  <img src="docs/screenshots/phone-khmer.png" alt="Home page in Khmer on a phone" width="300">
</p>

## Run it

You need PHP 8.4.1 or newer, Composer 2, and Node 22.12 or newer.

First time only:

```bash
composer run setup
```

Every time:

```bash
composer run dev
```

Open http://localhost:8000 and log in with a demo account. These accounts exist only on your own computer, never on the live site.

| Phone | Role |
| --- | --- |
| 012 000 001 | Owner of two businesses |
| 012 000 002 | Manager |
| 012 000 003 | Caretaker of one building |

To clear everything and load the demo data again: `php artisan migrate:fresh --seed`

## Test it

```bash
php artisan test
```

GitHub also runs the tests on SQLite and PostgreSQL after every push, and checks the style, the build and security warnings.

## What works (step 1)

- Register and log in by phone number, in Khmer or English
- One login can belong to several businesses
- Owner, manager and caretaker roles; caretakers see only their buildings
- Buildings, and rooms added in one step (101 to 110)
- Every business has no room limit for its first 3 months. After that, the plan decides (free: 10 rooms): rooms they have stay, but they cannot add more. Each person can own one free business; after an admin moves it to a bigger plan, they can open another
- Activity log of who changed what

## What works (step 2)

- Renters with search. ID numbers are encrypted
- Leases: draft, active, ended. A room has at most one active lease, and the database enforces it
- Occupied or vacant is worked out from active leases
- Roommates on one lease, with move-in, move-out and reported dates
- Rent history. The rent of a locked special lease cannot go up, for anyone
- Monthly charges per room, person or vehicle
- Deposits: received, deducted, refunded. Wrong entries are voided with a reason, never deleted
- Money paid in advance stays on the lease and pays the next invoices by itself, the oldest first. What is left is refunded when the lease ends
- Expenses for a building or the whole business, in dollars or riel, with a private receipt photo. Wrong ones are voided with a reason
- Monthly report: billed, received, expenses, profit, still owed and empty rooms, for all buildings or one, with an Excel file. The server needs the PHP extension `zip`
- The home page lists ended leases whose deposit is still held
- Private ID photos and contract files. Every opening is in the activity log
- Signed agreements are added on the lease and also listed on the renter. An active lease without one shows a reminder. Only the owner can delete them
- Adding a renter with a phone number that is already in the list asks if it is the same person, so nobody is saved twice
- An owner can merge a renter who was saved twice: leases, stays and ID photos move to one renter, and the duplicate is deleted
- `php artisan backup:alert` sends a Telegram message when the server's nightly backup failed
- Caretakers see running leases in their buildings, without deposits, ID details or files

## What works (step 3)

- Each building has its own electricity price (per kWh) and water price (per m³), in riel or dollars
- If renters pay EDC or the water company directly, the building form asks this. Then there is no meter to read and no line on the invoice
- In a mixed building, the page "Rooms that pay directly" marks the rooms that pay EDC or the water company themselves, for each meter and from a date
- A new meter price starts on a date. Each month uses the price of its last day
- Move-in day: read both meters and count the vehicles, then the lease starts
- Read all meters of a building on one screen. Caretakers can do this too
- Invoices for months that are over. A month runs from the building's billing day to the day before the next one
- Part of a month is charged by the day. The last invoice is made after the lease ends
- Lines keep their own currency; the total is shown in dollars and in riel, with the exchange rate saved on the invoice
- A wrong invoice or reading is voided, then made again. Billed days cannot change behind an invoice

## What works (step 4)

- Record payments in cash, by KHQR or bank transfer, or from the deposit. Part payments and mixed dollars and riel are fine
- KHQR is confirmed by hand: staff check the bank app, tick a box and enter the transaction number. A number used before gives a warning
- The owner adds KHQR pictures in Settings. Unpaid invoices show them, on screen and on paper
- Wrong payments are voided with a reason. If the money came from the deposit, it goes back
- Invoices show paid, partly paid, not paid or overdue. The home page and one list show what renters still owe
- Send an invoice and the KHQR pictures to the renter on Telegram
- Download an invoice as an image or a PDF, with the KHQR pictures while it is not paid, and send it any way you like
- Remind renters of unpaid invoices on Telegram: 1 day before the due date, then 3 and 10 days after. Off until the owner turns it on in Settings
- Tell owners and managers at 8:00 on Telegram what to do: meters to read, rooms to bill, late invoices. Only on days that matter, and each person can turn it off on the Profile page

### Set up Telegram

1. Open @BotFather in Telegram, send `/newbot`, and copy the token. Keep it secret.
2. In `.env`, fill in `TELEGRAM_BOT_TOKEN` and `TELEGRAM_BOT_USERNAME` (without @). Until then, Telegram is hidden in the app.
3. On your own computer, run `php artisan telegram:poll` while a renter connects.
4. On a live server, also set `TELEGRAM_WEBHOOK_SECRET` and an https `APP_URL`, then run `php artisan telegram:webhook` once. After this, `telegram:poll` no longer works for that bot, so use a second bot for testing.
5. For reminders, add one cron line on the live server: `* * * * * cd /path/to/app && php artisan schedule:run >> /dev/null 2>&1`. They go out at 9:00 in Phnom Penh. To send today's by hand, run `php artisan invoices:remind`; it never sends one twice. The same cron line sends the morning message to owners and managers at 8:00 (`php artisan landlords:morning`). It contains a link to `APP_URL`.

Then open a renter, press "Make a link" and give the link to that renter only.

## Forgot password

Each person connects their own Telegram on the Profile page, with their current password. The home page reminds them until they do. If they forget the password, the login page sends a 6-number code to that Telegram. The page gives the same answer for every phone number, so it does not show who has a login. Admins cannot use it: their Telegram is already their second login step.

## Admin: manage all landlords

An admin runs the whole service. They see each business, its owner and its size, and can change its plan, suspend it or reopen it. To help a landlord, press "Open this business": the admin then works in the normal pages with all the rights of an owner, including private files and money, until they press "Stop helping". The landlord sees every opening and change in the activity log, with the admin's name.

There is no page to make an admin. Use the command on the server:

```bash
php artisan user:admin "012 345 678" --name="Your name"
php artisan user:admin "012 345 678" --remove
```

A new admin gets a temporary password and must change it at the first login.

Admin pages also need a 6-number code, sent to the admin's Telegram in each new session. The command prints a link that connects their Telegram. For a new phone or a lost Telegram, make a new link:

```bash
php artisan user:admin "012 345 678" --telegram
```

If Telegram is down or the bot is not set up, admin pages stay closed. Landlords are not affected.

## Rules for new code

- **Words:** an *account* is the landlord's business, a *renter* is the person renting. Do not use "tenant".
- **New business table:** add `account_id`, `unique(['account_id', 'id'])`, and link to other tables with the pair `(account_id, other_id)`. See `create_property_tables`.
- **New business model:** use the `BelongsToAccount`, `HasPublicId` and `Auditable` traits.
- **Jobs and commands:** wrap the work in `app(CurrentAccount::class)->run($account, fn () => ...)`. Queries without an account throw an error on purpose.
- **Avoid `DB::table()` for business data.** It skips the account filter.
- **Money:** a whole number plus a currency (riel, or US cents). Use the `Money` class.
- **Text:** add each word to both `resources/js/lang/en.json` and `km.json`.
- **Every new page:** add a test to `AccountIsolationTest` that tries to open another landlord's record.

## Before real customers use it

- Have a native speaker check the Khmer text.
- Use PostgreSQL. Step 1 was tested on SQLite and PostgreSQL, steps 2 to 4 only on SQLite so far. MySQL will not work: it has no partial unique indexes.
- Back up `APP_KEY`. Without it, renters' ID numbers cannot be read again.
- Back up `storage/app/private` too. It holds ID photos, contracts and KHQR pictures.
- Set PHP `upload_max_filesize` to 5M or more. The default 2M refuses larger PDF files. Photos are made smaller before sending.
- Phone numbers are not verified yet. For someone without Telegram, or an admin, reset the password on the server: `php artisan user:reset-password "012 345 678"`
- Commit `composer.lock` after the first install.

## Next steps

Nothing is planned yet. Ideas: automatic KHQR confirmation, phone verification, reports
# room-rental
