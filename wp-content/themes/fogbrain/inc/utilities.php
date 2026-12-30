<?php
function fogbrain_zone($user) {
	try {
		return new DateTimeZone(get_user_meta($user,'timezone',true) ?: 'America/New_York');
	} catch (Exception $e) {
		return new DateTimeZone('America/New_York');
	}
}

function fogbrain_owned_profile() {
	$user = get_current_user_id();
	$profile = (int)get_user_meta($user,'user_profile_page',true);
	return $user && $profile && (int)get_post_field('post_author',$profile) === $user
		&& get_post_type($profile) === 'brain' ? $profile : 0;
}

add_action('template_redirect', 'fogbrain_export', 5);
function fogbrain_export() {
	if (!is_page('profile') || !isset($_GET['fog_export'])) return;
	$profile = fogbrain_owned_profile();
	$type = $_GET['fog_export'];
	if (!$profile || !in_array($type,['csv','json'],true)) wp_die('Unavailable', '', ['response'=>403]);
	check_admin_referer('fog_export');
	$rows = maybe_unserialize(get_post_meta($profile,'user_reminders',true)) ?: [];
	nocache_headers();
	header('X-Content-Type-Options: nosniff');
	header('Content-Disposition: attachment; filename="fogbrain-'.gmdate('Y-m-d').'.'.$type.'"');
	if ($type === 'json') {
		header('Content-Type: application/json; charset=UTF-8');
		echo wp_json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
	} else {
		header('Content-Type: text/csv; charset=UTF-8');
		fogbrain_write_csv(fopen('php://output','w'), $rows);
	}
	exit;
}

function fogbrain_write_csv($file, $rows) {
	$fields = ['phrase','original','date','date_text','date_precision','date_2','date_text_2','annual',
		'is_birthday','primary_subject','about_me','tag','note','public','email_7','email_1','email_0','email_weekly','push_7','push_1','push_0','push_weekly'];
	fputcsv($file, $fields, ',', '"', '');
	foreach ($rows as $row) {
		$values = [];
		foreach ($fields as $field) {
			$v = $row[$field] ?? '';
			if (is_bool($v)) $v = $v ? 'true' : 'false';
			$v = (string)$v;
			if (preg_match('/^\s*[=+@-]|^[\t\r\n]/', $v)) $v = "'".$v;
			$values[] = $v;
		}
		fputcsv($file, $values, ',', '"', '');
	}
}
