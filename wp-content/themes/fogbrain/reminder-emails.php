<?php
// Run hourly so each profile follows its own local calendar, including DST.
add_action('init', 'fogbrain_schedule_emails');
function fogbrain_schedule_emails() {
	if (!wp_next_scheduled('fogbrain_email_check')) {
		wp_schedule_event(time(), 'hourly', 'fogbrain_email_check');
	}
}

add_action('switch_theme', function () {
	wp_clear_scheduled_hook('fogbrain_email_check');
});

function fogbrain_email_date($reminder) {
	if (!empty($reminder['annual'])) {
		$date = fogbrain_date($reminder['annual'], true);
		return $date ? '2000-'.$date[1] : null;
	}
	if (empty($reminder['date']) || ($reminder['date_precision'] ?? 'day') !== 'day') return null;
	// Older records may contain a written date. Never infer a missing day.
	$date = fogbrain_date($reminder['date']);
	return ($date[0] ?? '') === 'day' ? $date[1] : null;
}

function fogbrain_email_controls($reminder = []) {
	$html = '<fieldset class="email-options"><legend>Email me each year before the start date</legend>';
	foreach ([7 => '1 week before', 1 => '1 day before'] as $days => $label) {
		$checked = !empty($reminder['email_'.$days]) ? ' checked' : '';
		$html .= '<label><input type="checkbox" class="email-'.$days.'"'.$checked.'> '.$label.'</label>';
	}
	if ($reminder && current_user_can('manage_options')) {
		$html .= '<button type="button" class="send-test-email">Send Test</button><div role="status" class="test-email-status"></div>';
	}
	return $html.'</fieldset>';
}

function fogbrain_email_preferences(&$reminder, $fields) {
	foreach ([7, 1] as $days) {
		$reminder['email_'.$days] = ($fields['email_'.$days] ?? '') === '1';
	}
	if ($reminder['email_7'] || $reminder['email_1']) {
		if (!fogbrain_email_date($reminder)) {
			wp_send_json(['error'=>1, 'message'=>'Enter a specific start day or uncheck both email options.']);
		}
		if (empty($reminder['email_id'])) $reminder['email_id'] = wp_generate_uuid4();
	}
}

function fogbrain_email_anchor($reminder) {
	return 'notifications-'.($reminder['email_id'] ?? fogbrain_row_token($reminder));
}

add_action('wp_ajax_fogbrain_test_email', 'fogbrain_test_email');
function fogbrain_test_email() {
	check_ajax_referer('fogbrain_add', 'nonce');
	$user = wp_get_current_user();
	if (!current_user_can('manage_options')) {
		wp_send_json_error('Only administrators can send test emails.', 403);
	}
	$profile = (int)get_user_meta($user->ID, 'user_profile_page', true);
	if (!$profile || (int)get_post_field('post_author', $profile) !== (int)$user->ID) {
		wp_send_json_error('Please open your own reminder page.', 403);
	}
	$items = maybe_unserialize(get_post_meta($profile, 'user_reminders', true));
	$item = $items[(int)($_POST['id'] ?? -1)] ?? null;
	if (!$item || ($_POST['token'] ?? '') !== fogbrain_row_token($item)) {
		wp_send_json_error('This reminder has changed. Refresh and try again.', 409);
	}
	$start = fogbrain_email_date($item);
	if (!$start || !is_email($user->user_email)) {
		wp_send_json_error('Check the reminder date and your account email.', 400);
	}
	$zone = new DateTimeZone(get_user_meta($user->ID, 'timezone', true) ?: 'America/New_York');
	$today = new DateTimeImmutable('today', $zone);
	$event = fogbrain_next_occurrence(substr($start, 5), max($today, new DateTimeImmutable($start, $zone)));
	$html = fogbrain_email_html($item, $event, 0, $profile);
	if (!wp_mail($user->user_email, '[Test] Fog Brain reminder', $html, ['Content-Type: text/html; charset=UTF-8'])) {
		wp_send_json_error('WordPress could not send the test email.', 500);
	}
	wp_send_json_success('Test sent to '.$user->user_email.'.');
}

function fogbrain_email_html($reminder, $event, $days, $profile) {
	$url = esc_url(get_permalink($profile).'#'.fogbrain_email_anchor($reminder));
	$when = $days === 0 ? 'Test reminder' : ($days === 7 ? 'In one week' : 'Tomorrow');
	$reason = $days === 0 ? 'This test did not change your alerts.' : 'You chose to receive this email.';
	$date = esc_html($event->format('l, F j, Y'));
	$title = $reminder['phrase'] ?? '';
	if (!empty($reminder['is_birthday']) && !empty($reminder['primary_subject'])) {
		$title = !empty($reminder['about_me']) ? 'Your birthday' : $reminder['primary_subject'].'’s birthday';
	}
	$title = esc_html(wp_strip_all_tags($title) ?: 'Your reminder');
	return <<<HTML
<!doctype html>
<html lang="en"><body style="margin:0;background:#ecf5f4;font-family:Arial,sans-serif;color:#09262d">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:24px 12px">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;text-align:left">
<tr><td bgcolor="#007f7f" style="padding:30px;border-radius:18px 18px 0 0">
<div style="font-size:30px;font-weight:900;line-height:26px;color:#09262d;letter-spacing:-1px">FOG<br>BRAIN</div>
<p style="margin:32px 0 0;color:#fefe00;font-size:28px;font-weight:bold">$when</p></td></tr>
<tr><td bgcolor="#ffffff" style="padding:30px;border-radius:0 0 18px 18px">
<h1 style="margin:0 0 6px;font-size:24px;line-height:1.3;overflow-wrap:anywhere">$title</h1>
<p style="margin:0 0 24px;font-size:18px;color:#40575c">$date</p>
<a href="$url" style="display:inline-block;background:#ff5400;padding:14px 20px;border-radius:9px;color:#09262d;font-weight:bold;text-decoration:none">View reminder</a>
<p style="border-top:1px solid #d6e7e6;padding-top:18px;margin:28px 0 0;font-size:14px;line-height:1.6;color:#40575c">
$reason To change or stop these alerts, <a style="color:#006969" href="$url">edit your notification settings</a>, update the checkboxes and select <strong>Finish Editing</strong>.</p>
</td></tr></table></td></tr></table></body></html>
HTML;
}

add_action('fogbrain_email_check', 'fogbrain_check_emails');
function fogbrain_check_emails() {
	foreach (get_users(['meta_key'=>'user_profile_page', 'fields'=>['ID','user_email']]) as $user) {
		$profile = (int)get_user_meta($user->ID, 'user_profile_page', true);
		if (!$profile || get_post_status($profile) !== 'publish' || get_post_type($profile) !== 'brain'
			|| (int)get_post_field('post_author', $profile) !== (int)$user->ID || !is_email($user->user_email)) continue;
		try {
			$tz = new DateTimeZone(get_user_meta($user->ID, 'timezone', true) ?: 'America/New_York');
		} catch (Exception $e) {
			continue;
		}
		$now = new DateTimeImmutable('now', $tz);
		if ((int)$now->format('G') < 9) continue;
		$reminders = maybe_unserialize(get_post_meta($profile, 'user_reminders', true));
		if (!is_array($reminders)) continue;
		foreach ($reminders as $reminder) {
			fogbrain_send_due_email($reminder, $now, $profile, $user->user_email);
		}
	}
}

function fogbrain_send_due_email($reminder, $now, $profile, $recipient) {
	if (empty($reminder['email_id'])) return;
	$start = fogbrain_email_date($reminder);
	if (!$start) return;
	foreach ([7, 1] as $days) {
		if (empty($reminder['email_'.$days])) continue;
		$event = $now->modify("+$days days");
		if ($event->format('m-d') !== substr($start, 5) || $event->format('Y-m-d') < $start) continue;

		// Claim this occurrence before sending. Reordering the list keeps the same ID.
		$key = 'fogbrain_sent_'.$profile.'_'.$reminder['email_id'].'_'.$days.'_'.$event->format('Ymd');
		if (!add_option($key, 1, '', false)) continue;
		$subject = $days === 7 ? 'Fog Brain reminder for next week' : 'Fog Brain reminder for tomorrow';
		if (!wp_mail($recipient, $subject, fogbrain_email_html($reminder, $event, $days, $profile), ['Content-Type: text/html; charset=UTF-8'])) {
			delete_option($key);
			continue;
		}
		wp_schedule_single_event(time() + 3 * DAY_IN_SECONDS, 'fogbrain_clear_mail_receipt', [$key]);
	}
}

add_action('fogbrain_clear_mail_receipt', function ($key) {
	if (strpos($key, 'fogbrain_sent_') === 0) delete_option($key);
});
