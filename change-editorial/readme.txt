=== Change Editorial ===
Contributors: change
Tags: news, editorial, desk, sections, issue, review
Requires at least: 6.6
Tested up to: 6.7
Requires PHP: 8.0
Stable tag: 0.4.5
License: MIT
License URI: https://opensource.org/licenses/MIT

The editorial desk of the paper: the roles, the approval rule, the review
queue, the review marks, the issue line, the starter content, the front page
plan, the sections, the team and the log. Works with any theme.

== Description ==

The desk decides what the paper holds. The theme decides how it looks. A new
desk makes its own starter content on the first page view after the plugin
turns on: the 7 sections, the 7 standing pages, the story addresses and
Volume I · No. 1. No button to press. The sections and the pages come out in
the language of the desk, so an Arabic desk starts with Arabic sections and a
Russian desk with Russian ones.

== The names a theme uses ==

Print the issue line:

    <?php change_paper_issue(); ?>

The line as a string:

    $line = change_paper_issue_text();

The line in a language the theme names:

    $line = change_paper_issue_text( 'ar' );

The language of the desk:

    $code = change_paper_language();

Every language, code => the name in its own words:

    $list = change_paper_languages();

The review list and the lead story of a section:

    $stories = change_review_stories( 4 );
    $lead    = change_section_lead( $term_id );

The front page plan: the main story, the thumbnails and the review rail, in
the order of the desk. Each one is a post, so the theme prints it with its
own markup. Only a published story comes back.

    $plan = change_front_plan();

    if ( $plan['main'] instanceof \WP_Post ) {
        echo esc_html( get_the_title( $plan['main'] ) );
        echo esc_url( (string) get_permalink( $plan['main'] ) );
    }

    foreach ( $plan['thumbs'] as $post ) {
        echo esc_html( get_the_title( $post ) );
    }

    foreach ( $plan['szemle'] as $post ) {
        echo esc_html( get_the_title( $post ) );
    }

== The issue line in every language ==

Articles -> Desk settings holds the volume of the paper and the number of the
issue. A language list holds 36 languages, each named in its own words:

    Volume I · No. 1            English
    I. évfolyam · 1. szám       Magyar
    Jahrgang I · Nr. 1          Deutsch
    Том I · № 1                 Русский
    المجلد I · العدد 1          العربية
    כרך I · גיליון 1            עברית
    第I卷 · 第1期               中文
    第I巻 · 第1号               日本語

Empty, the language follows the language of the site. A language outside the
table falls back to English.

== The words of the sections and the pages ==

One key holds one section or one page, and the key carries the English word.
Under the key stand the words of all 36 languages:

    section / politics    Politics · Politika · Politik · Политика · سياسة · 政治
    page / contact        Contact · Kapcsolat · Kontakt · Контакты · اتصل بنا · 联系我们

A new desk takes the word of the desk language. The slug stays the English
key, so the address of a section does not move when the language changes.

The section at the foot of Desk settings, "The words of the sections and the
pages", sets the word of one language for one section or one page. Pick the
language, change the field, save. Empty puts back the word of the table.

A custom word applies to a section or a page the desk makes after the save.
An existing section keeps its name; rename it in Articles -> Categories.

A theme asks for one word when it builds its own navigation:

    $word = change_starter_word( 'section', 'politics', 'ar' );

== Add or correct a language ==

The filter `change_editorial_languages` gets the whole table. It adds a
language the table does not hold, or gives a paper its own word for one.

Put this in the theme, in a small plugin, or in Code Snippets:

    add_filter( 'change_editorial_languages', function ( array $list ): array {
        /* A new language: Esperanto. */
        $list['eo'] = array(
            'name' => 'Esperanto',
            'line' => 'Volumo %1$s · N-ro %2$s',
        );

        /* A better word for this paper, in English. */
        $list['en'] = array(
            'name' => 'English',
            'line' => 'Vol. %1$s · Iss. %2$s',
        );

        return $list;
    } );

`%1$s` is the volume. `%2$s` is the number of the issue. Put them where the
grammar of the language wants them.

An entry needs a name and a line with both numbers. The desk leaves out an
entry that has no name, or a line without `%1$s` or `%2$s`, so a typing
mistake never breaks the page.

The new code then stands in the language list of Desk settings, so the editor
picks it like any other language. The filter runs once for each page view.

== Changelog ==

= 0.4.5 =
* New: change_front_plan(), the front page plan as stories. A theme prints
  the main story, the thumbnails and the review rail with no knowledge of
  the option name.

= 0.4.0 =
* The starter sections and pages come out in the language of the desk.
* Desk settings sets a custom word for any section or page, for one language.

= 0.3.1 =
* The filter `change_editorial_languages` adds a language or corrects a line.

= 0.3.0 =
* The issue line speaks 36 languages.
* A new desk makes its starter content on the first page view.

= 0.2.0 =
* The review marks, the starter content and the issue line moved to the desk.
