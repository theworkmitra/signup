<?php
/** GMM mail: smtp, php mail(), or a log folder (local testing). Never throws. */
class GmmMail {
	public static function send(string $to, string $subject, string $html): bool {
		try {
			if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
				return false;
			}

			$transport = GmmSettings::get('mail_transport', 'log');
			$from = GmmSettings::get('mail_from', 'no-reply@' . GmmProvision::conf()['main_domain']);
			$name = GmmSettings::get('mail_from_name', 'GMM');

			$subject = preg_replace('/[\r\n]+/', ' ', $subject);
			$headers = "MIME-Version: 1.0\r\nContent-Type: text/html; charset=UTF-8\r\nFrom: " . preg_replace('/[\r\n<>]+/', '', $name) . ' <' . $from . ">\r\nTo: " . $to . "\r\nSubject: =?UTF-8?B?" . base64_encode($subject) . "?=\r\nDate: " . date('r') . "\r\n";

			if ($transport === 'smtp') {
				return self::smtp($from, $to, $headers, $html);
			}

			if ($transport === 'mail') {
				return @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $html, "MIME-Version: 1.0\r\nContent-Type: text/html; charset=UTF-8\r\nFrom: " . $from);
			}

			$dir = GmmProvision::root() . 'system/storage/tenants/_mail';
			@mkdir($dir, 0775, true);

			return file_put_contents($dir . '/' . date('Ymd_His') . '_' . substr(md5($to . $subject . microtime()), 0, 6) . '.eml', $headers . "\r\n" . $html) !== false;
		} catch (Throwable $e) {
			error_log('GMM mail: ' . $e->getMessage());

			return false;
		}
	}

	private static function read($fp): string {
		$all = '';

		while (($line = fgets($fp, 515)) !== false) {
			$all .= $line;

			if (strlen($line) < 4 || $line[3] === ' ') {
				break;
			}
		}

		return $all;
	}

	private static function cmd($fp, string $c, string $expect): string {
		fwrite($fp, $c . "\r\n");
		$r = self::read($fp);

		if (strpos($r, $expect) !== 0) {
			throw new RuntimeException('SMTP: ' . trim($r));
		}

		return $r;
	}

	private static function smtp(string $from, string $to, string $headers, string $body): bool {
		$host = GmmSettings::get('smtp_host');
		$port = (int)GmmSettings::get('smtp_port', '587');
		$secure = GmmSettings::get('smtp_secure', 'tls');
		$user = GmmSettings::get('smtp_user');
		$pass = GmmSettings::get('smtp_pass');

		$fp = @stream_socket_client(($secure === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port, $errno, $errstr, 10);

		if (!$fp) {
			throw new RuntimeException('SMTP connect: ' . $errstr);
		}

		stream_set_timeout($fp, 15);

		if (strpos(self::read($fp), '220') !== 0) {
			throw new RuntimeException('SMTP greeting failed');
		}

		$me = gethostname() ?: 'localhost';

		self::cmd($fp, 'EHLO ' . $me, '250');

		if ($secure === 'tls') {
			self::cmd($fp, 'STARTTLS', '220');

			if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
				throw new RuntimeException('SMTP TLS failed');
			}

			self::cmd($fp, 'EHLO ' . $me, '250');
		}

		if ($user !== '') {
			self::cmd($fp, 'AUTH LOGIN', '334');
			self::cmd($fp, base64_encode($user), '334');
			self::cmd($fp, base64_encode($pass), '235');
		}

		self::cmd($fp, 'MAIL FROM:<' . $from . '>', '250');
		self::cmd($fp, 'RCPT TO:<' . $to . '>', '250');
		self::cmd($fp, 'DATA', '354');

		$data = $headers . "\r\n" . preg_replace('/^\./m', '..', str_replace(["\r\n", "\r"], "\n", $body));
		fwrite($fp, str_replace("\n", "\r\n", $data) . "\r\n.\r\n");

		if (strpos(self::read($fp), '250') !== 0) {
			throw new RuntimeException('SMTP data rejected');
		}

		fwrite($fp, "QUIT\r\n");
		fclose($fp);

		return true;
	}

	private static function wrap(string $title, string $body): string {
		return '<div style="font-family:Segoe UI,Arial,sans-serif;max-width:560px;margin:auto;border:1px solid #e3e3e3;border-radius:16px;overflow:hidden"><div style="background:#000;color:#2aa5ff;padding:16px 22px;font-size:22px;font-weight:700;font-style:italic">gmm</div><div style="padding:22px"><h2 style="margin-top:0">' . htmlspecialchars($title) . '</h2>' . $body . '<p style="color:#888;font-size:12px;margin-top:24px">Is email ka jawab dene ki zarurat nahi.</p></div></div>';
	}

	public static function welcome(array $s): bool {
		$exp = !empty($s['expires']) ? '<p>Aapka plan <b>' . htmlspecialchars($s['plan']) . '</b> hai, <b>' . htmlspecialchars($s['expires']) . '</b> tak chalega.</p>' : '';

		return self::send($s['email'], 'Welcome! Aapka store taiyar hai', self::wrap('Welcome to ' . $s['name'], '<p>Aapka online store taiyar hai.</p><p><b>Store:</b> <a href="' . $s['url'] . '">' . $s['url'] . '</a><br><b>Panel:</b> <a href="' . $s['admin'] . '">' . $s['admin'] . '</a><br><b>Username:</b> ' . htmlspecialchars($s['user']) . '</p>' . $exp));
	}

	public static function receipt(array $p): bool {
		return self::send($p['email'], 'Payment mil gaya', self::wrap('Payment receipt', '<p>Store <b>' . htmlspecialchars($p['sub']) . '</b> ke liye Rs ' . number_format($p['amount'] / 100, 2) . ' ka payment mil gaya.</p><p>Plan: <b>' . htmlspecialchars($p['plan']) . '</b><br>Ab ye store <b>' . htmlspecialchars($p['expires']) . '</b> tak chalega.</p><p style="color:#888">Order: ' . htmlspecialchars($p['order_id']) . '</p>'));
	}

	public static function warning(array $s, int $days, string $payUrl): bool {
		return self::send($s['owner_email'], 'Aapka plan ' . $days . ' din me khatam ho raha hai', self::wrap('Plan khatam hone wala hai', '<p>Store <b>' . htmlspecialchars($s['store_name']) . '</b> ka plan <b>' . htmlspecialchars((string)$s['expires_at']) . '</b> ko khatam hoga.</p><p><a href="' . $payUrl . '" style="background:#222;color:#fff;padding:10px 18px;border-radius:8px;text-decoration:none">Renew karo</a></p>'));
	}

	public static function suspended(array $s, string $payUrl): bool {
		return self::send($s['owner_email'], 'Aapka store band kar diya gaya hai', self::wrap('Account suspended', '<p>Store <b>' . htmlspecialchars($s['store_name']) . '</b> ka plan khatam ho gaya, isliye store abhi band hai. Aapka data surakshit hai.</p><p><a href="' . $payUrl . '" style="background:#222;color:#fff;padding:10px 18px;border-radius:8px;text-decoration:none">Pay Now</a></p>'));
	}
}
