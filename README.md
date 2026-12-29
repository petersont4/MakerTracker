# MakerTracker

Inventory management for a makerspace: tools, supplies, where they are and what they are used for.

**Working now:** tools and supplies with their purchases, stock counts per location, orders and order lists, spools of filament, the places they are kept with a map of the wall,
projects with their labor and printer hours, customers, estimates, invoices and payments, imports from Excel, logins, accounts and site settings. The rest of the inventory is being built. The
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

Photos, files and the logo are in the `uploads` volume. To back them up:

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

## Images, files and links

Every tool and supply can have an **Image**, which is its icon in the lists. It is uploaded, or downloaded with
**Use a URL**, which keeps a copy on the server. **Purchase links** has the page of the item in each store that sells it.
The **Files and links** tab is for anything else, such as datasheets. A file can be up to 64 MB. A reverse proxy
in front of the app can have a lower limit of its own.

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

## Import

**Import** adds many things at once from an Excel file (.xlsx). It shows a preview first, where rows can be skipped or
changed, and nothing is added before **Import** is clicked. The columns can be in any order, and others are skipped.
The first row has their names.

An inventory has a row for each item in each location:

| Column | |
| --- | --- |
| Item | A supply with the same name gets the quantity added. Otherwise, it is a new one |
| Location | The full name, such as `Drawer wall > M2 > M2 Nut`. Locations that don't exist yet are made |
| QTY | How many there are |
| Category | Optional. For new supplies, and ones without a category |
| Unit | Optional: pieces, feet, meters, grams or milliliters. Without one, it is pieces |
| Image URL, Purchase URL, Links | Optional, see below |

What is added this way is a purchase without a known cost. A new drawer or compartment has no position, so it is listed
under the **Location map** until its row and column are filled in.

Receipts have a row for each item, and become orders that are **On order**:

| Column | |
| --- | --- |
| Store, Order number, Date | Rows with the same store and order number are one order. A row without these belongs to the order above it. The order number is optional |
| Item, QTY, Category, Unit | The same as above. An item can be linked to one with another name in the preview |
| Cost | Optional. What one costs, without shipping and tax |
| Shipping, Tax, Expected, Tracking | Optional, and once per order |
| Package type, Size | Optional, such as `pack` and `100`. The quantity and cost are then per package |
| Type | Optional. `Tool` for a new item that is a tool |
| Image URL, Purchase URL, Links | Optional, see below |

Both can have an image and links for the item:

| Column | |
| --- | --- |
| Image URL | The server downloads a copy after the import, unless the item has an image. The ones that can't be downloaded are listed |
| Purchase URL | One or more, each on its own line in the cell, with the store in front: `DigiKey: https://...`. On a receipt, the store of the order is used when there is none |
| Links | The same, with a name in front: `Datasheet: https://...` |

An item keeps the links it has, and doesn't get the same one twice. In an inventory, a quantity of 0 adds these without
changing the stock.

In the code, `app/Imports` reads the file and works out what each row does.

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
| `app/Models` | The data: `User` (an account), `SiteSetting`, `Tool`, `Supply`, `SupplyCategory`, `PackageType` (what a supply is bought in), `Purchase` (of a tool or a supply), `Order` and `OrderItem` (what was ordered), `StockChange` (what went in or out of stock), `Spool` (a spool, roll or bottle), `FilamentBrand`, `EmptySpool` (what a brand's spools weigh), `FilamentMaterial`, `Location` (a place things are kept), `PurchaseLink` (the page of a tool or supply in a store), `Attachment` (a file or link of a tool or supply), `Project`, `NeededSupply` (what a project still needs), `ProjectStatus`, `TimeEntry` (labor or printer hours), `ExpectedHours`, `ProjectCharge`, `Payment`, `PaymentMethod`, `Invoice`, `InvoiceLine`, `Customer`, `Import` and `ImportRow` (an uploaded Excel file), and `ImportImage` (an image to download after an import) |
| `app/Filament` | The pages. `Pages` has single pages, `Resources` has the ones with a list and a form, and `Auth` has logging in and the profile |
| `app/Providers/Filament/AdminPanelProvider.php` | Puts the pages together: the menu, colors and login |
| `app/Filament/Items` | What the tool and supply pages share: the image, the purchase links, and the Files and links tab |
| `app/Filament/Purchases` | What the tool and supply pages share: the fields, list and columns for purchases |
| `app/Filament/Stock` | The Stock and Stock history tabs, and the Count, Shrink and Move buttons |
| `app/Filament/Spools` | The lists of spools, rolls and bottles, their buttons, and the fields of a filament |
| `app/Filament/Orders` | What pages share about orders: the fields of an item, the Receive and Cancel buttons, and the On order column |
| `app/Filament/Pages/OrderLists.php` | The order lists. `app/Filament/Orders/OrderList.php` works out what is on them |
| `app/Filament/Pages/ImportFile.php` | The Import page. `app/Imports` works out what is imported, and `ImportImages.php` downloads the images after it |
| `app/Filament/Projects` | The Project field, for what something is used for |
| `app/Filament/Invoices` | The Estimate and Create invoice buttons, and the fields of a payment |
| `app/Filament/ReusableTextSelect.php` | A dropdown of texts used before, such as stores, with a button to add one |
| `app/Filament/Locations` | What the tool and supply pages share: the Locations field, with its map |
| `app/Filament/PhotoField.php` | The field to upload photos with |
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
