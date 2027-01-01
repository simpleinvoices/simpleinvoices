# Simple Invoices

[![Join the chat at https://gitter.im/simpleinvoices/simpleinvoices](https://badges.gitter.im/simpleinvoices/simpleinvoices.svg)](https://gitter.im/simpleinvoices/simpleinvoices?utm_source=badge&utm_medium=badge&utm_campaign=pr-badge&utm_content=badge)
Making invoicing rock since '05.

## Cloning
SimpleInvoices using gitsubmodules to load the Zend Framework.  
When cloning the repository use the `--recursive` option to ensure that Zend is retrieved.  
`git clone --recursive git@github.com:simpleinvoices/simpleinvoices.git`

If a [non-release download](https://github.com/simpleinvoices/simpleinvoices/archive/master.zip) of the SI code is taken from GitHub (instead of a recursive repo clone), then download the [Zend v1.11 library](https://github.com/dmelo/Zend-1.11/archive/27d7f1b3f45a436a9c795881db1d41689b8f9224.zip) manually and expand it into the `library/Zend` folder.

## Downloads
* Bleeding Edge Code: [SI Git Master](https://github.com/simpleinvoices/simpleinvoices/archive/master.zip) (.zip)
* Latest Beta Release: [2013.1 beta 8](https://github.com/simpleinvoices/simpleinvoices/archive/2013.1.beta.8.tar.gz) (tar.gz)
* Latest Stable Release: [2011.1](https://bitbucket.org/simpleinvoices/simpleinvoices/downloads/simpleinvoices.2011.1.zip) (.zip)

**Note**: It is advised to use the Bleeding Edge Code as that has been stable for quite some time now.

## Local development with DDEV
[DDEV](https://ddev.com) runs Simple Invoices in Docker with everything it needs: PHP 8.2, nginx, Composer, Node, a mail catcher and all three supported databases (MariaDB, PostgreSQL and SQLite). Code changes show up as soon as you refresh the page. It is for development only; use the `Dockerfile` for production.

### Install
1. Install Docker and DDEV by following the [DDEV installation guide](https://docs.ddev.com/en/stable/users/install/). It covers Linux, macOS and Windows.
2. Run `mkcert -install` once so your browser trusts the local HTTPS address.
3. Get the code:
   ```
   git clone https://github.com/simpleinvoices/simpleinvoices.git
   cd simpleinvoices
   ```

Allow about 5 GB of free disk space for the Docker images.

### Start
```
ddev start     # the first start takes a few minutes
ddev seed      # install the app and load sample data
ddev launch    # open https://simpleinvoices.ddev.site
```
Log in with `demo@simpleinvoices.org` / `demo`.

To go through the web installer yourself, skip `ddev seed`.

`ddev start` installs the PHP and frontend packages, and installs them again only when a lock file changes. It also points `config/custom.config.php` at DDEV. If you already have that file, the original is saved first as `config/custom.config.php.pre-ddev.bak`.

### Change database
```
ddev use-db             # show the current database
ddev use-db mariadb     # MariaDB 11.4 (default)
ddev use-db postgres    # PostgreSQL 16
ddev use-db sqlite      # a file in databases/sqlite/
```
The change is immediate, with no restart. Each database keeps its own data, so a new one is empty until you run `ddev seed` or the web installer. You may need to log in again after changing.

`ddev seed` **deletes everything in the current database** before loading the sample data. It asks first; use `ddev seed --yes` to skip the question.

To look inside a database:

| Database | Command |
|---|---|
| MariaDB | `ddev mysql` |
| PostgreSQL | `ddev pg` |
| SQLite | `ddev exec sqlite3 databases/sqlite/simple_invoices.sqlite` |

### Test
```
ddev test-db            # all three databases, under a minute
ddev test-db postgres   # just one
```
This installs the app in a temporary database, logs in, creates an invoice, emails it, makes a PDF, and opens the lists, detail pages and reports. Your own data is not touched. The app uses the temporary database while the tests run, so wait for them to finish before using it.

### Everyday commands

| Command | What it does |
|---|---|
| `ddev stop` | Stop the project. Your data is kept. |
| `ddev describe` | Show addresses, ports and database logins |
| `ddev mailpit` | See emails the app has sent. Nothing leaves your machine. |
| `ddev xdebug on` | Turn on step debugging (`ddev xdebug off` when done) |
| `ddev composer ...` / `ddev npm ...` | Run Composer or npm |
| `ddev exec php cli/run_patches.php` | Apply pending database patches |
| `ddev npm run build-docs` | Build the documentation used by the in-app help |
| `ddev snapshot` | Save a copy of the MariaDB database (not PostgreSQL or SQLite) |
| `ddev share` | Get a temporary public address, for example to test payment webhooks |
| `ddev delete` | Remove the project's containers and databases |

To try another PHP version, run `ddev config --php-version=8.4` and then `ddev restart`.

## Documentation
* Installation: http://simpleinvoices.org/install
* Frequently Asked Questions: http://simpleinvoices.org/wiki/faqs
* Help: http://simpleinvoices.org/help
* Online payments and the payment notice (webhook) addresses: [docs/guide/payments.md](docs/guide/payments.md)

## Schema
* The Entity Relationship Diagram for SI is available in the <b>databases/mysql folder</b>
* [ERD Schema with Primary and Foreign Keys](https://github.com/apmuthu/simpleinvoices/raw/master/databases/mysql/SI_Schema_2013.1.beta.5.1_PKFK.png)

## About
* Simple Invoices is released under the GPL v3 license - refer license.txt for details
* For installation instructions refer: http://simpleinvoices.org/install
* For any other help or comments jump on our website or post on the forum at http://simpleinvoices.org/forum

## Get Involved
* Developer Discussion: [Simple Invoices Google+ Community](https://plus.google.com/communities/102476804981627142204)
* Developer Mailing List: [Simple Invoices Google Groups](https://groups.google.com/forum/#!forum/simpleinvoices)

We also have a mailing list for tracking commit activity. This is hosted on Google Groups. You can find it here: https://groups.google.com/forum/?fromgroups#!forum/simpleinvoices-trac

* [SI on Docker](https://github.com/justinkelly/docker-simple-invoices)

## Translations
We are proud that SimpleInvoices is currently available in 41 different languages but we would love for that number to be even bigger!

If you would like to help translate SimpleInvoices into your language check out our [translation project](https://www.transifex.com/projects/p/SimpleInvoices/). Download updated and additional languages only if logged in there.

For more information refer: [simpleinvoices.org/translate](http://www.simpleinvoices.org/translate)


## Reporting Bugs
Please use the issue tracker on GitHub when reporting bugs.
https://github.com/simpleinvoices/simpleinvoices/issues

**Developers**: There are still a number of open issues on the old Google Code issue tracker if you are looking for something to fix. http://code.google.com/p/simpleinvoices/issues/list

## Known Issues
* **Heart Internet Users** -- There is currently an issue with exporting invoices to PDF. Images are not currently being rendered in the PDF. We are working on resolving this issue but unfortunately we do not yet have a fix. We recommend that you use a different hosting service if you need to export PDF invoices.
