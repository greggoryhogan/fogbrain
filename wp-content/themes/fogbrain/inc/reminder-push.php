<?php
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\VAPID;
use Minishlink\WebPush\WebPush;

// Keep personalized pages and login codes out of SuperPWA's fetch cache.
add_filter('superpwa_sw_never_cache_urls', function ($list) {
	return $list.',/\/(?:login|profile|u)(?:\/|\?|$)/';
}, 99);

// Use the same registration and scope as the installed Home Screen app.
add_filter('superpwa_sw_template', function ($worker) {
	return $worker."\n;".file_get_contents(__DIR__.'/../js/push-worker.js')."\n";
});

function fogbrain_push_keys() {
	$autoload = __DIR__.'/../vendor/autoload.php';
	if (PHP_VERSION_ID < 80200 || !is_readable($autoload) || !extension_loaded('openssl')
		|| !extension_loaded('mbstring') || !extension_loaded('curl')) return null;
	try {
		require_once $autoload;
		if (defined('FOG_VAPID_PUBLIC_KEY') && defined('FOG_VAPID_PRIVATE_KEY')) {
			return ['publicKey'=>FOG_VAPID_PUBLIC_KEY, 'privateKey'=>FOG_VAPID_PRIVATE_KEY];
		}
		// Generate once on the host, never during a build or in browser code.
		$keys = get_option('fogbrain_vapid_keys');
		if (!$keys) {
			add_option('fogbrain_vapid_keys', VAPID::createVapidKeys(), '', false);
			$keys = get_option('fogbrain_vapid_keys');
		}
		return $keys;
	} catch (Throwable $e) {
		return null;
	}
}

function fogbrain_devices($user) {
	$devices = get_user_meta($user,'_fog_push_devices',true);
	return is_array($devices) ? $devices : [];
}

function fogbrain_push_panel() {
	$keys = fogbrain_push_keys();
	if (!$keys) {
		echo '<p>Push unavailable. Check PHP 8.2+, cURL, OpenSSL, mbstring and the theme vendor folder.</p>';
		return;
	}
	wp_enqueue_script('fogbrain-push', THEME_URI.'/js/push.js', ['fogbrain-main'], filemtime(__DIR__.'/../js/push.js'), true);
	?>
	<section class="fog-tools" id="push-panel" data-key="<?php echo esc_attr($keys['publicKey']); ?>">
		<h2>Push notifications</h2>
		<p>Enable this device, then choose Push on individual reminders. Reminder details and notes, including private ones, can appear on the lock screen. Disable before sharing this device.</p>
		<p role="status">Checking this device…</p>
		<button class="fog-button" type="button" id="push-toggle" hidden>Enable notifications</button>
		<button class="fog-button" type="button" id="push-test" hidden>Send test notification</button>
	</section>
	<?php
}

// Accept only recognized browser push services. Never forward a subscription to an arbitrary URL.
function fogbrain_valid_push($sub) {
	return is_array($sub) && is_string($sub['endpoint'] ?? null) && strlen($sub['endpoint']) <= 2048
		&& preg_match('~\Ahttps://(?:web\.push\.apple\.com|fcm\.googleapis\.com|updates\.push\.services\.mozilla\.com|[a-z0-9-]+\.notify\.windows\.com)/[a-zA-Z0-9_./:?=%&+\~-]+\z~D', $sub['endpoint'])
		&& is_string($sub['keys']['p256dh'] ?? null) && preg_match('/^B[A-Za-z0-9_-]{86}$/D',$sub['keys']['p256dh'])
		&& is_string($sub['keys']['auth'] ?? null) && preg_match('/^[A-Za-z0-9_-]{22}$/D',$sub['keys']['auth']);
}

add_action('wp_ajax_fogbrain_device', 'fogbrain_device');
function fogbrain_device() {
	check_ajax_referer('fogbrain_profile','nonce');
	$user = get_current_user_id();
	$profile = fogbrain_owned_profile();
	if (!$profile) wp_send_json_error('Please sign in again.',403);
	$sub = json_decode(wp_unslash($_POST['subscription'] ?? ''),true);
	if (!fogbrain_valid_push($sub)) wp_send_json_error('Unsupported push subscription.',400);
	$id = hash('sha256',$sub['endpoint']);
	$devices = fogbrain_devices($user);
	$action = $_POST['operation'] ?? '';
	$record = ['endpoint'=>$sub['endpoint'],'keys'=>['p256dh'=>$sub['keys']['p256dh'],'auth'=>$sub['keys']['auth']],'contentEncoding'=>'aes128gcm'];
	$enabled = ($devices[$id] ?? null) === $record;
	if ($action === 'status') wp_send_json_success($enabled);
	if ($action === 'test' && $enabled) {
		if (fogbrain_throttled('push-test',$user,6)) wp_send_json_error('Please wait before testing again.',429);
		$result = fogbrain_push_send($record, ['title'=>'Fog Brain','body'=>'Test notification · This device is ready for reminders.','url'=>get_permalink($profile)]);
		if ($result === 'expired') {
			unset($devices[$id]);
			update_user_meta($user,'_fog_push_devices',$devices);
		}
		fogbrain_log_delivery($profile, [], -1, $result === 'sent', 'push');
		if ($result !== 'sent') wp_send_json_error('Test failed. Disable and re-enable notifications on this device.',502);
		wp_send_json_success(true);
	}
	if ($action === 'enable') {
		if (!$enabled && count($devices) >= 10) wp_send_json_error('Device limit reached. Disable a previous device first.',400);
		$devices[$id] = $record;
	} elseif ($action === 'disable') {
		unset($devices[$id]);
	} else {
		wp_send_json_error('Refresh this page and try again.',400);
	}
	update_user_meta($user,'_fog_push_devices',$devices);
	if (fogbrain_devices($user) !== $devices) wp_send_json_error('Could not save this device.',500);
	wp_send_json_success(isset($devices[$id]));
}

function fogbrain_push_send($sub, $payload) {
	if (!fogbrain_valid_push($sub)) return 'expired';
	try {
		$keys = fogbrain_push_keys();
		if (!$keys) return 'failed';
		$keys['subject'] = defined('FOG_VAPID_SUBJECT') ? FOG_VAPID_SUBJECT : home_url('/');
		$client = new GuzzleHttp\Client(apply_filters('fogbrain_push_http_options', ['timeout'=>8,'connect_timeout'=>4,'allow_redirects'=>false]));
		$sender = new WebPush(['VAPID'=>$keys], ['TTL'=>3600], $client);
		$payload['fogbrain'] = true;
		$payload['body'] = mb_strcut($payload['body'],0,2400,'UTF-8');
		$report = $sender->sendOneNotification(Subscription::create($sub), wp_json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
		if ($report->isSubscriptionExpired()) return 'expired';
		return $report->isSuccess() ? 'sent' : 'failed';
	} catch (Throwable $e) {
		return 'failed';
	}
}

function fogbrain_push_payload($item,$event,$kind,$profile) {
	$title = fogbrain_alert_title($item);
	$when = $item['milestone'] ?? [7=>'In one week',1=>'Tomorrow',0=>'Today'][$kind];
	if (!empty($item['is_birthday']) && empty($item['annual'])) {
		$age = (int)$event->format('Y') - (int)substr(fogbrain_email_date($item),0,4);
		if ($age > 0) $title .= ' · Turning '.$age;
	}
	$note = trim(wp_strip_all_tags($item['note'] ?? ''));
	return [
		'title'=>'Fog Brain · '.$when,
		'body'=>$title."\n".$event->format('l, F j, Y').($note !== '' ? "\n".$note : ''),
		'url'=>get_permalink($profile).'#reminder-'.($item['email_id'] ?? fogbrain_row_token($item))
	];
}


function fogbrain_test_reminder_push($user, $profile, $item, $today, $event) {
	$devices = fogbrain_devices($user);
	if (!$devices) wp_send_json_error('Enable notifications on a device in Profile first.',400);
	if (fogbrain_throttled('push-test',$user,6)) wp_send_json_error('Please wait before testing again.',429);
	$item['milestone'] = 'Test reminder';
	$weekly = fogbrain_alert_event($item,'weekly',$today);
	if ($weekly) {
		$event = $weekly;
		$first = new DateTimeImmutable(fogbrain_email_date($item),$today->getTimezone());
		$weeks = intdiv($first->diff($event)->days,7);
		$item['milestone'] = 'Test · '.$weeks.($weeks === 1 ? ' week sober' : ' weeks sober');
	}
	$payload = fogbrain_push_payload($item,$event,-1,$profile);
	$sent = 0;
	foreach ($devices as $id=>$sub) {
		$result = fogbrain_push_send($sub,$payload);
		if ($result === 'sent') $sent++;
		if ($result === 'expired') {
			$current = fogbrain_devices($user);
			unset($current[$id]);
			update_user_meta($user,'_fog_push_devices',$current);
		}
		fogbrain_log_delivery($profile,$item,-1,$result === 'sent','push');
	}
	if (!$sent) wp_send_json_error('Test failed. Check your device in Profile.',502);
	wp_send_json_success('Test push accepted for '.$sent.' of '.count($devices).' devices.');
}
