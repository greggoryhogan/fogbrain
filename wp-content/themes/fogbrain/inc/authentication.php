<?php
add_action('template_redirect','check_login_page_for_user');
function check_login_page_for_user() {
	global $fogbrain_user_id, $post, $wp;
	if (is_page(['login','profile']) || is_singular('brain')) nocache_headers();
	if(is_page('login')) {
		if(isset($_GET['delete-account'])) {
			if(isset($_GET['email']) && isset($_GET['wpnonce'])) {
				$email = sanitize_email(wp_unslash($_GET['email']));
				$nonce = sanitize_text_field($_GET['wpnonce']);
				if($fogbrain_user_id && is_email($email) && wp_get_current_user()->user_email === $email && wp_verify_nonce( $nonce, 'email_'.$email )) {
					//required for deleting user
					require_once(ABSPATH.'wp-admin/includes/user.php');
					$user = get_user_by('email',$email);
					//get their page and delete it
					$profile_page_id = get_user_meta($user->ID,'user_profile_page',true);
					wp_delete_post($profile_page_id, true);
					//log them out
					$sessions = WP_Session_Tokens::get_instance($user->ID);
					$sessions->destroy_all();
					//delete user
					wp_delete_user($user->ID);
					wp_redirect( get_bloginfo('url').'/login/?account-deleted=1');
					exit;
				} else {
					wp_nonce_ays('Your deletion code was invalid.');
				}
			}
		}
		if($fogbrain_user_id > 0) {
			$query = new WP_Query(array(
				'post_type' => 'brain',
				'posts_per_page' => 1,
				'author' =>  $fogbrain_user_id,
			));

			if ($query->have_posts()) {
				while ($query->have_posts()) {
					$query->the_post();
					$redirect = get_permalink(get_the_ID());
					if(isset($_GET['access-error'])) {
						$redirect .= '?access-error='.sanitize_text_field( $_GET['access-error'] );
					}
					wp_redirect( $redirect );
					exit;
				}
			}
			wp_reset_postdata();
		}
	} else if(is_page('profile')) {
		if($fogbrain_user_id == 0) {
			wp_redirect( get_bloginfo('url').'/login/?logged-out=profile');
			exit;
		}
	} else if(is_search()) {
		wp_redirect(get_bloginfo('url'));
		exit;
	} else if(isset($post)) {
		if($post->post_type == 'brain') {
			$login_redirect = get_bloginfo('url').'/login?access-error=';
			//redirect users from viewing other peoples pages
			if($post->post_author != $fogbrain_user_id) {
				if(!current_user_can('administrator')) {
					if(isset($wp->query_vars['share'])) {
						$share_code = $wp->query_vars['share'];
						$saved_share_code = get_post_meta($post->ID,'share_code',true);
						if(!is_string($share_code) || $saved_share_code === '' || !hash_equals((string)$saved_share_code, $share_code)) {
							wp_safe_redirect($login_redirect.'invalid-code');
							exit;
						}
					} else {
						wp_safe_redirect($login_redirect.'private');
						exit;
					}
				}

			}
		}
	}
}

/**
 * Extend wp login time to 1 year
 */
add_filter( 'auth_cookie_expiration', 'fog_auth_cookie_expiration_30_days', 10, 3 );
function fog_auth_cookie_expiration_30_days( $seconds, $user_id, $remember_me ) {
    if ( $remember_me ) {
        return 31556926; //1 year in seconds
    } else {
		return 31556926; //1 year in seconds
	}
    return $seconds;
}

/**
 * Set email content types to be html
 */
add_filter( 'wp_mail_content_type','fogbrain_email_types' );
function fogbrain_email_types(){
    return "text/html";
}

add_filter( 'wp_mail_from_name', 'my_mail_from_name' );
function my_mail_from_name( $name ) {
    return "Fog Brain";
}

add_filter( 'wp_mail_from', 'my_send_from' );
function my_send_from( $original_email_address ) {
    return 'notifications@myfogbrain.com';
}

add_action('after_setup_theme', 'remove_admin_bar');
function remove_admin_bar() {
	if (!current_user_can('administrator') && !is_admin()) {
		show_admin_bar(false);
	}
}

add_action( 'wp_ajax_nopriv_send_login_code', 'send_login_code_callback' );
add_action( 'wp_ajax_send_login_code', 'send_login_code_callback' );
function fogbrain_throttled($scope, $identity, $limit) {
	$key = 'fog_limit_'.wp_hash($scope.'|'.$identity.'|'.floor(time()/600));
	$count = (int)get_transient($key);
	if ($count >= $limit) return true;
	set_transient($key, $count + 1, 600);
	return false;
}

function send_login_code_callback() {
	$email = sanitize_email(wp_unslash($_POST['email'] ?? ''));
	if (!is_email($email)) wp_send_json_error('Enter a valid email address.', 400);
	if (fogbrain_throttled('request', $_SERVER['REMOTE_ADDR'] ?? '', 10)
		|| fogbrain_throttled('email', strtolower($email), 3)) {
		wp_send_json_error('Please wait up to 10 minutes before requesting another code.', 429);
	}
	do {
		$random_number = sprintf('%06d', random_int(0, 999999));
	} while (get_transient('access-code-'.$random_number) !== false);
	$key = 'fog_latest_'.wp_hash(strtolower($email));
	$previous = get_transient($key);
	if ($previous !== false) delete_transient('access-code-'.$previous);
	set_transient($key, $random_number, 10 * MINUTE_IN_SECONDS);
	set_transient('access-code-'.$random_number, $email, 10 * MINUTE_IN_SECONDS);
	$message = '<p style="text-align: center;">Your login code for Fog Brain is:</p>';
	$message .= '<h2 style="text-align: center; letter-spacing: 8px;">'.$random_number.'</h2>';
	$message .= '<p style="text-align: center;">This code is valid for 10 minutes. Please go back to the Fog Brain login page and enter your code.</p>';
	$message .= '<p style="text-align: center;">You can also click the link below to log in:<br><a href="'.get_bloginfo('url').'/login/?login-code='.$random_number.'">'.get_bloginfo('url').'/login/?login-code='.$random_number.'</a></p>';
	$message .= '<p style="text-align: center;">If you did not request this login code, you can ignore this email. Your login is only available through your email account.</p>';
	$message .= '<p style="text-align: center;">Thank you for using Fog Brain</p>';
	if (!wp_mail($email, 'Your Fog Brain login code', $message)) {
		delete_transient('access-code-'.$random_number);
		wp_send_json_error('Could not send your login email. Try again later.', 503);
	}
	wp_send_json_success();
}

add_action( 'wp_ajax_nopriv_check_login_code', 'check_login_code_callback' );
add_action( 'wp_ajax_check_login_code', 'check_login_code_callback' );
function check_login_code_callback() {
	if (fogbrain_throttled('verify', $_SERVER['REMOTE_ADDR'] ?? '', 10)) {
		wp_send_json_error('Please wait up to 10 minutes before trying again.', 429);
	}
	$code = sanitize_text_field($_POST['login_code'] ?? '');
	$transient = get_transient( 'access-code-'.$code );
	if(!preg_match('/^[0-9]{6}$/D', $code) || !$transient
		|| get_transient('fog_latest_'.wp_hash(strtolower($transient))) !== $code
		|| !delete_transient('access-code-'.$code)) {
		echo json_encode(
			array(
				'code_status' => 'invalid',
			)
		);
		wp_die();
	} else {
		delete_transient('fog_latest_'.wp_hash(strtolower($transient)));
		$user = get_user_by('email',$transient);
		if($user === false) {
			// New user
			$username = strstr($transient, '@', true);
			$user_args = array(
				'user_login' => $transient,
				'user_email' => $transient,
				'user_pass' => wp_generate_password(24, true ),
				'display_name' => $username
			);
			$user_id = wp_insert_user($user_args);
			if( is_wp_error( $user_id ) ) {
				echo json_encode(
					array(
						'code_status' => 'valid',
						'user_status' => 'error',
						'error' => $user_id->get_error_message()
					)
				);
				wp_die();
			} else {
				//Log them in
				wp_set_auth_cookie( $user_id, true, is_ssl() );

				//create their post
				$post_args = array(
					'post_author' => $user_id,
					'post_title' => "$username",
					'post_type' => 'brain',
					'post_status' => 'publish'
				);
				$post_id = wp_insert_post($post_args, true);
				if( is_wp_error( $post_id ) ) {
					echo json_encode(
						array(
							'code_status' => 'valid',
							'user_status' => 'success',
							'post_status' => 'error',
							'error' => $post_id->get_error_message()
						)
					);
					wp_die();
				} else {
					add_user_meta($user_id,'user_profile_page',$post_id);
					echo json_encode(
						array(
							'code_status' => 'valid',
							'user_status' => 'success',
							'post_status' => 'success',
							'user_url' => get_the_permalink($post_id).'?registration=successful'
						)
					);
					wp_die();
				}
			}
		} else {
			//user exists
			wp_set_auth_cookie( $user->ID, 1, is_ssl() );
			$args = array(
				'author' => $user->ID,
				'post_type' => 'brain',
				'posts_per_page' => 1,
			);
			$author_posts = new WP_Query( $args );
			if( $author_posts->have_posts() ) {
				while( $author_posts->have_posts() ) {
					$author_posts->the_post();
					echo json_encode(
						array(
							'code_status' => 'valid',
							'user_status' => 'success',
							'post_status' => 'success',
							'user_url' => get_the_permalink(get_the_ID()).'?login-action=returning-user'
						)
					);
				}
				wp_reset_postdata();
				wp_die();
			}
			wp_send_json_error('Your profile is unavailable. Please contact support.', 409);
		}
	}
}

function fog_block_wp_admin() {
	if ( is_admin() && !defined('WP_CLI') && !defined('DOING_CRON') && ! current_user_can( 'administrator' ) && ! ( defined( 'DOING_AJAX' ) && DOING_AJAX ) ) {
		wp_redirect( get_bloginfo('url') .'/login' );
		exit;
	}
}
add_action( 'admin_init', 'fog_block_wp_admin' );
