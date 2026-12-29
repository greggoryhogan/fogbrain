<?php
function fogbrain_birthday_fields($group, $subject = '', $annual = false) {
	$enabled = $subject !== '';
	$other = $enabled && strcasecmp($subject, 'I') !== 0;
	$name = 'birthday-'.esc_attr($group);
	$html = '<div class="birthday-fields"'.($annual ? ' hidden' : '').'>';
	$html .= '<label><input class="birthday-toggle" type="checkbox"'.($enabled ? ' checked' : '').'> This is a birthday</label>';
	$html .= '<div class="birthday-options"'.($enabled ? '' : ' hidden').'>';
	$html .= '<label><input type="radio" name="'.$name.'" value="self"'.($other ? '' : ' checked').'> My birthday</label>';
	$html .= '<label><input type="radio" name="'.$name.'" value="other"'.($other ? ' checked' : '').'> Someone else’s birthday</label>';
	$html .= '<label class="birthday-person"'.($other ? '' : ' hidden').'>Name<input type="text" class="birthday-name" value="'.esc_attr($other ? $subject : '').'"></label>';
	return $html.'<p>Include the birth year to show age.</p></div></div>';
}

function fogbrain_editor($item, $index) {
	$annual = !empty($item['annual']);
	$birth = !empty($item['is_birthday']) || ($item['tag'] ?? '') === 'Birthdays';
	$start = $annual ? $item['annual'] : (($item['date'] ?? '') ?: ($item['date_text'] ?? ''));
	$end = ($item['date_2'] ?? '') ?: ($item['date_text_2'] ?? '');
	$subject = $birth && !$annual ? (!empty($item['about_me']) ? 'I' : ($item['primary_subject'] ?? '')) : '';
	$html = '<details class="row-editor"><summary>Edit event and dates</summary>';
	if (!empty($item['original'])) $html .= '<p>Originally entered · '.esc_html($item['original']).'</p>';
	$html .= '<p>Use 2026-12-04, August 2016 or 2016. For yearly events use June 12.</p>';
	foreach (['phrase'=>['Event',$item['phrase'] ?? ''],'start'=>['Start',$start],
		'end'=>['End (optional)',$end]] as $field=>$entry) {
		$html .= '<label>'.$entry[0].'<input type="text" data-field="'.$field.'" value="'.esc_attr($entry[1]).'"></label>';
	}
	$html .= '<label><input type="checkbox" data-field="annual"'.($annual ? ' checked' : '').'> Repeat yearly without a year</label>';
	return $html.fogbrain_birthday_fields('row-'.$index,$subject,$annual).'</details>';
}

function fogbrain_categories() {
	return ['Birthdays'=>'birthday|born','Sobriety'=>'sober|sobriety','Work'=>'job|work|hired|promotion|retired',
		'Travel'=>'trip|vacation|flew|visited','Pets'=>'dog|cat|puppy|kitten','Special Events'=>'anniversary|wedding|married|engaged',
		'Accomplishments'=>'graduated|won|finished'];
}

function fogbrain_duplicate($item, $others) {
	foreach ($others as $other) {
		if (strcasecmp(trim($item['phrase']),trim($other['phrase'] ?? '')) !== 0) continue;
		foreach (['date','date_2','annual','date_text','date_text_2'] as $key) {
			if (($item[$key] ?? '') !== ($other[$key] ?? '')) continue 2;
		}
		return true;
	}
	return false;
}

add_action('wp_ajax_fogbrain_undo', 'fogbrain_undo');
function fogbrain_undo() {
	check_ajax_referer('fogbrain_add','nonce');
	$user = get_current_user_id();
	$profile = fogbrain_owned_profile();
	$key = 'fog_undo_'.$user;
	$undo = get_transient($key);
	if (!$profile || !$undo || $undo['id'] !== ($_POST['undo'] ?? '') || $undo['profile'] !== $profile) {
		wp_send_json_error('Undo expired.',409);
	}
	$current = get_post_meta($profile,'user_reminders',true);
	if ($current !== $undo['after'] || !update_post_meta($profile,'user_reminders',wp_slash($undo['before']),$current)) {
		wp_send_json_error('The list changed. No reminders were overwritten.',409);
	}
	delete_transient($key);
	wp_send_json_success(process_gpt_reminders($undo['before'],$user));
}
