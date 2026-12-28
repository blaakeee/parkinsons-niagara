# Parkinson's Niagara

**The website for the Niagara Parkinson's Support Group: [parkinsonsniagara.ca](https://parkinsonsniagara.ca)**

I designed and built it as a volunteer. The group is run by volunteers too, so the site has two jobs:
help someone find support quickly, and stay easy to look after when I'm not around.

![The home page: "Support and community, right here in Niagara," with ways to call or email](screenshot.png)

## What shaped it

- **Contact comes first.** Call and Email buttons are in the first screen of the home page.
- **Easier to read and use.** There's a skip link, a clear outline for keyboard users, and no animation for
  people who've turned it off.
- **No code needed for updates.** News comes from a Google Sheet and events from a Google Calendar, both
  meant to be owned by the group. [EDITORS.md](EDITORS.md) is the one-page guide for volunteers.
- **It fails quietly.** If Google can't be reached, visitors see the last good news and events, with a note
  saying when they were updated. After a week, the note turns into a warning.
- **It can be handed over.** It runs on ordinary shared hosting, with no framework, build step or database.

Events come from the group's calendar. News shows headlines from a few trusted Parkinson's organizations,
linked to the originals. The group's own news, from a Google Sheet, is built but not connected yet.

## How it works

| File | What it does |
|---|---|
| `index.php` | Home page, with news and events when they're connected |
| `events.html`, `resources.html` | Events, and local and national resources |
| `lib/news.php`, `lib/events.php` | Read the Sheet and Calendar, and keep the last good copy |
| `lib/feeds.php` | Headlines from other organizations, with donation appeals left out |
| `lib/config.php` | The one file to edit to connect them |
| `linkcheck.php` | Finds links on the site that have stopped working. Runs from cron or a terminal |
| `alert.php` | Emails you when the calendar or a news source stops loading. Runs daily from cron |
| `refresh.php` | Optional: refreshes news and events on a schedule |
| `.cpanel.yml` | Copies the site to the host, leaving these notes out |

Setup steps are in [SETUP-news-events.md](SETUP-news-events.md).

## Run it on your computer

You need PHP:

```bash
php -S localhost:8000
```

Then open `http://localhost:8000`.

## Credits

Designed and built by [Blake White](https://blakewhite.ca) with AI coding agents. The group's name, logo
and contact details belong to the group, so please don't reuse them.
