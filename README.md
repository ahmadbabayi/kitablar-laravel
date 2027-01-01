# Kitablar

**Kitablar** is a free multilingual digital library for books in Azerbaijani (Arabic and Latin scripts), Persian, Turkish and English.

Search the collection, read books online, and download them in PDF or EPUB formats.

🌐 **Live site:** [https://kitablar.com](https://kitablar.com)

## Features

- Searchable multilingual book catalogue
- Books in Azerbaijani (Arabic script), Azerbaijani (Latin script), Persian, Turkish and English
- Online book reader
- PDF and EPUB downloads
- Author, language, format and tag filtering
- Related books on book pages
- Share and copy-link buttons
- OPDS support for e-readers and reading apps
- Dynamic `sitemap.xml` generation
- SEO-friendly book pages with Open Graph and Twitter metadata
- Dark, light and system theme support
- Import books into the site from a local Calibre library

## Languages and scripts

Kitablar is intentionally multilingual. Its interface is primarily in English, while book content and metadata may appear in Azerbaijani, Persian, Turkish or English, in the appropriate script for each book.

## Tech stack

- **Backend:** Laravel / PHP
- **Frontend:** Blade templates, HTML, CSS and JavaScript
- **Database:** MySQL or PostgreSQL, depending on deployment
- **Book management:** Calibre library import
- **Deployment:** Standard Laravel hosting / VPS

## Requirements

- PHP version required by the Laravel version used in this repository
- Composer
- A supported Laravel database
- Web server such as Nginx or Apache
- Calibre, only if you want to prepare or import books from a local Calibre library

## Installation

Clone the repository:

```bash
git clone https://github.com/YOUR-USERNAME/YOUR-REPOSITORY.git
cd YOUR-REPOSITORY
```

Install PHP dependencies:

```bash
composer install
```

Create your environment file:

```bash
cp .env.example .env
```

Generate the application key:

```bash
php artisan key:generate
```

Configure your database credentials in `.env`, then run the migrations:

```bash
php artisan migrate
```

You may also seed the database if seeders are included:

```bash
php artisan db:seed
```

Serve the application locally:

```bash
php artisan serve
```

Then open the local URL shown in your terminal.

## Book import from Calibre

Books can first be prepared in a local Calibre library on the administrator's computer. The admin panel provides a one-click import from Calibre into Kitablar.

PDF is currently the primary format. EPUB books created or stored in Calibre can also be imported when the corresponding EPUB file is present in the Calibre library.

> Book files are not included in this source repository. Each deployment must provide its own legally obtained book files and Calibre library.

## OPDS

Kitablar includes OPDS support so compatible e-readers and reading applications can browse and download books from the catalogue.

Deployment-specific OPDS URLs should be configured according to the site's routes and public domain.

## Project structure

```text
app/                  Laravel application code
bootstrap/            Application bootstrap files
config/               Configuration files
database/             Migrations, seeders and factories
public/               Public assets, including the Open Graph image
resources/views/      Blade templates
routes/               Web and other route definitions
tests/                Automated tests
```

## Testing

Run the test suite with:

```bash
php artisan test
```

## Deployment notes

- Set the correct `APP_URL` for production.
- Run migrations before serving traffic:

```bash
php artisan migrate --force
```

- Optimise Laravel for production when appropriate:

```bash
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

- Make sure `storage` and `bootstrap/cache` are writable by the web server.
- Keep `.env`, uploaded book files, logs and local Calibre data outside public version control.

## Security and private files

Do not commit any of the following to Git:

- `.env`
- database credentials or API keys
- private book files
- local Calibre libraries
- logs
- uploaded user files
- generated caches

## Contributing

Issues and pull requests are welcome.

Before opening a pull request:

1. Create a focused branch.
2. Keep changes consistent with the existing Laravel and Blade structure.
3. Run the relevant tests.
4. Avoid unrelated refactoring.

## License

Add the project's license here before publishing the repository. For example:

```text
This project is licensed under the MIT License.
```

Remove or replace that line if a different license applies. Source-code licensing does not grant rights to any books or files managed by a particular Kitablar deployment.
