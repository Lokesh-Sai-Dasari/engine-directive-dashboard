# engine-directive-dashboard

When a safety problem is found in an aircraft engine, the FAA issues an *airworthiness directive*: a legal order to inspect or replace something. Directives are regularly replaced by newer ones, and following an old one means doing the wrong inspection. This small PHP website collects 21 years of engine directives, shows which have been replaced, and traces the history of each.

Built with AI pair-programming (Claude Code); I reviewed and ran it.

![The dashboard: directives per year, directives by maker, and a search list](docs/app.png)

## What it found

- 1,055 engine directives from January 2006 to December 2026. **247 of them have been replaced** by a newer one.
- **The published summary is not enough to tell.** Of 307 replacements named in the legal text, 130 (42%) are not named in the summary, which often says only "superseding an existing airworthiness directive". So the program reads the legal text of every notice.
- Some directives have a long history. The newest one for the CFM56-7B fan blades, 2026-22-14, is the fifth in its line.

## How it works

- `bin/sync.php` reads final rules from the Federal Register's public API, keeps those about engines, reads the full text of each, and stores them in SQLite. It waits when the server asks it to, and running it again changes nothing.
- `src/Reader.php` finds the replaced directives in two places of the legal text, including the different layout used before 2011.
- `public/` is the website: a PHP page with a JSON API and plain JavaScript. All database queries use bound parameters.

## Run it (needs PHP 8.2 or later with SQLite and cURL)

```
php bin/sync.php              # about 20 minutes the first time, seconds after that
php -S 127.0.0.1:8000 -t public
php bin/verify.php            # compares the summaries with the legal text
phpunit tests
```

## Limits

"Not replaced" means no newer engine directive in this data names it. It does not prove a directive still applies to a given engine. For real maintenance decisions, use the FAA's own system. In two notices the replaced directive is identified only by an amendment number, and those links are missing.

Data: [Federal Register API](https://www.federalregister.gov/developers/documentation/api/v1).
