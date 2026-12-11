<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
$brendy_shop_view = function_exists( 'is_woocommerce' ) && is_woocommerce() && function_exists( 'woocommerce_content' );
get_header( $brendy_shop_view ? 'shop' : null );
?>
<main id="content" class="shell main-content">
<?php if ( $brendy_shop_view ) { ?><section class="entry brendy-shop"><?php woocommerce_content(); ?></section><?php } elseif ( have_posts() ) { while ( have_posts() ) { the_post(); ?>
<article class="entry"><?php if ( is_singular() ) { ?><h1 id="entry-title"><?php the_title(); ?></h1><div id="entry-content"><?php brendy_starter_entry_content(); ?></div><?php if ( ! post_password_required() && ( comments_open() || get_comments_number() ) ) { comments_template(); } } else { ?><h2><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2><?php the_excerpt(); } ?></article>
<?php } the_posts_pagination( array( 'prev_text' => 'Prethodno', 'next_text' => 'Sljedeće' ) ); } else { ?><section class="entry"><h1>Sadržaj nije pronađen</h1><p><a href="<?php echo esc_url( home_url( '/' ) ); ?>">Povratak na početnu</a></p></section><?php } ?>
</main>
<?php get_footer( $brendy_shop_view ? 'shop' : null ); ?>
