# Extending Datelark

Add-ons, Datelark Pro included, plug into the free plugin only through the
hooks and functions on this page. They are kept stable: a change that breaks
one of them is named in the changelog and waits for a major version.

Everything else in `includes/` is internal and may change in any release.

## Starting up

### `datelark_loaded` (action)

Fires at the end of Datelark's start-up, on `plugins_loaded`, once every
Datelark hook is registered.

| Argument   | Type   | Notes                         |
| ---------- | ------ | ----------------------------- |
| `$version` | string | Datelark's version, `1.5.2`.  |

```php
add_action( 'datelark_loaded', function ( string $version ) {
	if ( version_compare( $version, '1.1.0', '<' ) ) {
		return; // Too old for this add-on.
	}
	My_Addon::boot();
} );
```

Add the callback when your plugin's main file loads: Datelark boots on
`plugins_loaded` at priority 10, which is after every plugin file is loaded.

### `datelark_show_pro_page` (filter)

Whether Datelark shows its Events > Get Pro page and the "Get Pro" link on
the Plugins screen. Defaults to `true`, or `false` when the constant
`DATELARK_PRO_VERSION` is defined, which Datelark Pro does.

```php
add_filter( 'datelark_show_pro_page', '__return_false' );
```

## Calendar and list queries

### `datelark_occurrence_query_args` (filter)

Filters the arguments of every occurrence query: the month calendar, the
upcoming list, the feeds and the `datelark/v1/occurrences` REST route all go
through `Occurrences::between()` and `Occurrences::count_between()`. Runs
before the query's cache key is made, so different arguments are cached apart.

| Argument     | Type   | Notes                                              |
| ------------ | ------ | -------------------------------------------------- |
| `$args`      | array  | See the keys below.                                |
| `$start_utc` | string | Range start, `Y-m-d H:i:s` UTC.                    |
| `$end_utc`   | string | Range end, `Y-m-d H:i:s` UTC.                      |
| `$context`   | string | `between` for rows, `count` for a count.           |

Keys of `$args` (anything else is dropped):

| Key          | Type                  | Notes                                                        |
| ------------ | --------------------- | ------------------------------------------------------------ |
| `categories` | int[]                 | Event category term IDs; an event in any of them matches.   |
| `event_series` | int[]               | From 1.9. Term IDs of event series (`datelark_event_series`, groups of different events); an event in any of them matches. |
| `venue`      | int                   | Venue post ID.                                               |
| `organizer`  | int                   | Since 1.10. Organizer post ID; an event with several organizers matches each of them. |
| `search`     | string                | Words the title or description, or the published venue's name or city, contains (up to 100 chars). Results of a search are kept in the object cache only, never in the options table. |
| `keyword`    | string                | The same match as `search`, set by the page's owner on a block or shortcode. Both apply together. |
| `meta`       | array<string, string> | Event meta key => exact value; every pair must match. Keys go through `sanitize_key()`, so use lowercase keys. |
| `from_utc`   | string                | `Y-m-d H:i:s` UTC. Narrows the range: only occurrences that end at or after it. Never widens it. |
| `to_utc`     | string                | `Y-m-d H:i:s` UTC. Narrows the range: only occurrences that start before it. Never widens it. |
| `from_day`   | string                | From 1.8. `Y-m-d`. Only dates that are on this day or later, by the event's own local days. Never widens the range. |
| `ended_by`   | string                | From 1.9. `Y-m-d H:i:s` UTC. Only dates that ended before it, and the latest first. With `once`, the last such date of each event. |
| `weekdays`   | int[]                 | From 1.9. Only dates that begin on one of these days, 0 (Sunday) to 6. |
| `times`      | array                 | From 1.9. Only dates that begin in one of these `[ from, to ]` pairs of `H:i`; `to` itself is not in it, and a pair such as `[ '21:00', '06:00' ]` runs past midnight. All-day dates never match. |
| `all_day`    | bool or null          | From 1.9. `true` for all-day dates only, `false` for dates with a time only, `null` (the default) for both. |
| `once`       | bool                  | From 1.5, default false. Only the first date of each event within the range, after `from_utc` and `to_utc` have narrowed it. A count then counts events, not dates. |
| `limit`      | int                   | Most rows, default 500. Ignored for counts.                  |
| `offset`     | int                   | Rows to skip. Ignored for counts.                            |

```php
// Only events whose "_my_audience" meta is "kids", when the page asks for it.
add_filter( 'datelark_occurrence_query_args', function ( array $args ) {
	if ( isset( $_GET['audience'] ) && 'kids' === $_GET['audience'] ) {
		$args['meta']['_my_audience'] = 'kids';
	}
	return $args;
} );
```

`weekdays`, `times` and `all_day` look at the start of each date in the event's
own time zone, so an event of several days counts on its first day. With `once`,
an event is listed on its first date that matches. An add-on that also runs with
an older Datelark can check `defined( 'Datelark\Occurrences::DATE_FILTERS' )`:
older versions ignore these keys.

`once` is what the Upcoming Events block's "Show repeating events once" sets.
Limits, offsets and counts follow it, so pages stay right. A filter that adds
`from_utc` moves each event to its first date in the narrower range. A date
edited on its own is an event of its own, and so is each part of a series
changed from a date on. `Datelark\Repeats::text( int $event_id, int[] $listed = array() ): string`
gives the repeat as plain text ("Every Tuesday", or "More dates" when there is
no rule to put into words). Pass the IDs of the whole list, so that it needs one
query at most.

The month calendar also caches each rendered month. When your filter makes
results depend on the request, return `false` from the existing
`datelark_cache_month` filter on those requests.

Months rendered with a `search` from the block's own search box are never cached.

The REST route `GET /wp-json/datelark/v1/occurrences` also takes `search`
(string, at most 100 characters), `organizer` (post ID, since 1.10): `?start=2027-01-01&end=2027-02-01&search=jazz`,
and `featured` (boolean): `&featured=1` returns featured events only. Each
item carries `featured` (boolean).

### Event series

From 1.9. An event series is a named group of different events: a term of the
taxonomy `Datelark\PostTypes::EVENT_SERIES` (`datelark_event_series`), with a
page at `/event-series/{slug}/`. It has nothing to do with `Datelark\Series`,
which looks after the dates of one event that repeats.

The REST route above takes `series` (term IDs): `&series[]=12`, and each item
has `series`, a list of `id`, `name` and `slug`. The feed of a series is
`Datelark\Feed::url( $term_id )`, as for a category.

### Venue and organizer pages

Since 1.10, a published venue has a page at `/venue/{slug}/` and an organizer
at `/organizer/{slug}/`, each with its past events at `…/past/`. In block
themes the pages use the templates `single-datelark_venue` and
`single-datelark_organizer`: Event Details shows the address, phone and website
there, and Upcoming Events with `followSeriesPage` lists the events of the page.
In classic themes the same parts follow the text; return `false` from
`datelark_inject_details` to place them yourself with
`Datelark\Details::contact_html( $post_id )` and
`Datelark\ContactPage::events_html( $post_id )`.

`Datelark\ContactPage::has_page( int $post_id ): bool` tells whether visitors can
open a page. Use it before you link to one: it is `false` for a draft or a
password, when a page of the site has the same address, and while The Events
Calendar is active and uses the same word.
`Datelark\Permalinks::contact_past_url( int $post_id )` is the address of the past
events.

An event keeps its organizers in the meta `_datelark_organizer_ids`. The table
`{prefix}datelark_event_organizers` is a copy of those lists that queries can
search, and follows every change made through WordPress's meta functions. After
writing the meta with SQL, call `Datelark\OrganizerIndex::backfill()`.

An organizer's `_datelark_phone`, `_datelark_email` and
`_datelark_show_contact` (boolean, show both to visitors) are in the REST API
with `context=edit` only.

The text and picture of a venue or organizer are hidden from visitors while its
boolean meta `_datelark_hide_text` is on (`context=edit` only as well). The
update turns it on for texts and pictures from before the pages existed.
`Datelark\HiddenText::is_hidden( int $post_id ): bool` tells. The text is then
empty in `get_the_content()`, excerpts, feeds and the public REST answers, and
there is no `get_post_thumbnail_id()`. Code that prints `$post->post_content`
itself has to ask first.

### Featured events

An event marked "Featured event" has the boolean meta `_datelark_featured`
(stored as `"1"`, kept in revisions, in the REST API). To list featured events
only, pass `'meta' => Datelark\Featured::query_meta()` to the query arguments
above. `Datelark\Featured::is( int $event_id ): bool` tells whether one event
is featured, and `Datelark\Featured::label_html()` prints the label, with the
class `datelark-featured`; lists and calendars also put `is-featured` on the
event's item, so themes can restyle both.

### Events hidden from lists

An event with "Hide from lists" on has the boolean meta `_datelark_hidden`
(stored as `"1"`, kept in revisions, in the REST API). Every occurrence query
leaves it out, whatever the arguments, and so do the events archive, category
pages and feeds. There is no argument to bring it back. Its own page, dated
pages, `.ics` link and Google event data keep working.
`Datelark\Hidden::is( int $event_id ): bool` tells whether one event is
hidden. An add-on that lists events with a query of its own, instead of
`Occurrences::between()`, has to leave hidden events out itself: call
`Datelark\Hidden::leave_out( WP_Query $query )` before the query runs, for
example on `pre_get_posts`.

### Events that continue one another

"Change this and later dates" makes a second event that takes over from a day
on. Each is an ordinary event with its own ID, rule and dates, so occurrence
queries need nothing special: the first event simply has no dates from that day
on while the second is published.

- `Datelark\Continuation::group_of( int $event_id ): int` gives the ID all
  events of such a chain share: the ID of the event it began with, which may
  have been deleted since. For any other event it is the event's own ID.
- `Datelark\Continuation::stop_day( int $event_id ): string` gives the day
  (`Y-m-d`) from which another published event took over, or `''`.

The details of the first event end with a row "Continues" that links to the next
one. It passes through `datelark_event_details_rows` like the other rows, and is
left out when the next event is not public or is hidden from lists.

The link between them is private meta. Do not write it yourself.

### `Occurrences::between()` and `Occurrences::count_between()`

```php
Datelark\Occurrences::between( string $start_utc, string $end_utc, array $args = array() ): array
Datelark\Occurrences::count_between( string $start_utc, string $end_utc, array $args = array() ): int
```

Published, public occurrences that overlap the UTC range, oldest first, with
the `$args` above, without events hidden from lists. Each row is an object with `id`, `event_id`, `start_utc`,
`end_utc`, `start_local`, `end_local`, `all_day` and `post_title`. Results are
cached and cleared whenever an event, category, event series or venue changes.

## Calendar block

### `datelark_calendar_views` (filter)

Filters the links in the Event Calendar block's view switch. The built-in
views (Month, List, Day and Summary) change in place without a page load; any other
view is a plain link, and the add-on that adds it renders it (for example from
`pre_render_block` when the calendar's view argument holds its key).

The view switch stays on the page when the calendar changes in place. From
1.8.1, every link in it is refreshed from the filtered list of the new page, in
the calendar's state as `<key>Url`. An add-on that prints the same links itself
does the same when they are outside its router region.

`Month::views()` runs the filter. Before it does, it drops the built-in views
the block's "Views to show" setting leaves out, and adds Day and Summary
links when they are missing, so a switch an add-on builds for its own view offers the same
built-in views as the calendar.

| Argument   | Type  | Notes                                       |
| ---------- | ----- | ------------------------------------------- |
| `$views`   | array | View key => `label` and `url`.              |
| `$context` | array | See the keys below.                         |

`$context` keys: `calendar_id` (`''` for the page's main calendar), `month`
(`Y-m`), `view` (`month`, `list`, `day`, `summary`, or an add-on's view), `view_arg` and
`month_arg` (the query arguments of this calendar), `base_url` (the page
address without them) and `attributes` (the block's attributes; `views` lists
the built-in views it shows).

The day view reads its day (`Y-m-d`) from `datelark_day_<calendar ID>`, or
`datelark_day` (`Month::day_arg()`).

From 1.8, the List view has two forms. With the block's `listShows` attribute
set to `month`, the default, it shows one month. With `upcoming`, which the
default variation sets, it shows the next events, `listCount` (10) to a page. It then reads the
day it starts on from the day argument, and its page from
`datelark_listpage_<calendar ID>`, or `datelark_listpage`
(`Month::page_arg()`), up to `Blocks::MAX_LIST_PAGES`. An address with only a
month starts the list on that month's first day.

From 1.12, the block's `layout` attribute is `compact`, the default, or `open`,
which the default variation sets. An open calendar has the class
`is-layout-open`, a `.datelark-month__bar` with the search and the views, and a
`.datelark-month__today` link. Its List view has the class `has-details`, month
headings (`.datelark-month__list-month`), and events with the Day view's markup
(`datelark-day__event`). Its stylesheet, `datelark-calendar-open`
(`Blocks::OPEN_STYLE`), loads only with such a calendar.

```php
add_filter( 'datelark_calendar_views', function ( array $views, array $context ) {
	$views['week'] = array(
		'label' => __( 'Week', 'my-addon' ),
		'url'   => add_query_arg( $context['view_arg'], 'week', $context['base_url'] ),
	);
	return $views;
}, 10, 2 );
```

## Shortcodes

`[datelark_calendar]` and `[datelark_events]` turn their attributes into block
attributes and render the block, so block filters and hooks apply to them too.
WordPress's own `shortcode_atts_datelark_calendar` and
`shortcode_atts_datelark_events` filters change the attributes.

### `datelark_old_shortcodes` (filter)

Datelark answers `[tribe_events]` and `[tribe_events_list]` when an import from
The Events Calendar has finished and nothing else has registered them by the
end of `init`. Return `false` to leave them alone. Hook it before then.

```php
add_filter( 'datelark_old_shortcodes', '__return_false' );
```

### `datelark_old_shortcode_block` (filter)

The block shown in place of an old shortcode. An add-on with a view of its own
can return its block.

| Argument | Type   | Meaning                                                |
| -------- | ------ | ------------------------------------------------------ |
| `$block` | array  | `blockName` and `attrs`                                |
| `$tag`   | string | `tribe_events` or `tribe_events_list`                  |
| `$atts`  | array  | The old shortcode's attributes, with lowercase names   |

```php
add_filter(
	'datelark_old_shortcode_block',
	function ( $block, $tag, $atts ) {
		if ( 'week' === ( $atts['view'] ?? '' ) ) {
			$block = array(
				'blockName' => 'my-addon/week',
				'attrs'     => array( 'categories' => $block['attrs']['categories'] ),
			);
		}
		return $block;
	},
	10,
	3
);
```

## Search box

The Event Calendar and Upcoming Events blocks have a "Show search box" setting
(`showSearch`, false when the attribute is missing; the default variation and
the Events page pattern set it to true). The words are in the page address, in
`datelark_search`. `Datelark\Search::term()` returns them cleaned, and `''` in the
admin, REST requests, feeds, Ajax and cron.

There is one search per page. Every block with `showSearch` on follows it and
shows it in its own box; blocks with it off ignore it. A new search resets the
page number of every Upcoming Events block and keeps all other arguments.

### `datelark_show_search` (filter)

Filters whether a block with `showSearch` on prints its search box. Return
`false` when your add-on prints its own field for `datelark_search`, so the page
has one search field. The block still follows the search.

| Argument      | Type   | Notes                                                    |
| ------------- | ------ | -------------------------------------------------------- |
| `$show`       | bool   | Default `true`.                                          |
| `$block`      | string | `datelark/month-calendar` or `datelark/upcoming-list`.   |
| `$attributes` | array  | The block's attributes.                                  |

The free box also hides itself with CSS when the page has a
`.datelark-filter` with an `.is-search` field in it, as Datelark Pro's filter bar
does.

## Go to date

From 1.5, the Event Calendar block has a "Show date field" setting
(`showDateField`, false when the attribute is missing; the default variation sets
it to true). `[datelark_calendar]` has the field only with `jump="yes"`.

The form sends the date in the calendar's own argument: `datelark_month_<id>`, or
`datelark_day_<id>` in the day view and in a list of the next events. A month argument may hold a whole date, such
as `datelark_month=2027-03-14`. Datelark then redirects (302) to the month's
normal address, `datelark_month=2027-03`. Months outside the calendar's range go
to its first or last month.

An add-on's own view replaces the block, so it has no date field.

## Event details

### `datelark_event_details_rows` (filter)

Filters the rows of an event's details, as printed by the Event Details
block, on classic event pages and by `datelark_event_details()`.

| Argument    | Type  | Notes                                                       |
| ----------- | ----- | ----------------------------------------------------------- |
| `$items`    | array | Rows in order; each is `array( $label, $value_html )`.      |
| `$event_id` | int   | Event post ID.                                              |
| `$compact`  | bool  | Date, time and venue only.                                  |

The label is plain text and is escaped when printed. The value is printed as
it is, so **escape it yourself**. Rows with an empty value are left out.

```php
add_filter( 'datelark_event_details_rows', function ( array $items, int $event_id, bool $compact ) {
	$age = (string) get_post_meta( $event_id, '_my_age_range', true );
	if ( ! $compact && '' !== $age ) {
		$items[] = array( __( 'Ages', 'my-addon' ), esc_html( $age ) );
	}
	return $items;
}, 10, 3 );
```

On classic event pages, the event's categories are a row too, "Category" or
"Categories". In the block it is off unless "Show categories" is on, and
`datelark_event_details()` leaves it out.

From 1.9, an event in one or more event series has the row "Part of", before the
venue, with a link to each. It is always there, also in
`datelark_event_details()`, but not in the compact layout.

The venue's phone and website are rows of their own, after the venue. To leave
them out in a classic theme, where the block's settings are not available:

```php
add_filter( 'datelark_event_details_rows', function ( array $items ) {
	$hide = array( __( 'Venue phone', 'datelark' ), __( 'Venue website', 'datelark' ) );
	return array_filter( $items, fn( $item ) => ! in_array( $item[0], $hide, true ) );
} );
```

### `datelark_directions_url` (filter)

Filters the address of the "Get directions" link of a venue.
Return `''` for no link. Only `http` and `https` addresses are used; anything
else removes the link. It runs only for a published venue with a street, city
or postcode, or (from 1.5) a map position, and not for an event that moved
online.

| Argument       | Type   | Notes                                                    |
| -------------- | ------ | -------------------------------------------------------- |
| `$url`         | string | Google Maps address, or `''` when the address is too long for it. |
| `$destination` | string | The venue's name and address as plain text, not encoded. From 1.5: `latitude,longitude` when the venue has a map position but no address. |
| `$venue_id`    | int    | Venue post ID.                                           |
| `$event_id`    | int    | Event post ID.                                           |

```php
// OpenStreetMap instead of Google Maps.
add_filter( 'datelark_directions_url', function ( string $url, string $destination ) {
	return 'https://www.openstreetmap.org/search?query=' . rawurlencode( $destination );
}, 10, 2 );

// No directions link anywhere.
add_filter( 'datelark_directions_url', '__return_empty_string' );
```

### `datelark_venue_map` (filter, from 1.5)

Filters the map of a venue on event pages: the "Show map" link and the map a
click on it puts in the page. Use it for another map service, or return `''`
for no map. It runs only for a published venue with a map position or (from
1.8) a street, city or postcode, and not for an event that moved online.

| Argument    | Type  | Notes                                             |
| ----------- | ----- | ------------------------------------------------- |
| `$map`      | array | `link`, `embed` and `service`, see below.         |
| `$position` | array | `lat` and `lng`, in degrees, as numbers.          |
| `$venue_id` | int   | Venue post ID.                                    |
| `$event_id` | int   | Event post ID.                                    |
| `$address`  | string | From 1.8: the venue's name and address as plain text when it has no map position, else `''`. |

- `link`: the address opened in a new tab, also without JavaScript. Without
  it there is no map.
- `embed`: the address of the frame shown after a click. Leave it out to only
  link to the map.
- `service`: the name of the map service, shown under the link.

Only full `http` and `https` addresses are used, and on an `https` page the
frame must be `https` too. The page never contacts the map service before the
visitor clicks. Update your privacy policy when you change the service.

From 1.8, a venue with an address but no map position has a link to Google
Maps, with no `embed`. For such a venue `$address` is set, and `lat` and `lng`
are both `0`. To replace its map, return an array that also holds
`'address' => $address`. Without that key Datelark keeps its own link, so code
written for positions never leads visitors to 0, 0.

```php
// Another map service.
add_filter( 'datelark_venue_map', function ( $map, array $position ) {
	$place = $position['lat'] . ',' . $position['lng'];
	return array(
		'link'    => 'https://maps.example.com/?at=' . $place,
		'embed'   => 'https://maps.example.com/embed?at=' . $place,
		'service' => 'Example Maps',
	);
}, 10, 2 );

// Another map service for venues that only have an address.
add_filter( 'datelark_venue_map', function ( $map, array $position, int $venue_id, int $event_id, string $address ) {
	if ( '' === $address ) {
		return $map;
	}
	return array(
		'link'    => 'https://www.openstreetmap.org/search?query=' . rawurlencode( $address ),
		'service' => 'OpenStreetMap',
		'address' => $address,
	);
}, 10, 5 );

// No map for venues that only have an address.
add_filter( 'datelark_venue_map', function ( $map, array $position, int $venue_id, int $event_id, string $address ) {
	return '' === $address ? $map : '';
}, 10, 5 );

// No map anywhere.
add_filter( 'datelark_venue_map', '__return_empty_string' );
```

### `datelark_calendar_links` (filter)

Filters the "Add to calendar" links of one event date, shown in the event
details: Google Calendar, Outlook (Microsoft 365), Outlook.com and the .ics
file, in that order. Remove a key to hide that link, or return the keys in
another order. Links are only offered for public dates that have not ended
and are not cancelled.

| Argument    | Type   | Notes                                                       |
| ----------- | ------ | ----------------------------------------------------------- |
| `$links`    | array  | Key => `label` (plain text), `url` and `download` (bool).   |
| `$event_id` | int    | Event post ID.                                              |
| `$row`      | object | The occurrence: `start_local`, `end_local`, `start_utc`, `end_utc`, `all_day`. |

Keys: `google`, `outlook_365`, `outlook_com`, `ics`. Links without a label or
an address are left out. Labels and addresses are escaped when printed.

```php
// Only Google Calendar and the .ics file, .ics first.
add_filter( 'datelark_calendar_links', function ( array $links ) {
	return array_filter( array(
		'ics'    => $links['ics'] ?? null,
		'google' => $links['google'] ?? null,
	) );
} );
```

### `datelark_event_navigation` (filter, from 1.5)

Filters the links to the events before and after an event: in the Event
Navigation block and, in classic themes, below the content. Set a link to
`null` to leave it out, or return an empty array for no links. It runs only
for a published event without a password that is not hidden from lists.

| Argument    | Type   | Notes                                                      |
| ----------- | ------ | ---------------------------------------------------------- |
| `$links`    | array  | `previous` and `next`, each an array as below or `null`.   |
| `$event_id` | int    | Post ID of the event being viewed.                         |
| `$date`     | object | The date being viewed: `start_local`, `end_local`, `start_utc`, `end_utc`, `all_day`. |

Each link has `event_id`, `title`, `url`, `date` (as shown), `datetime`
(`Y-m-d`) and `status` (a label such as "Cancelled", or `''`), all plain text
and escaped when printed. A link without a title or an address is left out.

```php
// No links in a classic theme (in a block theme, remove the block instead).
add_filter( 'datelark_event_navigation', '__return_empty_array' );
```

A theme that turns off `datelark_inject_details` gets no links either. Print
them where you like with:

```php
echo do_blocks( '<!-- wp:datelark/event-navigation /-->' );
```

### `Details::html()`

```php
Datelark\Details::html( int $event_id, bool $compact = false, bool $calendar = true, array $hide = array(), bool $repeats = false ): string
```

The details list of one event, escaped and ready to print, or `''` when the
visitor may not see it (password-protected, private) or there is nothing to
show. `$calendar` adds the "Add to calendar" links. `$hide` leaves
parts of the venue out: `'directions'`, `'map'` (from 1.5), `'phone'`,
`'website'`. `$repeats` (from 1.5) adds how the event repeats to the compact
details, as on /events/; the full ones always say it.

## Block bindings

### `datelark_binding_fields` (filter)

Filters the fields of the `datelark/event` block bindings source, which the
editor offers when binding a paragraph, heading or button.

| Argument  | Type  | Notes                                                       |
| --------- | ----- | ----------------------------------------------------------- |
| `$fields` | array | Field key => `label` and `kind` (`text` or `url`).          |

From 1.9 the fields include `event_series` (names, separated by commas) and
`series_page` (the address of the first one's page).

### `datelark_binding_values` (filter)

Fills in the values of the fields added above, as plain text (Datelark
escapes them).

| Argument    | Type        | Notes                                           |
| ----------- | ----------- | ----------------------------------------------- |
| `$values`   | array       | Field key => value; `''` when there is none.    |
| `$event_id` | int         | Event post ID.                                  |
| `$row`      | object/null | The occurrence shown, if any.                   |

Only keys that are known fields are kept.

```php
add_filter( 'datelark_binding_fields', function ( array $fields ) {
	$fields['age_range'] = array( 'label' => __( 'Age range', 'my-addon' ), 'kind' => 'text' );
	return $fields;
} );
add_filter( 'datelark_binding_values', function ( array $values, int $event_id ) {
	$values['age_range'] = (string) get_post_meta( $event_id, '_my_age_range', true );
	return $values;
}, 10, 2 );
```

## Copies of an event

### `datelark_copied_event` (action)

Since 1.4.0. Fires after Datelark copied an event into a new draft: a duplicate,
the edit of one date of a series, or the event made by "Change this and later
dates". Datelark copies only its own fields, the categories, the event series, the
tags and the image, so an add-on with meta of its own copies that here.

| Argument     | Type | Notes                              |
| ------------ | ---- | ---------------------------------- |
| `$new_id`    | int  | The copy, a draft with all its terms. |
| `$source_id` | int  | The event it was copied from.      |

```php
add_action( 'datelark_copied_event', function ( int $new_id, int $source_id ): void {
	update_post_meta( $new_id, '_my_seats', get_post_meta( $source_id, '_my_seats', true ) );
}, 10, 2 );
```

It does not fire for imported events: those have their own actions below.

## Importer

### `datelark_imported_event` (action)

Fires after an event from The Events Calendar is copied, or its copy brought
up to date, once its meta, terms and comments are saved.

| Argument  | Type   | Notes                                                  |
| --------- | ------ | ------------------------------------------------------ |
| `$new_id` | int    | Datelark event ID.                                     |
| `$old_id` | int    | The Events Calendar's event ID. Read it, never change it. |
| `$action` | string | `create` or `update`.                                  |

Adding or updating meta here does not mark the copy as edited by the site
owner. Do not call `wp_update_post()` on the copy: that changes its modified
date, and the next import run would keep it as "edited by you". Values only
added here are not part of the copy's fingerprint, so a later run skips an
event whose own fields did not change.

### `datelark_file_import_event` (filter)

Since 1.4.0. Changes an event read from a file. It runs during the dry run, so
the owner sees the changed event before anything is written. Return anything
but an array to leave the event out; the dry run then lists its row as refused.

| Argument   | Type  | Notes                                                             |
| ---------- | ----- | ----------------------------------------------------------------- |
| `$event`   | array | The event, see below.                                             |
| `$context` | array | `format`, `file` and `row`, see below.                              |

In `$context`, `format` is `csv` or `ics`, `file` is the file name, and `row` is
the spreadsheet row, or in a calendar file the line where the event begins.

These keys are always there:

| Key              | Type   | Notes                                                                |
| ---------------- | ------ | -------------------------------------------------------------------- |
| `id`             | string | The file's own ID, or empty. Matches the event on the next import.   |
| `title`          | string |                                                                      |
| `start`, `end`   | string | Local time in the event's zone, `Y-m-d H:i:s`.                       |
| `all_day`        | bool   | Start is then 00:00:00 and end 23:59:59.                             |
| `timezone`       | string | A named time zone, or empty for the site's.                          |
| `private`        | bool   | Saved as a draft.                                                    |

These only when the file has them. A missing key leaves that field alone on an
event imported before; an empty value empties it.

| Key                                  | Type     | Notes                                                             |
| ------------------------------------ | -------- | ----------------------------------------------------------------- |
| `description`, `excerpt`             | string   | Already cleaned with `wp_kses_post()`. Clean what you add.        |
| `venue`                              | array    | `name`, `address`, `city`, `region`, `postcode`, `country`.       |
| `organizers`, `categories`, `tags`   | string[] | Names. Found by name, created when missing.                       |
| `cost`, `status_reason`              | string   |                                                                   |
| `url`, `online_url`                  | string   | http or https, or empty.                                          |
| `status`                             | string   | `scheduled`, `cancelled`, `postponed`, `moved_online`, `sold_out`. |
| `featured`, `hidden`                 | bool     |                                                                   |
| `rrule`                              | string   | A repeat rule Datelark accepts, or empty.                         |

A calendar file (`ics`) always gives these too:

| Key                  | Type     | Notes                                                                   |
| -------------------- | -------- | ----------------------------------------------------------------------- |
| `rdates`             | string[] | Extra dates, local, `Y-m-d H:i:s`. Without a rule, all the later dates. |
| `exdates`            | string[] | Skipped days, `Y-m-d`.                                                  |
| `changes`            | array[]  | Changed dates of the series, later parts first. Empty for most events.  |

Each entry of `changes` is an event with all the keys above except `changes`,
and three more:

| Key     | Type   | Notes                                                                                   |
| ------- | ------ | --------------------------------------------------------------------------------------- |
| `day`   | string | The day it replaces, `Y-m-d`, in the zone of its series.                                |
| `later` | bool   | True when it also replaces every later date ("this and following").                     |
| `of`    | string | For one date inside such a later part: the `day` of that part. Empty for the series.    |

The filter runs once for a series, with its changes inside. The `id` of a change
is the ID of its series, a slash and its day, with `/later` after it for a later
part. Leave `id`, `day`, `later` and `of` as they are: they tie a change to its
date on the next import. In a calendar file `id` is the event's `UID`.

```php
// Every event from a file gets a category.
add_filter( 'datelark_file_import_event', function ( $event, array $context ) {
	$event['categories']   = $event['categories'] ?? array();
	$event['categories'][] = 'Imported';
	return $event;
}, 10, 2 );
```

### `datelark_file_imported_event` (action)

Since 1.4.0. Fires after an event from a file is added or updated, once its
meta and terms are saved. `datelark_imported_event` does not fire for files.

| Argument  | Type   | Notes                                             |
| --------- | ------ | ------------------------------------------------- |
| `$id`     | int    | Datelark event ID.                                |
| `$event`  | array  | The event as above.                               |
| `$action` | string | `create` or `update`.                             |
| `$run`    | string | The import's ID, as `--undo` of the command takes. |

For a new series in a calendar file it fires for each changed date and later part
first, then for the series, once all of them are saved.

As with `datelark_imported_event`, adding meta here does not mark the event as
edited, and `wp_update_post()` would.

## Abilities for AI agents

From 1.11, Datelark registers five abilities in the category `datelark` of
WordPress's Abilities API: `datelark/check-old-calendar`,
`datelark/import-old-calendar`, `datelark/import-calendar-file`,
`datelark/undo-import` and `datelark/finish-switch`. Their names, input and
output are kept stable like the hooks on this page. Version 1.12.0 renamed
`series` in their output: repeating events are `repeating_events`, and the pages
that group events are `event_series`. Each needs the `import`
capability, and undoing a file import needs `delete_others_posts` too.

### `datelark_register_abilities` (filter)

Whether to register them. Defaults to `true`.

```php
add_filter( 'datelark_register_abilities', '__return_false' );
```

## Helpers that stay stable

Datelark Pro builds its week and photo views from these public methods.
Their names, arguments and return values are kept from version 1.1.0 on.
A breaking change waits for a major version and is listed in the
changelog.

- `Clock::now()`: the current time in UTC. Tests can freeze it.
- `Month::calendar_id()`, `Month::month_arg()`, `Month::view_arg()`,
  `Month::MONTH_ARG`, `Month::VIEW_ARG`: a calendar's ID and its address
  arguments.
- `Month::week_start()`, `Month::next_day()`, `Month::range()`: the first day
  of the week, the next day (Y-m-d), and the first and last months with
  events.
- `Month::place()`: places occurrences on the days they cover, long events
  first.
- `Month::cached()`: caches markup under the month cache, so it is cleared
  whenever an event changes.
- `Month::views()`: the view switch, after `datelark_calendar_views`.
- `MonthView::prime()`, `MonthView::term_color()`, `MonthView::when()`,
  `MonthView::day_label()`, `MonthView::COLOR_META`: cache priming, category
  colors, and the date and time texts.
- `Blocks::category_ids()`, `Blocks::prime_list_caches()`: the category filter
  and cache priming for lists.
- `Permalinks::occurrence_url()`: the address of one occurrence. Give it the
  whole `start_local`: from 1.8.1, the second and later times of a day have
  their time in the address (`/events/yoga/2027-03-14/13-30/`, or the query
  argument `Permalinks::TIME_VAR` with plain permalinks).
- `Permalinks::later_time()`: that time (`13-30`), or `''` for the first or only
  occurrence of its day.
- `Occurrences::all_on_day()`: every occurrence of an event that starts on a
  day, in order.
- `Occurrences::shared_days()`: the days on which an event starts more than once.
- `Details::span()`: the first and last local day of an occurrence.
