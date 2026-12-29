<?php
add_action('wp_ajax_update_reminder_categories', 'update_reminder_categories_callback');
function update_reminder_categories_callback() {
	check_ajax_referer('fogbrain_add', 'nonce');
	$user = get_current_user_id();
	$profile = fogbrain_owned_profile();
	if (!$profile) {
		wp_send_json(['error'=>1, 'message'=>'Please sign in again.']);
	}
	$previous = maybe_unserialize(get_post_meta($profile, 'user_reminders', true));
	$rows = wp_unslash($_POST['save'] ?? []);
	if (!is_array($previous) || !is_array($rows) || count($rows) !== (int)($_POST['count'] ?? -1)) {
		wp_send_json(['error'=>1, 'message'=>'Could not read all reminders. Please refresh and try again.']);
	}
	if (($_POST['version'] ?? '') !== fogbrain_row_token($previous)) {
		wp_send_json(['error'=>1,'message'=>'Your list changed. Please refresh before editing.']);
	}
	$updated = [];
	foreach ($rows as $row) {
		$id = (int)($row['id'] ?? -1);
		if (!isset($previous[$id]) || isset($updated[$id])
			|| ($row['token'] ?? '') !== fogbrain_row_token($previous[$id])) {
			wp_send_json(['error'=>1, 'message'=>'Reminders have changed. Refresh before editing.']);
		}
		$item = $previous[$id];
		$item['note'] = sanitize_text_field($row['note'] ?? '');
		$item['tag'] = sanitize_text_field($row['tag'] ?? '');
		$item['public'] = ($row['public'] ?? '') === 'true' ? 'true' : 'false';
		if (!empty($row['draft']) && is_array($row['draft'])) {
			$draft = array_map('sanitize_text_field', $row['draft']);
			$edit = fogbrain_from_draft($draft, fogbrain_zone($user), $item['note'], $item['public'], $item['tag']);
			if (fogbrain_duplicate($edit, array_diff_key($previous,[$id=>true])) && empty($_POST['allow_duplicate'])) {
				wp_send_json(['duplicate'=>true]);
			}
			$item = array_replace($item,$edit);
		}
		fogbrain_email_preferences($item, $row);
		if (!empty($row['draft']) && fogbrain_duplicate($item, $updated) && empty($_POST['allow_duplicate'])) {
			wp_send_json(['duplicate'=>true]);
		}
		$updated[$id] = $item;
	}
	// Preserve edits to retained rows when undoing a deletion.
	$restore = array_replace($previous, $updated);
	$updated = array_values($updated);
	if ($updated !== $previous && !update_post_meta($profile, 'user_reminders', wp_slash($updated), $previous)) {
		wp_send_json(['error'=>1, 'message'=>'Could not save changes. Refresh and try again.']);
	}
	$undo = '';
	if (count($updated) < count($previous)) {
		$undo = wp_generate_uuid4();
		set_transient('fog_undo_'.$user,['id'=>$undo,'before'=>$restore,'after'=>$updated,'profile'=>$profile],30);
	}
	wp_send_json(['reminders'=>process_gpt_reminders($updated, $user),'undo'=>$undo]);
}

function fogbrain_row_token($item) {
	return wp_hash(serialize($item));
}

add_action( 'wp_ajax_add_gpt_reminder', 'add_gpt_reminder_callback' );
function add_gpt_reminder_callback() {
    if (!is_user_logged_in()) {
        wp_send_json(['error' => 1, 'message' => 'Please sign in again to add a reminder.']);
    }
    if (!check_ajax_referer('fogbrain_add', 'nonce', false)) {
        wp_send_json(['error' => 1, 'message' => 'Please refresh the page and try again.']);
    }
    try {
        fogbrain_save_reminder();
    } catch (Throwable $e) {
        error_log(sprintf('Reminder failed: %s in %s:%d', get_class($e), basename($e->getFile()), $e->getLine()));
        wp_send_json(['error' => 1, 'message' => 'Could not confirm the save. Refresh your reminders before retrying.']);
    }
}

function fogbrain_from_draft($draft, $timezone, $note, $public, $tag) {
	$today = new DateTimeImmutable('today', $timezone);
	$annual = !empty($draft['annual']);
	$start = fogbrain_date($draft['start'] ?? '', $annual);
	$end = fogbrain_date($draft['end'] ?? '');
	$phrase = trim($draft['phrase'] ?? '');
	$subject = $annual ? '' : trim($draft['subject'] ?? '');
	if (!$annual && !empty($draft['birthday']) && $subject === '') {
		wp_send_json(['error'=>1,'message'=>'Enter a name for the birthday or choose My birthday.']);
	}
	if (!$phrase || ((!empty($draft['start']) || $annual || $subject) && !$start)
		|| (!empty($draft['end']) && (!$start || !$end || $annual))
		|| ($subject && !$annual && ($start[0] ?? '') !== 'day')) {
		wp_send_json(['error'=>1,'message'=>'Check the event and dates. Use a full birth date for age, or a month and day for yearly reminders.']);
	}
	$precision = $start[0] ?? 'none';
	$birthday = $subject !== '' && !$annual;
	if ($birthday && !$tag) $tag = 'Birthdays';
	$new_reminder = [
		'date' => $precision === 'day' ? $start[1] : '',
		'date_text' => in_array($precision,['month','year']) ? $start[1] : '',
		'date_precision' => $precision,
		'annual' => $annual ? $start[1] : '',
		'date_2' => ($end[0] ?? '') === 'day' ? $end[1] : '',
		'date_text_2' => in_array($end[0] ?? '', ['month','year']) ? $end[1] : '',
		'is_birthday' => $birthday, 'primary_subject' => $subject,
		'about_me' => strtolower($subject) === 'i', 'phrase' => $phrase,
		'tense' => preg_match('/\b(have|has) been\b/i',$phrase) ? 'present perfect' : 'unknown',
		'complement' => '', 'note' => $note, 'public' => $public === 'true' ? 'true' : 'false', 'tag' => $tag
	];

	$first = normalize_reminder_date_field($new_reminder,'date',$timezone);
	$last = normalize_reminder_date_field($new_reminder,'date_2',$timezone);
	if (($end && $last['normalized'] <= $first['normalized']) || ($birthday && $start[1] > $today->format('Y-m-d'))) {
		wp_send_json(['error'=>1,'message'=>'The end must follow the start. Birth dates cannot be in the future.']);
	}
	return $new_reminder;
}

function fogbrain_save_reminder() {
	global $current_user;

	// Basic sanitization
	$prompt = isset($_POST['prompt']) ? sanitize_text_field(wp_unslash($_POST['prompt'])) : '';
	$note   = isset($_POST['note'])   ? sanitize_text_field(wp_unslash($_POST['note']))   : '';
	$public = isset($_POST['public']) ? sanitize_text_field(wp_unslash($_POST['public'])) : '';
	$tag    = isset($_POST['tag'])    ? sanitize_text_field(wp_unslash($_POST['tag']))    : '';

	if ($prompt === '') {
		wp_send_json([
			'error' => 1,
			'message' => 'Empty prompt.'
		]);
	}

	$timezone = fogbrain_zone($current_user->ID);
	$today = new DateTimeImmutable('today', $timezone);
	if (isset($_POST['review']) && is_array($_POST['review'])) {
		$draft = array_map('sanitize_text_field', wp_unslash($_POST['review']));
	} else {
		$draft = fogbrain_interpret($prompt, $today);
		if (empty($draft['direct'])) wp_send_json(['error' => 0, 'preview' => $draft]);
	}

	$new_reminder = fogbrain_from_draft($draft, $timezone, $note, $public, $tag);
	$new_reminder['original'] = $prompt;
	fogbrain_email_preferences($new_reminder, $_POST);
	$profile_page_id = fogbrain_owned_profile();
	if (!$profile_page_id) wp_send_json(['error'=>1,'message'=>'Sign in to your own profile.']);
	$saved_reminders = get_post_meta($profile_page_id,'user_reminders',true);
	if ($saved_reminders === '') $saved_reminders = [];
	if (!is_array($saved_reminders)) wp_send_json(['error'=>1,'message'=>'Could not read your reminder list. Nothing was saved.']);
	$previous = $saved_reminders;
	if (fogbrain_duplicate($new_reminder,$saved_reminders) && empty($_POST['allow_duplicate'])) {
		wp_send_json(['duplicate'=>true,'preview'=>$draft,'error'=>0]);
	}
	array_unshift($saved_reminders, $new_reminder);
	$html = process_gpt_reminders($saved_reminders, $current_user->ID);
	if (!update_post_meta($profile_page_id, 'user_reminders', wp_slash($saved_reminders), $previous)) {
		wp_send_json(['error' => 1, 'message' => 'Could not save your reminder. Please try again.']);
	}

	wp_send_json([
		'error'    => 0,
		'reminders' => $html
	]);
}
