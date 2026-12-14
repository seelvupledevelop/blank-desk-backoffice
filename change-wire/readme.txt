Change Wire
===========

The wire of the paper. It works with any theme: the theme prints, the plugin
holds the words and the caches.

The plugin is open source, MIT, and it needs no paid service and no key.

The strip
---------

One line above the masthead. Every part is optional:

  date        the day of the visit, in the language of the desk
  name_day    the Hungarian name day of the day
  issue       Volume I · No. 1, from the desk settings
  weather     the temperature of the city, from open-meteo.com
  rates       forint per euro and per dollar, from the European Central Bank

A theme prints the whole strip with `change_wire_strip()`, one part with
`change_wire_line( 'rates' )`, or the shortcodes:

  [change_wire_strip]
  [change_wire part="name_day"]

An empty part prints nothing, so a design never shows an empty frame.

The caches
----------

  rates     fifteen minutes; a failed call five minutes
  weather   thirty minutes; a failed call five minutes

A page view does not wait on a service that answered a moment ago.

The editions
------------

The reader picks one edition. The site keeps the choice in one cookie,
`edition`, for a year. The page carries `is-edition-paris` in its body class,
so a theme colours the page its own way. The stories stay the same.

  change_wire_edition()      the current edition
  change_wire_editions()     the switch, ready for a page
  [change_editions]          the same, as a shortcode

A click on an edition returns the reader to the same page with no parameter in
the address.

The calls
---------

  change_wire_strip()               the whole strip
  change_wire_line( 'issue' )       one part
  change_wire_edition()             the edition of the view
  change_wire_editions()            the switch

Filters:

  change_wire_editions   the list of the editions
  change_wire_city       the city of the weather
