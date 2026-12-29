# MakerTracker

Inventory management for a makerspace: tools, supplies, where they are and what they are used for.

**Working now:** tools and supplies with their purchases, stock counts per location, orders and order lists, spools of filament, the places they are kept with a map of the wall,
projects with their labor and printer hours, customers, estimates, invoices and payments, logins, accounts and site settings. The rest of the inventory is being built. The
[milestones](https://github.com/petersont4/MakerTracker/milestones) show what is planned.

Built with [Laravel](https://laravel.com/docs) and
[Filament](https://filamentphp.com/docs).

## Run it on a server

You need git and Docker with the Compose plugin, version 2.20 or newer.

```sh
git clone https://github.com/petersont4/MakerTracker.git
cd MakerTracker
cp docker/env.example .env
```

Edit `.env` and fill in `APP_KEY`, `APP_URL`, `APP_TIMEZONE` and `DB_PASSWORD`.
The file explains each one. Then start it and create your first account:

```sh
docker compose up -d --build
docker compose exec app php artisan app:create-account
```

Open the address you set as `APP_URL`. To update later, run `git pull` and
`docker compose up -d --build`. Database changes are applied on start.

The app itself serves plain HTTP. To reach it from the internet, put a reverse proxy that
handles HTTPS in front of it, and set `TRUSTED_PROXIES`.

The database lives in the `db-data` Docker volume. To back it up:

```sh
docker compose exec db sh -c 'MYSQL_PWD="$MYSQL_PASSWORD" mysqldump --no-tablespaces -u "$MYSQL_USER" "$MYSQL_DATABASE"' > backup.sql
```

Photos and the logo are in the `uploads` volume. To back them up:

```sh
docker compose exec app tar -C storage/app -cz private > photos.tar.gz
```

## Locations

Every tool and supply can have one or more locations, and locations are inside each other. They are all in the
database, so they are added and changed under **Settings > Locations**, without touching the code.

| Location | Inside it | Position |
| --- | --- | --- |
| Wall board | Drawers, and hooks or holders | On the **Location map** |
| Drawer | Compartments, if it is divided | Row and column of its top left corner on the board, and its size |
| Shelving | Shelves, and bins on those | By name: Shelving 1 > Shelf 2 > Cables |
| Filament row | Sections, the spaces between the brackets | By name: Filament Row 1 > Section 2 |

Rows and columns are counted from the top left, in the holes of the board. On Multiboard those are
25 mm apart.

## Stock

Supplies that are counted in pieces are counted per location. A purchase goes into stock by itself. The
**Stock** tab of a supply has the other ways to change it:

- **Use** takes some out for a project.
- **Count** saves how much there really is. Less than recorded is Shrink. More comes from the stock without a
  location first, and the rest is added as found, at no cost.
- **Shrink** takes some out without a project, at the cost of the most expensive purchase that has some left.
- **Move** brings some to another location.

The **Stock history** tab shows every change, and can undo them. In the code, a stock count is never saved as
such: it is what all rows in `stock_changes` add up to, so make changes with the methods in
`app/Models/Concerns/HasStock.php`.

## Rolls and bottles

What is measured by weight, length or volume, such as wire and resin, is never divided over locations. Each roll
or bottle has its own number, amount left and location. They are on a tab on the page of the supply, named after
its package type, with **Use** (for a project), **Count** and **Move**. Something bought loose, such as 12 ft of wire, is one roll.
The location of the supply itself is only where new ones go.
In the code, each one is a `Spool`, and `app/Models/Concerns/HasSpools.php` has the methods to change them.

## Filament

Filament works the same way, with a few extras. Each spool of it is on the **Filament** page. **Add spools** records a purchase, and makes a spool for each one that was bought.

- **Log print** takes the grams of a print off a spool, for a project. A test or failed print without one is **Shrink**.
- **Weigh** asks what the scale shows and subtracts the empty spool. Less than recorded is Shrink, and more is
  added as found, at no cost.
- **Move** changes the location of a spool, and **Mark as empty** saves what was still recorded as Shrink.

What goes off a spool costs as much per gram as the most expensive spool of the same filament that has some
left, whichever spool was used.

What empty spools weigh is under **Settings > Filament brands**. A brand can have several, such as plastic and
cardboard. In the code, a filament is a `Supply` with a brand, a material and a color, so it has purchases and
a minimum stock like any other. Its stock only changes with the methods in `app/Models/Concerns/HasSpools.php`.

## Orders

An order holds what was ordered, where, and what shipping and tax cost. Its items are **On order** until they are
received or canceled, and don't count as stock before that.

- **Receive** turns items into purchases, in the location that is chosen for each. Part of an order can be received,
  and one item can be split over several locations.
- Shipping and tax are spread over all items by price, so a purchase has the cost that was really paid. When the
  order changes later, its purchases change along with it.
- **Cancel** is for what never arrives, or arrived broken.
- To take back something that was received, delete its purchase on the page of the tool or supply. It is then on
  order again.

## Order lists

**Order lists** has everything that has to be ordered. Checked lines become one order, and the same supply on several
lists becomes one item on it.

- **General** has the supplies that are below their minimum stock.
- Each project has a list of what it needs and isn't in stock. **Needed** on the page of a project is where that is added.

What a project needs is set aside from stock as far as there is enough, and the rest is on its list until it is ordered.
When it arrives, it is set aside for the project. It counts as used once it is added to the supplies of the project.
Something set aside can be used for another project after checking **Use anyway**. It then goes back on the order list of
the first one. When stock is short, the project that asked last misses out first, and new stock goes to the one that asked
first. Nothing is set aside for a complete project.

In the code, `NeededSupply` has these amounts, and `app/Models/Concerns/HasSetAside.php` divides the stock after every change.

## Projects

A project has a status, and is for a customer or for yourself. The statuses are managed under
**Settings > Project statuses**. "Complete" always stays, and others can count as complete
too, which is how the app knows that a project is finished.

What a project uses is on its page, along with its cost:

- **Add supply** takes it out of stock right away. It costs as much as the most expensive purchase that has some
  left, unless another purchase is chosen under **Cost**.
- Something can be edited or removed later, and the difference goes back into stock. A spool, roll or bottle that was
  weighed or counted since then is an exception, because that already says how much was really left.
- **Add tools** keeps track of which tools were used. They don't add to the cost.
- **Add labor** adds the time that was worked. It costs the labor rate of the project, which starts as the one under
  **Settings > Site settings**. A new rate there is only for new projects.
- **Add printer hours** adds how long a printer ran. A printer is a tool with **Printer** turned on, and it has its
  own rate. Older prints keep the rate they were saved with. The page of the printer has its total hours.

What has no known cost or rate counts as nothing, and is marked as unknown. Once a project is complete, its supplies,
tools, hours and labor rate can't change until it gets another status.

## Estimates, invoices and payments

**Estimate** on the page of a project shows what its customer will pay, and saves it as a PDF. It is worked out each
time, from:

- The supplies that were used and the ones under **Needed**, one line for each, with the markup of the project added.
  The markup starts as the one under **Settings > Site settings**, and the customer never sees it.
- The hours that were logged. When more are entered under **Expected hours**, those count instead.
- **Other charges**, such as shipping. A discount is one with an amount below 0.

**Create invoice** works once the project is complete and has a customer. The invoice has only what was really used.
Its lines and prices never change. To correct one, delete it, change the project and create a new one, which gets a new
number. Until it is deleted, the project stays complete. The names and addresses at the top are the current ones.

**Payments** belong to the project, so a deposit can be added before there is an invoice. How customers can pay is
under **Settings > Payment methods**. The top of the PDF, with a logo, is under **Settings > Site settings**.

In the code, `app/Support/ProjectPrice.php` works out the lines, `Invoice::createFor` keeps a copy of them, and
`app/Support/Pdf.php` makes the PDF from `resources/views/documents`.

## Claude

The Claude app on a computer can look things up in MakerTracker, and add or change them. Turn it on under
**Settings > Claude**, which has the steps. It installs an extension in the Claude app, because that app only connects
to addresses on the internet by itself. Everyone has a token of their own, and what Claude saves is saved by that account.

- Claude can look up everything. It can add and change supplies, tools, locations, purchases, orders, stock, customers
  and projects. It can't delete anything, create invoices, record payments or change settings.
- It follows the same rules as the pages. An order number that was added already is refused, so a receipt isn't added twice.
- Requests from outside a private network are refused. Behind a reverse proxy, that needs `TRUSTED_PROXIES` in `.env`,
  because otherwise every request seems to come from the proxy.

Claude Code can also connect without the extension:

```sh
claude mcp add --transport http --scope user makertracker http://localhost:8080/mcp --header "Authorization: Bearer TOKEN"
```

In the code, `app/Mcp/MakerTrackerServer.php` has the list of tools and what Claude is told about them. `app/Mcp/Lookups`
only read, and `app/Mcp/Tools` add and change. They use the same methods as the pages, so stock always adds up.

## A test site with sample data

Set `APP_ENV=dev` in the `.env` of a site that is only for testing. The bottom of every page then
shows "dev", and this command empties the database and fills it with sample data:

```sh
docker compose exec app php artisan app:reset-sample-data
```

Accounts are kept. With any other `APP_ENV` the command refuses to run.

## Work on the code

You need PHP 8.3 or newer and Composer. This uses a SQLite file, so there is no
database to install.

```sh
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan app:create-account
php artisan serve
```

Run the tests with `php artisan test`, and tidy the code style with `vendor/bin/pint`.

## Where things are

| Folder | What is in it |
| --- | --- |
| `app/Models` | The data: `User` (an account), `SiteSetting`, `Tool`, `Supply`, `SupplyCategory`, `PackageType` (what a supply is bought in), `Purchase` (of a tool or a supply), `Order` and `OrderItem` (what was ordered), `StockChange` (what went in or out of stock), `Spool` (a spool, roll or bottle), `FilamentBrand`, `EmptySpool` (what a brand's spools weigh), `FilamentMaterial`, `Location` (a place things are kept), `Project`, `NeededSupply` (what a project still needs), `ProjectStatus`, `TimeEntry` (labor or printer hours), `ExpectedHours`, `ProjectCharge`, `Payment`, `PaymentMethod`, `Invoice`, `InvoiceLine` and `Customer` |
| `app/Filament` | The pages. `Pages` has single pages, `Resources` has the ones with a list and a form, and `Auth` has logging in and the profile |
| `app/Providers/Filament/AdminPanelProvider.php` | Puts the pages together: the menu, colors and login |
| `app/Filament/Purchases` | What the tool and supply pages share: the fields, list and columns for purchases |
| `app/Filament/Stock` | The Stock and Stock history tabs, and the Count, Shrink and Move buttons |
| `app/Filament/Spools` | The lists of spools, rolls and bottles, their buttons, and the fields of a filament |
| `app/Filament/Orders` | What pages share about orders: the fields of an item, the Receive and Cancel buttons, and the On order column |
| `app/Filament/Pages/OrderLists.php` | The order lists. `app/Filament/Orders/OrderList.php` works out what is on them |
| `app/Filament/Projects` | The Project field, for what something is used for |
| `app/Filament/Invoices` | The Estimate and Create invoice buttons, and the fields of a payment |
| `app/Filament/ReusableTextSelect.php` | A dropdown of texts used before, such as stores, with a button to add one |
| `app/Filament/Locations` | What the tool and supply pages share: the Locations field, with its map |
| `app/Filament/PhotoField.php` | The field to upload photos with |
| `app/Mcp` | What Claude can look up, add and change. `resources/claude-extension` is what gets installed in the Claude app |
| `app/Enums/Unit.php` | What supplies can be counted in |
| `app/Enums/ColorScheme.php` | The colors to choose from. `resources/views/theme.blade.php` has the styles that go with them |
| `app/Enums/LocationType.php` | The types of places, and which goes inside which |
| `app/Console/Commands` | Commands to run on the server |
| `app/Support` | Small helpers, such as telling a test site from the real one, and working out prices and PDFs |
| `database/migrations` | The database tables |
| `database/factories` | Make made-up records, for the tests and the sample data |
| `database/seeders` | The sample data |
| `tests` | The tests |

Each new feature adds a factory for its records, and adds them to `SampleDataSeeder`.

## Version numbers

The version is at the bottom of every page once you are logged in. It has three numbers, such as 0.2.1:

- A new feature raises the middle number and sets the last one to 0.
- A fix raises the last number.
- The first number stays 0 until the app is ready for everyday use, which becomes 1.0.0.

The number is kept in `config/app.php`. Every pull request that changes the software raises it, as
the last step before merging. When a new number reaches `main`, GitHub creates a
[release](https://github.com/petersont4/MakerTracker/releases) with a list of the pull requests in it.
