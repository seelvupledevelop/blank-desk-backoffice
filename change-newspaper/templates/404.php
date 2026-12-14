<?php
defined( 'ABSPATH' ) || exit;
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Not found</title>
<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<main class="change-newspaper-404">
    <h1>Not found</h1>
    <p>This article does not exist.</p>
</main>
<?php wp_footer(); ?>
</body>
</html>