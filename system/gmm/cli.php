<?php
/**
 * gmm-tenant: manage stores and the platform.
 *  create <sub> --name= --email= [--user=] --pass= [--theme=] [--plan=]
 *  list | stats | themes | plans | payments [sub]
 *  suspend|activate <sub> | delete <sub> --yes
 *  plan <sub> <plan> | extend <sub> <days> | expiry <sub> <YYYY-MM-DD|none>
 *  domain <sub> <domain> [--skipdns] | domain <sub> --remove
 *  cron | sync [sub] | template | hosts | nginx
 *  set <key> <value> | settings | mailtest <email> | platform-password [--set=..] | migrate-master
 */
if (PHP_SAPI !== 'cli') {
	exit;
}

require __DIR__ . '/Provision.php';

$args = $argv;
array_shift($args);

$command = $args[0] ?? 'help';
$pos = [];
$opt = [];

foreach (array_slice($args, 1) as $a) {
	if (preg_match('/^--([a-z]+)(?:=(.*))?$/', $a, $m)) {
		$opt[$m[1]] = $m[2] ?? '1';
	} else {
		$pos[] = $a;
	}
}

$sub = $pos[0] ?? '';

try {
	switch ($command) {
		case 'create':
			$r = GmmProvision::create(['sub' => $sub, 'name' => $opt['name'] ?? $sub, 'email' => $opt['email'] ?? '', 'user' => $opt['user'] ?? '', 'pass' => $opt['pass'] ?? '', 'theme' => $opt['theme'] ?? 'ecommerce', 'plan' => $opt['plan'] ?? (GmmProvision::conf()['default_plan'] ?? 'trial')]);

			echo "Store ready!\n  Store : {$r['url']}\n  Panel : {$r['admin']}\n  Login : {$r['user']}\n  Plan  : {$r['plan']}" . ($r['expires'] ? " (till {$r['expires']})" : '') . "\n  DB    : {$r['db']}\n";
			echo "Local par /etc/hosts line (ya gmm-hosts-sync): 127.0.0.1 {$r['host']}\n";
			break;

		case 'list':
			$rows = GmmProvision::listing();

			if (!$rows) {
				echo "Abhi koi store nahi hai.\n";
			}

			foreach ($rows as $r) {
				printf("%-12s %-10s %-9s %-11s %-12s %-24s %s\n", $r['sub'], $r['status'] . ($r['blocked'] ? '*' : ''), $r['plan'], $r['expires_at'] ?: 'no expiry', $r['theme'], $r['owner_email'], $r['store_name'] . ($r['custom_domain'] ? '  [' . $r['custom_domain'] . ']' : ''));
			}
			break;

		case 'stats':
			foreach (GmmProvision::stats() as $k => $v) {
				echo str_pad($k, 12) . $v . "\n";
			}
			break;

		case 'suspend':
		case 'activate':
			echo GmmProvision::setStatus($sub, $command === 'suspend' ? 'suspended' : 'active') ? "OK: $sub $command\n" : "Store nahi mila ya pehle se wahi status hai\n";
			break;

		case 'delete':
			if (empty($opt['yes'])) {
				exit("Ye store aur uska poora data hamesha ke liye hat jayega. Pakka ho to --yes lagao.\n");
			}

			GmmProvision::delete($sub);
			echo "Deleted: $sub\n";
			break;

		case 'plan':
			GmmProvision::setPlan($sub, (string)($pos[1] ?? ''));
			echo "OK: $sub plan = {$pos[1]}\n";
			break;

		case 'extend':
			echo "OK: $sub ab " . GmmProvision::extend($sub, (int)($pos[1] ?? 0)) . " tak chalega\n";
			break;

		case 'expiry':
			GmmProvision::setExpiry($sub, ($pos[1] ?? 'none') === 'none' ? null : $pos[1]);
			echo "OK: $sub expiry = " . ($pos[1] ?? 'none') . "\n";
			break;

		case 'domain':
			if (!empty($opt['remove'])) {
				GmmProvision::removeCustomDomain($sub);
				echo "OK: $sub ka custom domain hata diya\n";
			} else {
				echo 'OK: ' . GmmProvision::setCustomDomain($sub, (string)($pos[1] ?? ''), !empty($opt['skipdns'])) . " ab $sub par laga hai\n";
			}
			break;

		case 'plans':
			foreach (GmmProvision::plans() as $p) {
				printf("%-10s %-14s Rs %-6s %4d days  %s\n", $p['code'], $p['name'], $p['price'], $p['days'], $p['active'] ? 'active' : 'off');
			}
			break;

		case 'payments':
			foreach (GmmProvision::payments($sub, 50) as $p) {
				printf("%-5s %-12s %-9s Rs %-8s %-8s %-26s %s\n", $p['id'], $p['sub'], $p['plan'], number_format($p['amount'] / 100, 2), $p['status'], $p['order_id'], $p['paid_at'] ?: '-');
			}
			break;

		case 'cron':
			$r = GmmProvision::cron();
			echo "cron: {$r['suspended']} suspended, {$r['warned']} warned\n";
			break;

		case 'sync':
			$report = GmmProvision::sync($sub !== '' ? $sub : null);

			foreach ($report as $s => $n) {
				echo str_pad($s, 14) . "tables +{$n['tables']}  extensions +{$n['extensions']}  events {$n['events']}  settings +{$n['settings']}  permissions +{$n['permissions']}\n";
			}

			echo count($report) . " store(s) updated\n";
			break;

		case 'template':
			echo "Template ban raha hai (main store ki copy, saaf data ke saath)...\n";
			echo 'Done: ' . GmmProvision::buildTemplate() . "\n";
			break;

		case 'template-from':
                $theme = $pos[1] ?? '';
                echo "Base store '{$sub}' se template ban raha hai (theme: {$theme})...\n";
                echo 'Done: ' . GmmProvision::buildBaseTemplate($sub, $theme) . "\n";
                break;

        case 'rehost-urls':
			echo GmmProvision::rehostUrls() . " store(s) ke url update hue\n";
			break;

		case 'hosts':
			echo implode("\n", GmmProvision::hostsLines()) . "\n";
			break;

		case 'nginx':
			echo GmmProvision::nginxConf();
			break;

		case 'themes':
			foreach (GmmProvision::themes() as $code => $title) {
				echo "$code  ($title)\n";
			}
			break;

		case 'migrate-master':
			GmmProvision::migrateMaster();
			echo "master database taiyar\n";
			break;

		case 'set':
			GmmSettings::set($sub, (string)($pos[1] ?? ''));
			echo "OK: $sub saved\n";
			break;

		case 'settings':
			foreach (GmmSettings::all() as $k => $v) {
				echo str_pad($k, 26) . (preg_match('/(_secret|_pass|_password)$/', $k) ? ($v !== '' ? '********' : '') : $v) . "\n";
			}
			break;

		case 'mailtest':
			echo GmmMail::send($sub, 'GMM test email', '<p>Ye ek test email hai. Agar ye mil gayi to email sahi chal raha hai.</p>') ? "sent (transport: " . GmmSettings::get('mail_transport', 'log') . ")\n" : "failed (log dekho)\n";
			break;

		case 'platform-password':
			$pass = $opt['set'] ?? substr(bin2hex(random_bytes(8)), 0, 12);
			GmmSettings::set('platform_password_hash', password_hash($pass, PASSWORD_DEFAULT));
			echo "Platform admin password: $pass\n(Login: " . (GmmProvision::conf()['scheme'] ?? 'http') . '://' . GmmProvision::platformHost() . "/platform.php)\n";
			break;

		default:
			echo "Use: gmm-tenant create|list|stats|suspend|activate|delete|plan|extend|expiry|domain|plans|payments|cron|sync|template|hosts|nginx|themes|set|settings|mailtest|platform-password|migrate-master|rehost-urls\n";
	}
} catch (Throwable $e) {
	fwrite(STDERR, 'ERROR: ' . $e->getMessage() . "\n");
	exit(1);
}
