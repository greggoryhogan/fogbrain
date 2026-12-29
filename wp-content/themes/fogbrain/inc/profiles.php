<?php
add_action( 'wp_ajax_check_profile_url', 'check_profile_url_callback' );
function check_profile_url_callback() {
	check_ajax_referer('fogbrain_profile','nonce');
	$profile_url = sanitize_text_field( $_POST['profile_url'] );
	$current_url = sanitize_text_field( $_POST['current_url'] );
	if($profile_url == $current_url) {
		echo json_encode(
			array(
				'error' => 'false',
			)
		);
		wp_die();
	} else if($profile_url !== '') {
		$args = array(
			'pagename' => $profile_url,
			'post_type' => 'brain',
		);
		$author_posts = new WP_Query( $args );
		if( $author_posts->have_posts() ) {
			echo json_encode(
				array(
					'error' => 'That page name has been taken, please try another.',
					'title' => $slug
				)
			);
			wp_die();
			wp_reset_postdata();
		} else {
			echo json_encode(
				array(
					'error' => 'false',
				)
			);
			wp_die();
		}
	} else {
		echo json_encode(
			array(
				'error' => 'Please enter a valid profile page name',
			)
		);
		wp_die();
	}
}

/**remove email for changed email notification, we have our own */
add_filter('send_email_change_email','__return_false');

add_action( 'wp_ajax_save_profile', 'save_profile_callback' );
function save_profile_callback() {
	check_ajax_referer('fogbrain_profile','nonce');
	$display_name = sanitize_text_field( $_POST['display_name'] );
	$email = sanitize_email( $_POST['email'] );
	$profile_url = sanitize_text_field( $_POST['profile_url'] );
	$share_code = sanitize_text_field( $_POST['share_code'] );
	if (!fogbrain_owned_profile()) wp_send_json_error('Profile unavailable.',403);
	$timezone = sanitize_text_field( $_POST['timezone'] );
	$profile_image_id = sanitize_text_field($_POST['profile_image_id']);
	global $current_user;
	$current_email = $current_user->user_email;
	$hour = (int)($_POST['delivery_hour'] ?? 9);
	if (!is_email($email) || ($email !== $current_email && email_exists($email)) ||
		!in_array($timezone, timezone_identifiers_list(DateTimeZone::ALL_WITH_BC), true) || $hour < 0 || $hour > 23) {
		wp_send_json_error('Check your email and timezone.', 400);
	}
	$result = wp_update_user(['ID'=>$current_user->ID, 'display_name'=>$display_name, 'user_email'=>$email]);
	if (is_wp_error($result)) wp_send_json_error('Could not update your account.',400);
	update_user_meta($current_user->ID, 'fog_delivery_hour', $hour);

	//delete old image if necessary
	if($profile_image_id == '') {
		//they deleted it
		$profile_image = get_user_meta($current_user->ID, 'user_avatar', true);
		if ($profile_image) {
			$profile_image = json_decode($profile_image);
			if (isset($profile_image->attachment_id)) {
				wp_delete_attachment($profile_image->attachment_id, true);
			}
		}
		delete_user_meta($current_user->ID, 'user_avatar');
	}
	if($current_email != $email) {
		$token = wp_generate_password(40, false);
		$url = esc_url(add_query_arg(['email-recovery'=>$current_user->ID,'token'=>$token],home_url('/')));
		update_user_meta($current_user->ID,'email_recovery', ['email'=>$current_email,'token'=>wp_hash($token),'expires'=>time()+DAY_IN_SECONDS]);
		$message = '<p style="text-align:center;">Your Fog Brain email has been updated to '.$email.'. If you did not perform this action, please follow the link below to recover your email.</p>';
		$message .= '<p style="text-align:center;"><a href="'.$url.'">'.$url.'</a></p>';
		$message .= '<p style="text-align: center;">If you requested this email address change, you can ignore this email.</p>';
		$message .= '<p style="text-align: center;">Thank you for using Fog Brain</p>';
		wp_mail($current_email, 'Your Fog Brain Email has been updated',$message);
	}
	update_user_meta( $current_user->ID, 'timezone', $timezone );
	$profile_page_id = get_user_meta($current_user->ID,'user_profile_page',true);
	$args = array(
		'ID'           => $profile_page_id,
		'post_name' => $profile_url,
		'post_title' => "u/$profile_url",
	);
	if (is_wp_error(wp_update_post($args,true))) wp_send_json_error('Could not update your page address.',400);
	update_post_meta($profile_page_id,'share_code',$share_code);



	echo json_encode(
		array(
			'page_url' => get_permalink($profile_page_id).'?profile=updated',
		)
	);
	wp_die();
}

/** upload user avatar, thanks to gdarko - https://gist.github.com/gdarko/f858686eae428c1e56076e5e47b1b6d4 */
add_action( 'wp_ajax_update_user_avatar', 'update_user_avatar_callback' );
function update_user_avatar_callback() {
	check_ajax_referer('fogbrain_profile','nonce');
	global $current_user;
	$f = 0;
    if (empty($_FILES[0]['tmp_name']) || !wp_get_image_mime($_FILES[0]['tmp_name'])) wp_send_json_error('Choose an image.',400);

    $user = new WP_User(get_current_user_id());
    $json['status'] = 'error';

    //Check if the file is available && the user is logged in
    if (!empty($_FILES[$f]) && $user->ID > 0) {

        $json = array();
        require_once(ABSPATH . 'wp-admin/includes/image.php');
        require_once(ABSPATH . 'wp-admin/includes/file.php');
        require_once(ABSPATH . 'wp-admin/includes/media.php');

        //Handle the media upload using WordPress helper functions
        $attachment_id = media_handle_upload($f, 0);
        $json['aid']   = $attachment_id;

        //If error
        if (is_wp_error($attachment_id)) {
            $json['error'] = "Error.";
        } else {
            //delete current
            $profile_image = get_user_meta($current_user->ID, 'user_avatar', true);
            if ($profile_image) {
                $profile_image = json_decode($profile_image);
                if (isset($profile_image->attachment_id)) {
                    wp_delete_attachment($profile_image->attachment_id, true);
                }
            }

            //Generate attachment in the media library
            $attachment_file_path = get_attached_file($attachment_id);
            $data                 = wp_generate_attachment_metadata($attachment_id, $attachment_file_path);

            //Get the attachment entry in media library
            $image_full_attributes  = wp_get_attachment_image_src($attachment_id, 'full');
            $image_thumb_attributes = wp_get_attachment_image_src($attachment_id, 'smallthumb');

            $arr = array(
                'attachment_id' => $attachment_id,
                'url' => $image_full_attributes[0],
                'thumb' => $image_thumb_attributes[0]
            );

            //Save the image in the user metadata
            update_user_meta($current_user->ID, 'user_avatar', json_encode($arr));

            $json['src']    = $arr['thumb'];
			$json['attachment_id'] = $attachment_id;
            $json['status'] = 'ok';
        }
    }
    //Output the json
    die(json_encode($json));
}


add_action('init','check_for_email_recovery');
function check_for_email_recovery() {
	if(isset($_GET['email-recovery'])) {
		$user_id = sanitize_text_field( $_GET['email-recovery'] );
		if($user_id != '' && $user_id > 0) {
			//log the user out everywhere
			$previous_email = get_user_meta($user_id,'email_recovery',true);
			if(is_array($previous_email) && $previous_email['expires'] >= time()
				&& hash_equals($previous_email['token'], wp_hash(sanitize_text_field($_GET['token'] ?? '')))) {
				$sessions = WP_Session_Tokens::get_instance($user_id);
				$sessions->destroy_all();
				wp_update_user( array( 'ID' => $user_id, 'user_email' => $previous_email['email'] ) );
				delete_user_meta($user_id,'email_recovery');
				wp_redirect( get_bloginfo('url').'/login/?action=email_recovered');
				exit;
			}
		}
	}
}

function fog_error_notifications() {
	if(isset($_GET['account-deleted'])) {
		echo '<div class="col-12 col-md-8">';
			echo '<p class="error-notice">Your account has been deleted.<span class="close-notification"></span></p>';
		echo '</div>';
	}
	if(isset($_GET['login-action'])) {
		$action = sanitize_text_field($_GET['login-action']);
		if($action == 'returning-user') {
			global $current_user;
			echo '<div class="col-12 col-md-8">';
				echo '<p class="error-notice">Welcome back, '.$current_user->display_name.'!<span class="close-notification"></span></p>';
			echo '</div>';
		}
	}
	if(isset($_GET['access-error'])) {
		echo '<div class="col-12 col-md-8">';
			$error = sanitize_text_field($_GET['access-error']);
			$message = 'You don&rsquo;t have access to that person&rsquo;s reminders.';
			if($error == 'invalid-code') {
				$message .= ' If you were given a share code, check with the user to confirm their profile is set to public.';
			} else {
				//$message .= ' If you were trying to access your own page, please log in below.';
			}
			echo '<p class="error-notice">'.$message.'<span class="close-notification"></span></p>';
		echo '</div>';
	}
	if(isset($_GET['logged-out'])) {
		$error = sanitize_text_field($_GET['logged-out']);
		if($error == 'profile') {
			echo '<div class="col-12 col-md-8">';
				echo '<p class="error-notice">Please log in to access your profile. <span class="close-notification"></span></p>';
			echo '</div>';
		}
	}
	if(isset($_GET['action'])) {
		$error = sanitize_text_field($_GET['action']);
		if($error == 'email_recovered') {
			echo '<div class="col-12 col-md-8">';
				echo '<p class="error-notice">Your email has been recovered. Please log in again using the recent recovery email address.</p>';
			echo '</div>';
		}
	}
	if(isset($_GET['registration'])) {
		$error = sanitize_text_field($_GET['registration']);
		if($error == 'successful') {
			echo '<div class="col-12 col-md-8">';
				echo '<p class="error-notice">Registration successful! Any time you need to log in again, just use the email in your account. You can configure your account settings on your <a href="/profile" title="profile">profile page</a>.<span class="close-notification"></span></p>';

			echo '</div>';
		}
	} else if(isset($_GET['profile'])) {
		$action = sanitize_text_field($_GET['profile']);
		if($action == 'updated') {
			echo '<div class="col-12 col-md-8">';
				echo '<p class="error-notice">Profile updated!<span class="close-notification"></span></p>';
			echo '</div>';
		}

	}
}

add_action( 'wp_ajax_delete_account_email', 'delete_account_email_callback' );
function delete_account_email_callback() {
	check_ajax_referer('fogbrain_profile','nonce');
	global $current_user;
	$email = $current_user->user_email;
	$nonce = wp_create_nonce( 'email_'.$email );
	$delete_url = get_bloginfo('url').'/login?delete-account=1&email='.urlencode($email).'&wpnonce='.$nonce;
	//$delete_url = wp_nonce_url( $deletion_url, 'email_'.$email );

	$message = '<p style="text-align: center;">Someone requested your Fog Brain account be deleted.</p>';
	$message .= '<p style="text-align: center;">If you did not request this action, you can ignore this email. If you would like to continue deleting your account, click the link below.</p>';
	$message .= '<p style="text-align: center;">All of your reminders and personal data will be permanently deleted, immediately. Please save any data you want to keep before clicking the link; the data is not recoverable.</p>';
	$message .= '<p style="text-align: center;"><a href="'.$delete_url.'">'.$delete_url.'</a></p>';
	$message .= '<p style="text-align: center;">Thank you for using Fog Brain</p>';
	wp_mail($email,'Fog Brain account deletion',$message);

	wp_die();
}
