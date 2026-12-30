<?php
function process_gpt_reminders($reminders, $author_id = null) {
	global $current_user;
	$timezone = fogbrain_zone($author_id ?: $current_user->ID);
	$is_my_page = true;
	if($author_id != null) {
		if($current_user->ID != $author_id) {
			$is_my_page = false;
		}
	}
	$today = new DateTimeImmutable('today', $timezone);
	$upcoming_reminders = [];
	foreach ($reminders as $index => $reminder) {
		if (!$is_my_page && $reminder['public'] !== 'true' && !current_user_can('administrator')) continue;
		foreach (['date','date_2'] as $key) {
			$info = normalize_reminder_date_field($reminder,$key,$timezone);
			if (!$info['has_day']) continue;
			$next = fogbrain_next_occurrence(substr($info['normalized'],5), $today);
			if (($next && $next <= $today->modify('+1 month')) ||
				(empty($reminder['annual']) && $info['normalized'] >= $today->format('Y-m-d'))) {
				$upcoming_reminders[] = $index;
				break;
			}
		}
	}
	$hasupcoming = !empty($upcoming_reminders);
	$reminders_html = '';

	$tags = array();
	foreach($reminders as $index => $reminder) {
		if($reminder['tag'] != '' && $reminder['tag'] != 'None' && ($reminder['public'] == 'true' || $is_my_page)) {
			if(!in_array($reminder['tag'],$tags)) {
				$tags[] = $reminder['tag'];
			}
		}
		if($hasupcoming && !in_array('Upcoming',$tags)) {
			$tags[] = 'Upcoming';
		}
	}
	//$reminders_html .= print_r($upcoming_reminders,true);
	$reminders_html .= '<div class="reminder-options">';
		if(!empty($tags)) {
			sort($tags);
			$reminders_html .= '<div class="reminder-tags">';
			$reminders_html .= '<div class="tag-btn" data-tag="All">All</div>';
			foreach($tags as $tag) {
				$reminders_html .= '<div class="tag-btn" data-tag="'.esc_attr($tag).'" onclick="gtag(\'event\',\'filter_reminders\');">'.esc_html($tag).'</div>';
			}
			$reminders_html .= '</div>';
		}

		$reminders_html .= '</div>';
	$privates = 0;
	$version = $is_my_page ? ' data-version="'.esc_attr(fogbrain_row_token($reminders)).'"' : '';
	$reminders_html .= '<div class="all-reminders"'.$version.'>';
		foreach($reminders as $index => $reminder) {
			if($reminder['public'] == 'true' || $is_my_page || current_user_can('administrator')) {
				//$reminders_html .= print_r($reminder, true);
				if($reminder['tag'] != '') {
					$tag = $reminder['tag'];
				} else {
					$tag = '';
				}
				if(in_array($index,$upcoming_reminders)) {
					$data_upcoming = "true";
				} else {
					$data_upcoming = "false";
				}
				$anchor = $is_my_page ? ' id="reminder-'.esc_attr($reminder['email_id'] ?? fogbrain_row_token($reminder)).'"' : '';
				$token = $is_my_page ? $anchor.' data-token="'.esc_attr(fogbrain_row_token($reminder)).'"' : '';
				$reminders_html .= '<div class="reminder"'.$token.' data-id="'.$index.'" data-tag="'.esc_attr($tag).'" data-upcoming="'.$data_upcoming.'">';
					if($is_my_page) {
						$reminders_html .= '<div class="handle"></div>';
					}
					$reminders_html .= '<div class="reminder-content">';
						if ($is_my_page && fogbrain_alerts_enabled($reminder)) {
							$reminders_html .= '<span class="alert-bell" role="img" aria-label="Notifications on" title="Notifications on"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4"/></svg></span>';
						}
						$reminders_html .= process_gpt_reminder($reminder, $timezone, $is_my_page);
						if ($is_my_page) {
							$reminders_html .= fogbrain_editor($reminder, $index);
							$reminders_html .= '<div class="public" id="'.esc_attr(fogbrain_email_anchor($reminder)).'">'.fogbrain_email_controls($reminder).'</div>';
						}
					$reminders_html .= '</div>';
					if($is_my_page) {
						$reminders_html .= '<div class="delete"></div>';
					}
				$reminders_html .= '</div>';
			}
			if($reminder['public'] != 'true' && !$is_my_page) {
				$privates++;
			}
		}
	$reminders_html .= '</div>';
	if($privates > 0) {
		$reminders_html .= '<div class="reminder">';
		if($privates == 1) {
			$reminders_html .= '<p class="private-reminder-ct">And <span>'.$privates.'</span> other private reminder.</p>';
		} else {
			$reminders_html .= '<p class="private-reminder-ct">And <span>'.$privates.'</span> other private reminders.</p>';
		}
		$reminders_html .= '</div>';
	}
	return $reminders_html;
}

function validDate($date, $format = 'Y-m-d') {
	if($date == '') {
		return false;
	}
	$date = date('Y-m-d', strtotime($date));
    $d = DateTime::createFromFormat($format, $date);
    // The Y ( 4 digits year ) returns TRUE for any integer with any number of digits so changing the comparison from == to === fixes the issue.
	return $d && $d->format($format) === $date;
}

/**
 * Normalize a reminder date field to cover:
 * - ISO (YYYY-MM-DD)
 * - Legacy strings ("July 3rd, 2022")
 * - Month/Year or Year only via date_text/date_precision
 */
function normalize_reminder_date_field(array $reminder, string $key, DateTimeZone $tz): array {
  if ($key === 'date' && !empty($reminder['annual'])) {
    $next = fogbrain_next_occurrence($reminder['annual'], new DateTimeImmutable('today', $tz));
    if ($next) $reminder['date'] = $next->format('Y-m-d');
  }
  $raw       = trim((string)($reminder[$key] ?? '')); // '2016-11-07' or 'July 3rd, 2022' or ''
  $textKey   = $key === 'date' ? 'date_text' : 'date_text_2';
  $text      = trim((string)($reminder[$textKey] ?? '')); // e.g., 'August 2004'
  $precision = strtolower((string)($reminder['date_precision'] ?? '')); // 'day'|'month'|'year'|'none'

  $repl      = ['spring','fall','winter','summer','autumn','monsoon'];
  $cleanRaw  = trim(str_ireplace($repl, '', str_replace(',', '', $raw)));
  $cleanText = trim(str_ireplace($repl, '', str_replace(',', '', $text)));

  $out = [
    'valid'      => false,
    'has_day'    => false,
    'normalized' => '',   // YYYY-MM-DD for math
    'display'    => '',   // Human display (F jS, Y) / (F, Y) / (Y)
    'month'      => null,
    'year'       => null,
    'is_today'   => false,
  ];

  $forceMonth = ($precision === 'month');
  $forceYear  = ($precision === 'year');

  // Month + Year via text (preferred if precision says so)
  if ($forceMonth && $cleanText !== '' &&
      preg_match('/^(Jan(?:uary)?|Feb(?:ruary)?|Mar(?:ch)?|Apr(?:il)?|May|Jun(?:e)?|Jul(?:y)?|Aug(?:ust)?|Sep(?:t|tember)?|Oct(?:ober)?|Nov(?:ember)?|Dec(?:ember)?)\s+(\d{4})$/i', $cleanText, $m)) {
    $monthNum = date('m', strtotime($m[1].' 1'));
    $yearNum  = (int)$m[2];
    $anchor   = sprintf('%04d-%02d-01', $yearNum, $monthNum);
    $ts       = strtotime($anchor);
    $out['valid']      = true;
    $out['has_day']    = false;
    $out['normalized'] = $anchor;
    $out['display']    = date('F, Y', $ts);
    $out['month']      = $monthNum;
    $out['year']       = (string)$yearNum;
    return $out;
  }

  // Year only via text
  if ($forceYear && $cleanText !== '' && preg_match('/^\d{4}$/', $cleanText)) {
    $anchor = $cleanText.'-01-01';
    $ts     = strtotime($anchor);
    $out['valid']      = true;
    $out['has_day']    = false;
    $out['normalized'] = $anchor;
    $out['display']    = (string)$cleanText;
    $out['month']      = null;
    $out['year']       = (string)$cleanText;
    return $out;
  }

  // Full ISO
  if ($cleanRaw !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $cleanRaw)) {
    $ts = strtotime($cleanRaw);
    if ($ts !== false) {
      $today = (new DateTimeImmutable('now', $tz))->format('Y-m-d');
      $out['valid']      = true;
      $out['has_day']    = true;
      $out['normalized'] = gmdate('Y-m-d', $ts);
      $out['display']    = date('F jS, Y', $ts);
      $out['month']      = date('m', $ts);
      $out['year']       = date('Y', $ts);
      $out['is_today']   = (date('Y-m-d', $ts) === $today);
      return $out;
    }
  }

  // Legacy full dates ("July 3rd 2022", "7 Nov 2016", "11/07/2016")
  if ($cleanRaw !== '') {
    $ts = strtotime($cleanRaw);
    if ($ts !== false) {
      $today = (new DateTimeImmutable('now', $tz))->format('Y-m-d');
      $out['valid']      = true;
      $out['has_day']    = true;
      $out['normalized'] = gmdate('Y-m-d', $ts);
      $out['display']    = date('F jS, Y', $ts);
      $out['month']      = date('m', $ts);
      $out['year']       = date('Y', $ts);
      $out['is_today']   = (date('Y-m-d', $ts) === $today);
      return $out;
    }
  }

  // Month+Year via text (fallback)
  if ($cleanText !== '' &&
      preg_match('/^(Jan(?:uary)?|Feb(?:ruary)?|Mar(?:ch)?|Apr(?:il)?|May|Jun(?:e)?|Jul(?:y)?|Aug(?:ust)?|Sep(?:t|tember)?|Oct(?:ober)?|Nov(?:ember)?|Dec(?:ember)?)\s+(\d{4})$/i', $cleanText, $m)) {
    $monthNum = date('m', strtotime($m[1].' 1'));
    $yearNum  = (int)$m[2];
    $anchor   = sprintf('%04d-%02d-01', $yearNum, $monthNum);
    $ts       = strtotime($anchor);
    $out['valid']      = true;
    $out['has_day']    = false;
    $out['normalized'] = $anchor;
    $out['display']    = date('F, Y', $ts);
    $out['month']      = $monthNum;
    $out['year']       = (string)$yearNum;
    return $out;
  }

  // Year via text (fallback)
  if ($cleanText !== '' && preg_match('/^\d{4}$/', $cleanText)) {
    $anchor = $cleanText.'-01-01';
    $ts     = strtotime($anchor);
    $out['valid']      = true;
    $out['has_day']    = false;
    $out['normalized'] = $anchor;
    $out['display']    = (string)$cleanText;
    $out['month']      = null;
    $out['year']       = (string)$cleanText;
    return $out;
  }

  return $out;
}


function process_gpt_reminder($reminder, $timezone = false, $is_my_page = false) {
	if ($timezone === false) {
		$timezone = new DateTimeZone('America/New_York');
	}

	// Normalize both dates (handles ISO, legacy strings, month/year, year-only)
	$info1 = normalize_reminder_date_field($reminder, 'date',   $timezone);
	$info2 = normalize_reminder_date_field($reminder, 'date_2', $timezone);

	$return  = '<div class="reminder-data">';

	// If we couldn't parse the first date at all, fall back to your no-date branch
	if (!$info1['valid']) {
		$return .= '<div class="phrase" data-month="1" data-year="1">';
			$phrase = $reminder['phrase'] ?? '';
			$phrase = esc_html($phrase);
			if (!empty($reminder['complement'])) {
				$reminder['complement'] = esc_html($reminder['complement']);
				$phrase = str_replace($reminder['complement'], '<span>'.$reminder['complement'].'</span>', $phrase);
			}
			if (substr($phrase, -1) === '.') $phrase = rtrim($phrase, '.');
			$return .= $phrase;
		$return .= '</div>';

		$return .= '<div class="detail">';
			$return .= '<div class="tags">';
				$placeholder = !empty($reminder['tag']) ? ' '.strtolower(str_replace(' ','-',str_replace(' & ','-',$reminder['tag']))) : 'placeholder';
				$return .= '<input type="text" value="'.esc_attr($reminder['tag'] ?? '').'" placeholder="Category" class="tag existing '.esc_attr($placeholder).'" />';
			$return .= '</div>';

			if (!empty($reminder['tag']) && $reminder['tag'] !== 'None') {
				$tag = strtolower(str_replace(' ','-',str_replace(' & ','-',$reminder['tag'])));
				$return .= '<span class="tag-icon '.esc_attr($tag).'"></span>';
			}

			$note = $reminder['note'] ?? '';
			$return .= '<div class="note" style="word-wrap: anywhere;">'.wp_kses_post($note).'</div>';

			$public = $reminder['public'] ?? 'true';
			if ($public === 'false') {
				$return .= '<div class="public-notice"><strong>PRIVATE</strong></div>';
			}
		$return .= '</div>';

		if ($is_my_page) {
			$checked = (($reminder['public'] ?? 'true') === 'true') ? 'checked="checked"' : '';
			$return .= '<div class="public"><label><input type="checkbox" class="public-val" '.$checked.' /> This reminder is public</label></div>';
		}

		$return .= '</div>';
		return $return;
	}

	// Build DateTime objects on the normalized anchors (handles month/year properly)
	$now     = new DateTimeImmutable('today', $timezone);
	$start   = DateTimeImmutable::createFromFormat('Y-m-d', $info1['normalized'], $timezone)->setTime(0,0);
	$hasRange = $info2['valid'] && $info2['normalized'] !== $info1['normalized'];
	$end     = $hasRange ? DateTimeImmutable::createFromFormat('Y-m-d', $info2['normalized'], $timezone)->setTime(0,0) : null;

	// Compute durations
	$span_or_elapsed = $hasRange ? $start->diff($end) : $start->diff($now);
	$sobriety = fogbrain_sobriety($reminder);
	$time = $sobriety && $info1['has_day'] && (!$hasRange || $info2['has_day']) && empty($reminder['annual'])
		? fogbrain_sobriety_duration($start, $end ?? $now)
		: get_timespan($span_or_elapsed, $reminder);
	if (!$info1['month'] && (!$hasRange || !$info2['month'])) {
		$years = abs((int)($end ?: $now)->format('Y') - (int)$info1['year']);
		$time = $years.($years === 1 ? ' year' : ' years');
	}

	// Data attributes for filters
	$month_attr = ($info1['has_day'] && $info1['month']) ? 'data-month="'.esc_attr($info1['month']).'"' : '';
	$year_attr  = $info1['year'] ? 'data-year="'.esc_attr($info1['year']).'"' : 'data-year=""';

	// Phrase (keeps your original wording rules)
	$return .= '<div class="phrase" '.$month_attr.' '.$year_attr.'>';
		if (!empty($reminder['annual'])) {
			$days = $span_or_elapsed->days;
			$when = $days === 0 ? 'today' : ($days === 1 ? 'tomorrow' : 'in '.$days.' days');
			$return .= esc_html($reminder['phrase']).' <span>'.$when.'</span>';
		} else if (!empty($reminder['primary_subject']) && (!empty($reminder['is_birthday']) || ($reminder['tag'] ?? '') === 'Birthdays')) {
			if (!empty($reminder['about_me'])) {
				$return .= "I am <span>$time old</span>";
			} else {
				$subject = esc_html(ucfirst($reminder['primary_subject'] ?? ''));
				$return .= $subject . ($hasRange ? " was " : " is ") . "<span>$time old</span>";
			}
		} else if ($hasRange) {
			$phrase = rtrim($reminder['phrase'] ?? '', '.');
			$phrase = preg_replace('/\s+(?:from|to)$/i', '', $phrase);
			$return .= esc_html($phrase);
			$return .= " for <span>$time</span>";
		} else {
			$phrase = rtrim($reminder['phrase'] ?? '', '.');
			$ongoing = strpos($reminder['tense'] ?? '', 'present perfect') === 0;
			if ($start <= $now && preg_match('/^(.+?) will be(?: (.+))?$/i',$phrase,$m)) {
				$plural = preg_match('/^(we|you|they)$| and /i',$m[1]);
				$verb = $start < $now ? ($plural ? 'were' : 'was') : ($plural ? 'are' : (strtolower($m[1]) === 'i' ? 'am' : 'is'));
				$phrase = trim("$m[1] $verb ".($m[2] ?? ''));
			}
			if ($start < $now) $phrase = preg_replace(['/\s(?:is|am)$/i','/\sare$/i'],[' was',' were'],$phrase);
			if ($start > $now) $phrase = preg_replace(['/\swas$/i','/\swere$/i'],[' is',' are'],$phrase);
			if ($ongoing) $phrase = preg_replace('/\s+(?:since|for)$/i', '', $phrase);
			$return .= esc_html($phrase);
			if ($info1['has_day'] && abs($span_or_elapsed->days) === 1 && !$ongoing && !$sobriety) {
				$return .= $start < $now ? ' <span>yesterday</span>' : ' <span>tomorrow</span>';
			}
			elseif (!$info1['month'] && $info1['year'] === $now->format('Y')) $return .= ' <span>this year</span>';
			elseif ($start == $now && $info1['has_day']) $return .= ' <span>today</span>';
			elseif (!$info1['has_day'] && !$span_or_elapsed->y && !$span_or_elapsed->m) $return .= ' in <span>'.esc_html($info1['display']).'</span>';
			elseif ($start > $now) $return .= " in <span>$time</span>";
			elseif ($ongoing) $return .= " for <span>$time</span>";
			else $return .= " <span>$time ago</span>";
		}
	$return .= '</div>';

	// Detail section (dates + extras)
	$return .= '<div class="detail">';

		// Tag icon
		if (!empty($reminder['tag']) && $reminder['tag'] !== 'None') {
			$tag = strtolower(str_replace(' ','-',str_replace(' & ','-',$reminder['tag'])));
			$return .= '<span class="tag-icon '.esc_attr($tag).'"></span>';
		}

		// Human-readable dates
		$return .= '<div class="detail-date">';
			$return .= esc_html($info1['display'] ?: ($reminder['date'] ?? ''));

			// If it's a range, show second date and ", X ago" from end to now
			if ($hasRange) {
				$return .= ' - ' . esc_html($info2['display'] ?: ($reminder['date_2'] ?? ''));
				$from_end_to_now = $end->diff($now);
				$time_2 = get_timespan($from_end_to_now, $reminder);
				if ($info2['has_day']) $return .= $end == $now ? ', today' : ($end > $now ? ', in '.$time_2 : ', '.$time_2.' ago');
			}

			if ($info1['is_today']) {
				$return .= ' <span class="is-today">Today</span>';
			}
		$return .= '</div>';

		// Tags input
		$placeholder = !empty($reminder['tag']) ? ' '.strtolower(str_replace(' ','-',str_replace(' & ','-',$reminder['tag']))) : 'placeholder';
		$return .= '<div class="tags"><input type="text" value="'.esc_attr($reminder['tag'] ?? '').'" placeholder="Category" class="tag existing '.esc_attr($placeholder).'" /></div>';

		// Note
		$return .= '<div class="note" style="word-wrap: anywhere;">'.wp_kses_post($reminder['note'] ?? '').'</div>';

		// Public marker
		$public = $reminder['public'] ?? 'true';
		if ($public === 'false') {
			$return .= '<div class="public-notice">&nbsp;&dash;&nbsp;<strong>PRIVATE</strong></div>';
		}

	$return .= '</div>'; // .detail

	// Public toggle
	if ($is_my_page) {
		$checked = (($reminder['public'] ?? 'true') === 'true') ? 'checked="checked"' : '';
		$return .= '<div class="public"><label><input type="checkbox" class="public-val" '.$checked.' /> This reminder is public</label></div>';
	}

	$return .= '</div>'; // .reminder-data
	return $return;
}


function fogbrain_sobriety_duration(DateTimeImmutable $start, DateTimeImmutable $end) {
	if ($end < $start) [$start, $end] = [$end, $start];
	$days = $start->diff($end)->days;
	if ($days <= 7) return $days . ($days === 1 ? ' day' : ' days');

	// Count from the original date, clipping a 29th–31st to a shorter month's last day.
	$months = 12 * ($end->format('Y') - $start->format('Y')) + $end->format('n') - $start->format('n');
	$anchor = $end->modify('first day of this month');
	if ($end->format('j') < min($start->format('j'), $end->format('t'))) {
		$months--;
		$anchor = $anchor->modify('-1 month');
	}
	if ($months >= 12) {
		$years = intdiv($months, 12);
		return $years . ($years === 1 ? ' year' : ' years');
	}

	$offset = min($start->format('j'), $anchor->format('t')) - 1;
	$days = $anchor->modify("+$offset days")->diff($end)->days;
	$parts = [];
	foreach (['month'=>$months, 'week'=>intdiv($days, 7), 'day'=>$days % 7] as $unit=>$count) {
		if ($count) $parts[] = $count.' '.$unit.($count === 1 ? '' : 's');
	}
	$last = array_pop($parts);
	return $parts ? implode(', ', $parts).' and '.$last : $last;
}

function get_timespan($time_calulation, $reminder) {
	if($time_calulation->y == 0) {
		if($time_calulation->m  > 0) {
			if($time_calulation->m == 1) {
				$time = "$time_calulation->m month";
			} else {
				$time = "$time_calulation->m months";
			}
		} else {
			if($time_calulation->d == 0 && $time_calulation->invert == 1) {
				$time = "today";
			} else if($time_calulation->d == 1 && $time_calulation->invert == 0) {
				$time = "1 day";
			} else if($time_calulation->d == 1) {
				$time = "$time_calulation->d day";
			} else {
				$time = "$time_calulation->d days";
			}
		}
	} else {
		if($time_calulation->y == 1) {
			if($reminder['tag'] == 'Birthdays') {
				//baby
				$months = $time_calulation->m + 12;
				$time = "$months months";
			} else {
				/*$months = round(($time_calulation->m / 12) * 2) / 2;
				if($months != 0) {
					$months = ltrim($months,'0');
					$time = "$time_calulation->y$months years";
				} else {
					$time = "$time_calulation->y year";
				}*/
				//$time = "$time_calulation->y year";
				$months = $time_calulation->m;
				$time = "$time_calulation->y year";
				if($months == 1) {
					$time .= ", $months month";
				} else if ($months) {
					$time .= ", $months months";
				}
			}
		} else {
			if($reminder['is_birthday']) {
				$time = "$time_calulation->y years";
			} else {
				/*$months = round(($time_calulation->m / 12) * 2) / 2;
				if($months != 0) {
					$months = ltrim($months,'0');
					$time = "$time_calulation->y$months years";
				} else {
					$time = "$time_calulation->y years";
				}*/
				$time = "$time_calulation->y years";
			}
		}
	}
	return $time;
}
