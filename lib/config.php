<?php
/**
 * Niagara Parkinson's Support Group — site configuration
 * ------------------------------------------------------
 * This is the ONE file to edit to connect News and Events.
 * You do not need to touch any other PHP.
 *
 * WHICH GOOGLE ACCOUNT?
 * The Sheet and Calendar below should live in a dedicated GROUP Google
 * account (e.g. a new gmail owned by the organization), NOT a personal
 * one. Whoever owns them controls the site's news and events, so keeping
 * them in a group account means the next volunteer inherits everything by
 * just getting the account password — no URLs to change, nothing to migrate.
 * This mirrors the domain, which is registered in the org's name, not an
 * individual's.
 */

return [

    /**
     * NEWS — Google Sheet (published to the web as CSV)
     * -------------------------------------------------
     * In your Google Sheet:  File -> Share -> Publish to web
     *   -> pick the news tab -> "Comma-separated values (.csv)"
     *   -> Publish -> copy the link it gives you, paste it below.
     *
     * The sheet's first row must be these column headers (any order):
     *   title | body | date | link
     * One news item per row. Leave this blank to hide the news section.
     */
    'news_csv_url' => '',

    /**
     * NEWS — headlines from other organizations (RSS)
     * -----------------------------------------------
     * Each group becomes a short list on the home page. Only headlines are shown, and each links
     * to the original article.
     *
     * Before adding a source: is it a charity, hospital, university or government? Does it avoid
     * selling things and promising cures? News sites that rewrite press releases don't belong here.
     *
     *   'only' => show a headline only if it has one of these words
     *   'skip' => leave a headline out if it has one of these words (used for donation appeals)
     */
    'news_feeds' => [
        [
            'title' => 'In Canada',
            'feeds' => [
                ['name' => 'Parkinson Canada', 'url' => 'https://www.parkinson.ca/feed/',
                 'skip' => ['donat', 'to give', 'giving', 'gift', 'doubled', 'match', 'fundrais', 'year-end']],
            ],
        ],
        [
            'title' => 'Research and living well, around the world',
            'feeds' => [
                // Research only: its feed also carries American politics and its own announcements.
                ['name' => 'American Parkinson Disease Association', 'url' => 'https://www.apdaparkinson.org/feed/',
                 'only' => ['research', 'trial', 'treatment', 'study', 'studies'],
                 'skip' => ['American Parkinson Disease Association', 'APDA', 'congress', 'council', 'federal', 'donat']],
                ['name' => "Parkinson's Europe", 'url' => 'https://parkinsonseurope.org/feed/',
                 'skip' => ['recipe', 'donat', 'fundrais']],
                ['name' => "The Science of Parkinson's", 'url' => 'https://scienceofparkinsons.com/feed/',
                 'only' => ['Monthly Research Review']],
            ],
        ],
    ],

    /** Headlines per group, how often to look for new ones, and when one is too old to show. */
    'feeds_per_group'     => 3,
    'feeds_cache_minutes' => 360,
    'feeds_max_age_days'  => 120,

    /**
     * EVENTS — Google Calendar (public address in iCal format)
     * --------------------------------------------------------
     * In Google Calendar:  Settings -> (your group calendar)
     *   -> "Integrate calendar" -> copy "Public address in iCal format"
     *   (ends in /public/basic.ics) -> paste it below.
     *
     * The same calendar is embedded on the Events page. Leave this
     * blank to hide the "upcoming events" list on the home page.
     */
    'calendar_ics_url' => 'https://calendar.google.com/calendar/ical/19209d86aed1bf3685d380ac8512cf446a9c5757cf8a380856f0bf0172e48d56%40group.calendar.google.com/public/basic.ics',

    /**
     * How many upcoming events to show in the short list on the home page.
     */
    'events_home_count' => 3,

    /**
     * STALENESS — when to warn that content hasn't refreshed.
     * The news/events blocks keep showing the last good data no matter
     * what; this only controls when the quiet "last updated" note turns
     * into an amber "hasn't refreshed recently" warning.
     * Value is in DAYS. 7 is a sensible default for this kind of source.
     */
    'stale_after_days' => 7,

    /**
     * How long (in minutes) to keep cached data before trying to refresh.
     * The page always serves from cache for speed; a background-ish refresh
     * happens when the cache is older than this AND someone loads the page,
     * or when the cron job runs. 60 minutes is plenty for this site.
     */
    'cache_minutes' => 60,

    /**
     * Timezone for displaying dates/times.
     */
    'timezone' => 'America/Toronto',
];
