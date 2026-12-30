<?php
function fogbrain_interpret($prompt, $today) {
    $text = preg_replace('/[.]$/', '', $prompt);
    $base = ['phrase' => '', 'start' => '', 'end' => '', 'annual' => false, 'subject' => ''];
    if (preg_match('/^(.+?) (yesterday|today|tomorrow)$/i', $text, $m)) {
        $days = ['yesterday' => -1, 'today' => 0, 'tomorrow' => 1];
        return ['phrase' => $m[1], 'start' => $today->modify($days[strtolower($m[2])].' days')->format('Y-m-d')] + $base;
    }
    if (preg_match('/^(.+?) from (\d{4}) to (\d{4})$/i', $text, $m)) {
        return ['phrase' => $m[1], 'start' => $m[2], 'end' => $m[3]] + $base;
    }
    if (preg_match('/^(.+?) (?:in )?([a-z]+ \d{4})$/i', $text, $m) && fogbrain_date($m[2])) {
        return ['phrase' => $m[1], 'start' => $m[2]] + $base;
    }
    if (preg_match('/^(.+?\b(?:anniversary|birthday)) (?:is )?(?:on )?([a-z]+ \d{1,2})(?:st|nd|rd|th)?$/i', $text, $m)) {
        return ['phrase' => $m[1], 'start' => $m[2], 'annual' => true] + $base;
    }
    if (preg_match('/^(.+?) (?:on )?([a-z]+ \d{1,2}(?:st|nd|rd|th)?,? \d{4}|\d{4}-\d\d-\d\d|\d{1,2}\/\d{1,2}\/\d{4})$/i', $text, $m)) {
        $date = fogbrain_date($m[2]);
        $start = $date[1] ?? $m[2];
        if (preg_match('/^I (?:got (?:sober|married|engaged)|moved|graduated|retired)$/i', $m[1])) {
            return ['phrase' => $m[1], 'start' => $start, 'direct' => ($date[0] ?? '') === 'day' && $start < $today->format('Y-m-d')] + $base;
        }
        if (preg_match('/^(.+?) (?:was|were) born$/i', $m[1], $person)) {
            return ['phrase' => $m[1], 'start' => $start, 'subject' => $person[1]] + $base;
        }
        // Keep a single explicit date locally, without bypassing the review step.
        if (($date[0] ?? '') === 'day'
            && !preg_match('/\b(?:birthday|born|yesterday|today|tomorrow|\d{4})\b|\d{1,2}\/\d{1,2}|\b(?:to|through|until|and|since|from|by)$|[-–—]$/iu', $m[1])) {
            return ['phrase' => rtrim($m[1], ','), 'start' => $start] + $base;
        }
    }
    $response = get_chat_gpt_response($prompt, $today);
    if ($response['error']) {
        // Keep manual entry available even when extraction fails.
        return ['phrase' => $prompt, 'notice' => $response['message'].' You can enter the details below.'] + $base;
    }
    return $response['message'];
}

// Store only the precision the user supplied. Annual dates never imply a birth year.
function fogbrain_date($value, $annual = false) {
    $formats = $annual ? ['F j','M j','m-d'] : ['Y-m-d','n/j/Y','F j Y','M j Y','j F Y','j M Y','F Y','M Y','Y'];
    $value = preg_replace('/(\d)(st|nd|rd|th)\b/i', '$1', str_replace(',', '', trim($value)));
    foreach ($formats as $format) {
        $dt = DateTimeImmutable::createFromFormat('!'.$format.($annual ? ' Y' : ''), $value.($annual ? ' 2000' : ''));
        $errors = DateTimeImmutable::getLastErrors();
        if (!$dt || ($errors && ($errors['warning_count'] || $errors['error_count']))) continue;
        if ($annual) return ['annual', $dt->format('m-d')];
        if ((int)$dt->format('Y') < 1000) continue;
        if ($format === 'Y') return ['year', $dt->format('Y')];
        if (in_array($format, ['F Y','M Y'], true)) return ['month', $dt->format('F Y')];
        return ['day', $dt->format('Y-m-d')];
    }
    return null;
}

function fogbrain_next_occurrence($md, $today) {
    for ($year = (int)$today->format('Y'); $year <= (int)$today->format('Y') + 8; $year++) {
        $candidate = $today->setDate($year, (int)substr($md,0,2), (int)substr($md,3));
        if ($candidate >= $today && $candidate->format('m-d') === $md) return $candidate;
    }
    return null;
}
