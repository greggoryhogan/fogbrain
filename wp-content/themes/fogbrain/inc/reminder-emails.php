<?php
add_filter('cron_schedules', function ($schedules) {
	$schedules['fog_quarter_hour'] = ['interval'=>900, 'display'=>'Fog Brain every 15 minutes'];
	return $schedules;
});
add_action('init', 'fogbrain_schedule_emails');
function fogbrain_schedule_emails() {
	$schedule = wp_get_schedule('fogbrain_email_check');
	if ($schedule !== 'fog_quarter_hour') {
		if ($schedule) wp_clear_scheduled_hook('fogbrain_email_check');
		wp_schedule_event(time(), 'fog_quarter_hour', 'fogbrain_email_check');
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

function fogbrain_delivery_hour($user) {
	$hour = get_user_meta($user, 'fog_delivery_hour', true);
	return is_numeric($hour) && $hour >= 0 && $hour < 24 ? (int)$hour : 9;
}

function fogbrain_sobriety($item) {
	return strcasecmp(trim($item['tag'] ?? ''),'Sobriety') === 0
		|| preg_match('/\b(sober|sobriety)\b/i',$item['phrase'] ?? '');
}

function fogbrain_alert_types() {
	return [7=>'1 week before',1=>'1 day before',0=>'On the day','weekly'=>'Weekly sobriety milestone'];
}

function fogbrain_alerts_enabled($item) {
	foreach (fogbrain_alert_types() as $kind=>$label) {
		if (!empty($item['email_'.$kind]) || !empty($item['push_'.$kind])) return true;
	}
	return false;
}

function fogbrain_receipt($item, $profile, $kind, $event, $device = '') {
	$key = 'fogbrain_sent_'.$profile.'_'.$item['email_id'].'_'.$kind.'_'.$event->format('Ymd');
	return $device ? $key.'_'.$device : $key;
}

// Calendar days, not seconds: a DST change must not move a milestone.
function fogbrain_alert_event($item, $kind, $today) {
	$start = fogbrain_email_date($item);
	if (!$start) return null;
	$first = new DateTimeImmutable($start, $today->getTimezone());
	if ($kind === 'weekly') {
		if (!fogbrain_sobriety($item) || !empty($item['annual']) || !empty($item['date_2']) || !empty($item['date_text_2'])) return null;
		$elapsed = $first->diff(max($today, $first))->days;
		$weeks = max(1, intdiv($elapsed + 6, 7));
		return $first->modify("+$weeks weeks");
	}
	return fogbrain_next_occurrence(substr($start,5), max($first, $today->modify("+$kind days")));
}

function fogbrain_next_alert($item, $user, $now) {
	if (empty($item['email_id']) || !fogbrain_alerts_enabled($item)) return null;
	$today = $now->setTime(0,0);
	$profile = get_user_meta($user, 'user_profile_page', true);
	$next = null;
	foreach (fogbrain_alert_types() as $kind=>$label) {
		if (empty($item['email_'.$kind]) && empty($item['push_'.$kind])) continue;
		$event = fogbrain_alert_event($item,$kind,$today);
		if (!$event) continue;
		$delay = (int)$kind;
		$send = $event->modify("-$delay days");
		if ($send == $today) {
			$pending = !empty($item['email_'.$kind]) && !get_option(fogbrain_receipt($item,$profile,$kind,$event));
			if (!empty($item['push_'.$kind])) {
				foreach (fogbrain_devices($user) as $device=>$sub) {
					if (!get_option(fogbrain_receipt($item,$profile,$kind,$event,$device))) $pending = true;
				}
			}
			if (!$pending) $send = fogbrain_alert_event($item,$kind,$today->modify('+1 day'))->modify("-$delay days");
		}
		$next = $next ? min($next,$send) : $send;
	}
	return $next ? $next->setTime(fogbrain_delivery_hour($user),0) : null;
}

function fogbrain_email_controls($reminder = []) {
	$html = $reminder
		? '<details class="email-options"><summary>Notifications</summary>'
		: '<fieldset class="email-options"><legend>Notifications</legend>';
	$html .= '<table><thead><tr><th>Timing</th><th>Email</th><th>Push</th></tr></thead><tbody>';
	foreach (fogbrain_alert_types() as $kind=>$label) {
		$weekly = $kind === 'weekly';
		$html .= '<tr'.($weekly ? ' class="sober-week"'.(fogbrain_sobriety($reminder) ? '' : ' hidden') : '').'><th scope="row">'.$label.'</th>';
		foreach (['email','push'] as $channel) {
			$checked = !empty($reminder[$channel.'_'.$kind]) ? ' checked' : '';
			$html .= '<td><input type="checkbox" aria-label="'.ucfirst($channel).' · '.$label.'" class="'.$channel.'-'.$kind.'"'.$checked.'></td>';
		}
		$html .= '</tr>';
	}
	$html .= '</tbody></table><small>Before and day-of alerts repeat each year.</small>';
	if (!fogbrain_devices(get_current_user_id())) {
		$html .= '<small>For push alerts, enable this device in <a href="'.esc_url(home_url('/profile/#push-panel')).'">Profile</a>.</small>';
	}
	if ($reminder && fogbrain_email_date($reminder) && current_user_can('manage_options')) {
		$html .= '<button type="button" class="send-test-email">Send Test Email</button> <button type="button" class="send-test-email send-test-push">Send Test Push</button><div role="status" class="test-email-status"></div>';
	}
	return $html.($reminder ? '</details>' : '</fieldset>');
}

function fogbrain_email_preferences(&$reminder, $fields) {
	foreach (fogbrain_alert_types() as $kind=>$label) {
		foreach (['email','push'] as $channel) {
			$key = $channel.'_'.$kind;
			if (isset($fields[$key]) || $channel === 'email') $reminder[$key] = ($fields[$key] ?? '') === '1';
		}
	}
	if (!empty($reminder['email_weekly']) || !empty($reminder['push_weekly'])) {
		if (!fogbrain_sobriety($reminder) || !empty($reminder['annual']) || !empty($reminder['date_2']) || !empty($reminder['date_text_2'])) {
			wp_send_json(['error'=>1,'message'=>'Weekly sobriety alerts need a full start date and no end date.']);
		}
	}
	if (fogbrain_alerts_enabled($reminder)) {
		if (!fogbrain_email_date($reminder)) {
			wp_send_json(['error'=>1, 'message'=>'Enter a specific start day or turn off notifications.']);
		}
		if (empty($reminder['email_id'])) $reminder['email_id'] = wp_generate_uuid4();
	}
}

function fogbrain_email_anchor($reminder) {
	return 'notifications-'.($reminder['email_id'] ?? fogbrain_row_token($reminder));
}

add_action('wp_ajax_fogbrain_test_email', 'fogbrain_test_email');
add_action('wp_ajax_fogbrain_test_push', 'fogbrain_test_email');
function fogbrain_test_email() {
	check_ajax_referer('fogbrain_add', 'nonce');
	$user = wp_get_current_user();
	if (!current_user_can('manage_options')) {
		wp_send_json_error('Only administrators can send test alerts.', 403);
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
	if (($_POST['action'] ?? '') === 'fogbrain_test_push') {
		fogbrain_test_reminder_push($user->ID, $profile, $item, $today, $event);
		return;
	}
	$html = fogbrain_email_html($item, $event, -1, $profile);
	if (!fogbrain_deliver($profile, $user->user_email, '[Test] Fog Brain reminder', $html, $item, -1)) {
		wp_send_json_error('WordPress could not send the test email.', 500);
	}
	wp_send_json_success('Test sent to '.$user->user_email.'.');
}

function fogbrain_alert_title($reminder) {
	$title = $reminder['phrase'] ?? '';
	if (!empty($reminder['is_birthday']) && !empty($reminder['primary_subject'])) {
		$title = !empty($reminder['about_me']) ? 'Your birthday' : $reminder['primary_subject'].'’s birthday';
	}
	return wp_strip_all_tags($title) ?: 'Your reminder';
}

function fogbrain_alert_date_label($reminder, $event) {
	$start = fogbrain_email_date($reminder);
	$original = $start ? new DateTimeImmutable($start, $event->getTimezone()) : $event;
	// Annual reminders use a placeholder year when only the month and day are known.
	return $original->format(empty($reminder['annual']) ? 'l, F j, Y' : 'F j');
}

function fogbrain_email_html($reminder, $event, $days, $profile) {
	$url = esc_url(get_permalink($profile).'#'.fogbrain_email_anchor($reminder));
	$when = $reminder['milestone'] ?? [-1=>'Test reminder', 7=>'In one week', 1=>'Tomorrow', 0=>'Today'][$days];
	$reason = $days === -1 ? 'This test did not change your alerts.' : 'You chose to receive this email.';
	$date = esc_html(fogbrain_alert_date_label($reminder, $event));
	$title = esc_html(fogbrain_alert_title($reminder));
	return <<<HTML
<!doctype html>
<html lang="en"><head>
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light dark">
<meta name="supported-color-schemes" content="light dark">
<style>
:root { color-scheme: light dark; supported-color-schemes: light dark; }
@media (prefers-color-scheme: dark) {
  .page { background-color:#102327 !important; }
  .card { background-color:#19363b !important; }
  .brand, .settings { color:#88eee6 !important; }
  .heading { color:#fefe00 !important; }
  .event { color:#f1faf9 !important; }
  .detail { color:#c2d9d9 !important; border-color:#507377 !important; }
  .button { background-color:#ff995e !important; color:#09262d !important; }
}
</style></head>
<body class="page" style="margin:0;background-color:#ecf5f4;font-family:Arial,sans-serif">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:24px 12px">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;text-align:left">
<tr><td class="card" bgcolor="#ffffff" style="background-color:#ffffff;padding:30px;border-radius:18px">
<div class="brand" style="font-size:30px;font-weight:900;line-height:27px;color:#006969;letter-spacing:-1px">FOG<br>BRAIN</div>
<p class="heading" style="margin:32px 0 18px;padding-left:12px;border-left:6px solid #fefe00;color:#09262d;font-size:28px;font-weight:bold">$when</p>
<h1 class="event" style="margin:0 0 6px;font-size:24px;line-height:1.3;color:#09262d;overflow-wrap:anywhere">$title</h1>
<p class="detail" style="margin:0 0 24px;font-size:18px;color:#40575c">$date</p>
<a class="button" href="$url" style="display:inline-block;background-color:#ac3900;padding:14px 20px;border-radius:9px;color:#ffffff;font-weight:bold;text-decoration:none">View reminder</a>
<p class="detail" style="border-top:1px solid #d6e7e6;padding-top:18px;margin:28px 0 0;font-size:14px;line-height:1.6;color:#40575c">
$reason To change or stop these alerts, <a class="settings" style="color:#006969" href="$url">edit your notification settings</a>, update the checkboxes and select <strong>Finish Editing</strong>.</p>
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
		if ((int)$now->format('G') < fogbrain_delivery_hour($user->ID)) continue;
		$reminders = maybe_unserialize(get_post_meta($profile, 'user_reminders', true));
		if (!is_array($reminders)) continue;
		foreach ($reminders as $reminder) {
			fogbrain_send_due_email($reminder, $now, $profile, $user->user_email, $user->ID);
		}
	}
}

function fogbrain_send_due_email($reminder, $now, $profile, $recipient, $user = 0) {
	if (empty($reminder['email_id'])) return;
	$today = $now->setTime(0,0);
	foreach (fogbrain_alert_types() as $kind=>$label) {
		if (empty($reminder['email_'.$kind]) && empty($reminder['push_'.$kind])) continue;
		$event = fogbrain_alert_event($reminder,$kind,$today);
		if (!$event || $event != $today->modify('+'.(int)$kind.' days')) continue;
		if ($kind === 'weekly') {
			$first = new DateTimeImmutable(fogbrain_email_date($reminder),$now->getTimezone());
			$weeks = intdiv($first->diff($today)->days,7);
			$reminder['milestone'] = $weeks.($weeks === 1 ? ' week sober' : ' weeks sober');
		}

		if (!empty($reminder['email_'.$kind])) {
			$key = fogbrain_receipt($reminder,$profile,$kind,$event);
			$subject = $kind === 'weekly' ? 'Fog Brain · Weekly milestone' : 'Fog Brain reminder for '.[7=>'next week',1=>'tomorrow',0=>'today'][$kind];
			fogbrain_claim_delivery($key, function () use ($profile,$recipient,$subject,$reminder,$event,$kind) {
				return fogbrain_deliver($profile,$recipient,$subject,fogbrain_email_html($reminder,$event,$kind,$profile),$reminder,$kind);
			});
		}
		if (empty($reminder['push_'.$kind]) || !$user) continue;
		$payload = fogbrain_push_payload($reminder,$event,$kind,$profile);
		foreach (fogbrain_devices($user) as $device=>$subscription) {
			$key = fogbrain_receipt($reminder,$profile,$kind,$event,$device);
			fogbrain_claim_delivery($key, function () use ($subscription,$payload,$profile,$reminder,$kind,$user,$device) {
				$result = fogbrain_push_send($subscription,$payload);
				if ($result === 'expired') {
					$devices = fogbrain_devices($user);
					unset($devices[$device]);
					update_user_meta($user,'_fog_push_devices',$devices);
				}
				fogbrain_log_delivery($profile,$reminder,$kind,$result === 'sent','push');
				return $result === 'sent';
			});
		}
	}
}

function fogbrain_claim_delivery($key, $send) {
	if (!add_option($key,1,'',false)) return;
	try {
		$sent = $send();
	} catch (Throwable $error) {
		$sent = false;
		error_log('Fog Brain delivery failed: '.get_class($error));
	}
	if (!$sent) delete_option($key);
	else wp_schedule_single_event(time()+3*DAY_IN_SECONDS, 'fogbrain_clear_mail_receipt', [$key]);
}

add_action('fogbrain_clear_mail_receipt', function ($key) {
	if (strpos($key, 'fogbrain_sent_') === 0) delete_option($key);
});


function fogbrain_deliver($profile, $recipient, $subject, $html, $item, $days) {
	$sent = wp_mail($recipient, $subject, $html, ['Content-Type: text/html; charset=UTF-8']);
	fogbrain_log_delivery($profile,$item,$days,$sent,'email');
	return $sent;
}

function fogbrain_log_delivery($profile,$item,$days,$sent,$channel) {
	$log = get_post_meta($profile, '_fog_mail_history', true) ?: [];
	array_unshift($log, ['time'=>time(), 'channel'=>$channel, 'id'=>$item['email_id'] ?? '', 'days'=>$days, 'sent'=>(bool)$sent]);
	update_post_meta($profile, '_fog_mail_history', array_slice($log,0,30));
}

function fogbrain_history($user, $profile) {
	$log = get_post_meta($profile, '_fog_mail_history', true);
	if (!$log) return '<p>No notification attempts yet.</p>';
	$names = [];
	foreach (get_post_meta($profile,'user_reminders',true) ?: [] as $row) {
		if (!empty($row['email_id'])) $names[$row['email_id']] = $row['phrase'];
	}
	$html = '<ol class="mail-history">';
	foreach ($log as $entry) {
		$kind = ['weekly'=>'Weekly milestone',-1=>'Test',0=>'Day of',1=>'Day before',7=>'Week before'][$entry['days']];
		$label = $names[$entry['id']] ?? 'Reminder';
		$channel = ($entry['channel'] ?? '') === 'push' ? 'Push' : 'Email';
		$status = $entry['sent'] ? 'Accepted' : 'Failed';
		$html .= '<li><strong>'.esc_html($label).'</strong><br>'.esc_html(wp_date('M j, Y g:i a T',$entry['time'],fogbrain_zone($user)))." · $channel · $kind · $status</li>";
	}
	return $html.'</ol>';
}
