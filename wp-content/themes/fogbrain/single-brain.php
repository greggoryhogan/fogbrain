<?php get_header(); ?>
<div class="container">
<?php if(have_posts()) {
    while(have_posts()) {
        the_post();
        global $post, $current_user;
        $author_id = get_the_author_meta('ID');
        ?>
        <div class="row">
            <?php fog_error_notifications();  ?>
            <div class="col-12 col-md-9">
                <?php $user_avatar = get_user_meta($author_id,'user_avatar',true); 
                    if($user_avatar != '') {
                        $profile_img	= @json_decode($user_avatar);
                        $image = '<div id="profile_image">'.wp_get_attachment_image($profile_img->attachment_id,'thumbnail').'</div>';
                        $saved_profile_img_id = $profile_img->attachment_id;
                        $has_image = true;
                    } else {
                        $has_image = false;
                        $image = '';
                        $saved_profile_img_id = '';
                    }
                ?>
                <?php echo '<h1 class="flex align-items-center">'.$image.esc_html(get_the_author_meta('display_name'));
                if($author_id == $current_user->ID) {
                    echo '<a href="/profile" class="edit name-edit"></a>';
                }
                echo '</h1>'; ?>
                <?php $share = get_post_meta($post->ID,'share_code',true);
                if($share != '' && $author_id == $current_user->ID) {
                    echo '<div class="share-link"><span id="share-link">'.esc_url(get_permalink().'share/'.$share).'</span><span class="share-page-text">Share: </span><div class="copy"></div></div>';
                } else if($share == '' && $author_id == $current_user->ID) {
                    echo '<div class="share-link not-active">Visibility: Hidden</div>';
                } ?>
                
                <div class="reminder-summary">
                    <?php if($author_id == $current_user->ID) {
                        echo '<div class="big-link" id="add-reminder">Add Reminder</div>';
                        echo '<div class="edit-reminders big-link has-cursor">Edit</div>';
                        echo '<div class="big-link done-editing">Finish Editing</div>';
                        echo '<div class="reminder-form">';
                            echo '<form id="reminder-form">';
                                //https://docs.gravityforms.com/adding-a-form-to-the-theme-file/#function-call
                                //gravity_form( 1, false, false ); //to do ajax, , false, null, true
                                //echo '<div class="error-notice"></div>';
                                echo '<p class="flex">Add your reminder. '.featherIcon('info').'</p>';
                                echo '<div class="reminder-support"><p>Try “I moved here yesterday”, “I worked there from 2010 to 2018” or “My anniversary is June 12”. Dates use your profile timezone.</p>';
                                echo '<p>Simple milestones with a full past date save immediately. Other entries open for review. We may send the reminder text to AI for interpretation.</p>';
                                echo '</div>';
                                echo '<p>For your security, do not add sensitive information such as social security or phone numbers.</p>';
                                echo '<button type="button" class="manual-mode fog-button" aria-pressed="false">Enter manually</button>';
                                echo '<input id="prompt" type="text" placeholder="Add your reminder" />';
                                echo '<div class="flex no-wrap reminder-fields">';
                                    echo '<input type="text" id="note" placeholder="An optional note about this reminder" />';
                                    echo '<input type="text" id="tag" placeholder="Category" class="flex-33" />';
                                echo '</div>';
                                echo '<button type="button" class="category-hint fog-button" hidden></button>';
                                wp_nonce_field('fogbrain_add', 'fogbrain_nonce', false);
                                ?>
                                <fieldset id="reminder-review" hidden>
                                    <legend>Review your reminder</legend>
                                    <p role="status"></p>
                                    <label>Event without dates<input type="text" id="review-phrase"></label>
                                    <p>Use December 4, 2026, August 2016 or 2016. Leave dates blank for an undated reminder.</p>
                                    <div class="flex reminder-fields">
                                        <label>Start<input type="text" id="review-start"></label>
                                        <label>End (optional)<input type="text" id="review-end"></label>
                                    </div>
                                    <label><input type="checkbox" id="review-annual"> Repeat yearly (enter June 12, for example)</label>
                                    <?php echo fogbrain_birthday_fields('new'); ?>
                                </fieldset>
                                <?php
                                echo fogbrain_email_controls();
                                echo '<label><input type="checkbox" id="public" /> This reminder is public</label>'; //checked="checked"
                                echo 'Public reminders will remain private if your page is not shared.<br>';
                                echo '<input type="submit" value="Add Reminder" class="big-link has-cursor" onclick="gtag(\'event\',\'added_reminder\');" />';
                            echo '</form>';
                        echo '</div>'; 
                    } ?>
                    <div class="search-reminders">
                        <input type="search" id="reminder-search" aria-label="Search reminders" placeholder="Search events, notes and categories">
                        <div role="status" id="search-result"></div>
                    </div>
                    <div role="status" id="undo-reminders"></div>
                    <div class="reminders">
                    <?php $reminders = maybe_unserialize(get_post_meta($post->ID,'user_reminders',true));
                    if($reminders) {
                        echo process_gpt_reminders($reminders, $author_id);
                    } ?>
                    </div>
                    <div class="noreminders d-none">You don&rsquo;t have any reminders.</div>
                    <div class="big-link done-editing bottom-editor">Finish Editing</div>
                    <?php 
                    
                    ?>
                </div>

                <?php if($author_id != $current_user->ID) { ?>
                    <div class="user-cta">
                        <p>Want to add your own dates to remember?</p>
                        <p><a href="/login" class="big-link homepage-conditional-login-link" title="Log in or register" onclick="gtag('event','share_page_cta');">Log in or register</a></p>
                    </div>
                <?php } ?>
            </div>
            
        </div><?php 
    }
} ?>
</div>
<?php get_footer(); ?>