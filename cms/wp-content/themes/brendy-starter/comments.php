<?php
/** Original Brendy discussion presentation; the core owns comment permissions and moderation. */
if ( ! defined( 'ABSPATH' ) || post_password_required() ) { return; }
if ( ! comments_open() && ! have_comments() ) { return; }
?>
<section id="comments" class="brendy-discussion" aria-labelledby="discussion-title">
    <h2 id="discussion-title">Rasprava</h2>
    <?php if ( have_comments() ) { ?>
        <ol class="brendy-discussion-list">
            <?php wp_list_comments( array( 'style' => 'ol', 'avatar_size' => 0, 'reply_text' => 'Odgovori' ) ); ?>
        </ol>
        <?php the_comments_navigation( array( 'prev_text' => 'Stariji komentari', 'next_text' => 'Noviji komentari', 'screen_reader_text' => 'Navigacija komentara' ) ); ?>
    <?php } ?>
    <?php if ( comments_open() ) {
        comment_form( array( 'title_reply' => 'Napišite komentar', 'title_reply_to' => 'Odgovor korisniku %s', 'cancel_reply_link' => 'Odustani od odgovora', 'label_submit' => 'Pošalji komentar', 'class_form' => 'comment-form brendy-discussion-form' ) );
    } else { ?>
        <p class="brendy-discussion-closed">Rasprava je zatvorena.</p>
    <?php } ?>
</section>
