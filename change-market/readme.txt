=== Change Market ===
Plugin Name: Change Market
Version: 0.4.0
Requires at least: 6.6
Requires PHP: 8.0
License: MIT
Text Domain: change-market

The markets of the paper: a moving or still price ticker, quote cards, a
screener table, the list of the top coins, a currency converter, a chart, a
screener, a heatmap, the economic calendar, the market news and a news ticker
of the paper. One shortcode each, and plain calls for any theme. The desk holds
the data, so the theme changes the look only.

== No account and no key ==

The desk reads three public sources, and none of them needs a key:

  shares      Nasdaq, delayed. AAPL, MSFT, SPY and other American symbols.
  coins       CoinGecko. BTC, ETH and the top of the market.
  currencies  the European Central Bank through frankfurter.dev.
  chart, screener, heatmap, calendar, market news
              a TradingView embed. TradingView gives the data.

The prices are indicative and may be delayed. They are not a quote, not a
trade and not advice.

== A free key, when the no-key source is not enough ==

Nasdaq answers the American market only. A share of another exchange, an
index and a commodity need a key. Stories -> Markets takes one of three
free keys:

  Twelve Data   800 calls a day, 8 a minute. A symbol such as AAPL, SPX,
                DJI, IXIC, EUR/USD or XAU/USD.
  Alpha Vantage 25 calls a day. A share such as IBM or AAPL; no index.
  EODHD         20 calls a day. A symbol with the market, such as AAPL.US,
                GSPC.INDX, XAUUSD.FOREX or BTC-USD.CC.

The key does not go into the database: a saved database travels in the
package of the desk. Put one line in wp-config.php:

  define( 'CHANGE_MARKET_KEY', 'your-key' );

or set the environment variable CHANGE_MARKET_KEY before the site starts.
The desk reads wp-config first, then the environment. The screen says
where the key comes from, and never shows it.

A key of version 0.2.0 sits in the database of an older desk. The screen
shows a warning and one button, "Remove the saved key". A save with a
key of wp-config or of the environment clears it too. save.sh stops when a
market key is in the database or in blank.sql.gz, so the package holds no
key.

The desk asks the keyed source first, and falls back to Nasdaq for an
American share, so a key that runs out of calls never empties the tape.

"Save and check" asks for the first symbol of the tape and shows its price
in a green line, or the word of the source in a red line. A demo key
answers one symbol only, so a check with a demo key can say no for another
symbol.

One answer stays three minutes in the cache, so one page view asks for
each symbol once, not once for each part of the page.

== What a writer does ==

Put one shortcode in a story or a page:

  [change_ticker]
      The tape of the desk: the shares, the coins and three currency pairs.
      kind="stocks", "crypto" or "fx" for one group.
      move="0" for a still line that wraps.
      speed="60" for one run, in seconds. 15 to 120.
      label="Markets" for the word on the left. label="" for no word.

  [change_quotes symbols="AAPL,MSFT,SPY"]
      One card for each symbol. layout="table" gives a screener line.
      kind="crypto" reads the coins, for example symbols="BTC,ETH".

  [change_coins limit="10"]
      The top coins by market value: place, name, price, 24 hours, value.

  [change_convert amount="100" from="EUR" to="USD"]
      The converter. The reader changes the amount or a currency and the
      answer follows at once, with no request.

  [change_chart symbol="NASDAQ:AAPL" height="420" interval="D"]
      The chart of one symbol. interval: 1, 5, 15, 30, 60, 240, D, W, M.

  [change_screener market="stocks"]
      The screener of a market. market: stocks, crypto or forex.

  [change_heatmap market="stocks"]
      The heatmap of the shares or the coins. market: stocks or crypto.

  [change_calendar height="500" countries="us,eu,gb,jp,cn,hu"]
      The economic calendar of the coming days.

  [change_market_news height="500"]
      The market news of TradingView.

  [change_news_ticker limit="6" section="economy"]
      The newest stories of the paper in a moving line. section is the slug
      of a section. A reader clicks a line and reaches the story.

== The four looks ==

A part takes design="plain", "panel", "paper" or "dark". The words, the
numbers and the markup stay the same; only the colour and the frame change,
so the part fits the page around it.

  design="plain"   the bare line or list, the look of the theme
  design="panel"   a white box with a line and a rounded corner
  design="paper"   cream, a serif font and a rule, like a printed page
  design="dark"    a dark band with light words

  [change_ticker design="paper"]
  [change_quotes symbols="AAPL,MSFT" design="panel"]
  [change_coins limit="10" design="dark"]
  [change_convert design="plain"]
  [change_news_ticker design="dark"]

The chart, the screener, the heatmap, the calendar and the market news are
TradingView embeds. Their light or dark look is the theme on this screen.

== Copy a part to any page ==

Stories -> Markets holds one builder at the top. Choose a part, one of the
four looks, the symbols and the count, then press "Show the code". The
screen shows the shortcode and a live preview. "Copy the code" puts the
shortcode in the clipboard.

Paste it into the Shortcode block of any page or story. Any theme shows
it, because the desk prints the part, not the theme.

== What a theme does ==

Print one plain call, or nothing at all: a story prints its own shortcode.

  change_market_ticker( array( 'label' => 'Markets', 'speed' => 60 ) )
  change_market_quotes( 'AAPL,MSFT', array( 'layout' => 'table' ) )
  change_market_coins( 10 )
  change_market_convert( array( 'amount' => 100, 'from' => 'EUR', 'to' => 'HUF' ) )
  change_market_chart( 'NASDAQ:AAPL', array( 'height' => 420 ) )
  change_market_screener( array( 'market' => 'stocks' ) )
  change_market_heatmap( array( 'market' => 'crypto' ) )
  change_market_calendar()
  change_market_news()
  change_market_news_ticker( array( 'limit' => 6 ) )
  change_market_quote( 'AAPL' )   the numbers of one share, as data

Every call is plain, with no namespace, and stands behind function_exists(),
so a theme that calls it works when this plugin is off.

== The screen ==

Stories -> Markets holds the symbols of the tape, the currency of the paper,
the speed of the line and the theme of the embeds. The screen shows the ticker
above the fields, so the desk sees the change before the save.

== The markup ==

The classes, so a design can style them:

  .change-ticker, .change-ticker__window, __track, __group, __item, __sym,
  __price, __change, __time, __headline
  .change-market__label, .change-market__title, .change-market__note
  .change-quotes__grid, .change-quote, __name, __sym, __price, __cur, __change
  .change-quotes__table, __sym, __name, __cur, __move
  .change-coins__table, __sym, __move
  .change-convert, __row, __field, __amount, __from, __to, __swap, __out,
  __value, __code, __note
  .change-embed, .change-embed--chart, --screener, --heatmap, --calendar,
  --news

is-up colours a rise and is-down a fall. A theme may change the colours with
--change-market-up and --change-market-down on .change-market, and the line
with --change-market-line.

The tape moves with CSS only, and stops under the pointer or the keyboard. A
reader who asks for less motion gets a still line that wraps. The converter
needs no request: the reference rates travel with the page.

== The cache ==

A share price is kept for three minutes, a coin price for three minutes, a
currency rate for half an hour. An old answer stays for six hours, so a slow
or a closed source never stops the page. A site may change the answers with
the filters change_market_ticker_rows, change_market_chart_config,
change_market_screener_config, change_market_heatmap_config,
change_market_calendar_config and change_market_news_config.

== Files ==

  change-market.php    the plugin
  inc/helpers.php      the words, the lists and the settings
  inc/data.php         Nasdaq, the free key of Twelve Data, Alpha Vantage or
                       EODHD, CoinGecko, the reference rates and the check
  inc/render.php       the ticker, the cards, the table, the coins, the converter
  inc/embed.php        the chart, the screener, the heatmap, the calendar,
                       the market news and the news ticker of the paper
  inc/shortcode.php    the ten shortcodes
  inc/settings.php     the screen and the save
  inc/api.php          the eleven plain calls
  assets/market.css    the look
  assets/market.js     the converter
