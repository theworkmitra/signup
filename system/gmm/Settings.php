<?php
/** GMM platform settings stored in the master database (secrets are encrypted). */
class GmmSettings {
	private static ?array $cache = null;

	private static function key(): string {
		return hash('sha256', 'gmm-settings|' . GmmProvision::conf()['secret'], true);
	}

	private static function isSecret(string $k): bool {
		return (bool)preg_match('/(_secret|_pass|_password)$/', $k);
	}

	private static function enc(string $v): string {
		$iv = random_bytes(12);
		$tag = '';
		$c = openssl_encrypt($v, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag);

		return 'enc:' . base64_encode($iv . $tag . $c);
	}

	private static function dec(string $v): string {
		$raw = base64_decode(substr($v, 4), true);

		if ($raw === false || strlen($raw) < 29) {
			return '';
		}

		$p = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));

		return $p === false ? '' : $p;
	}

	public static function all(): array {
		if (self::$cache !== null) {
			return self::$cache;
		}

		$out = [];

		foreach (GmmProvision::master()->query('SELECT `k`, `v` FROM `settings`')->fetch_all(MYSQLI_ASSOC) as $row) {
			$out[$row['k']] = strpos($row['v'], 'enc:') === 0 ? self::dec($row['v']) : $row['v'];
		}

		return self::$cache = $out;
	}

	public static function get(string $k, string $default = ''): string {
		$all = self::all();

		return $all[$k] ?? $default;
	}

	public static function set(string $k, string $v): void {
		if (!preg_match('/^[a-z0-9_]{2,60}$/', $k)) {
			throw new InvalidArgumentException('Bad setting name');
		}

		$m = GmmProvision::master();
		$store = self::isSecret($k) && $v !== '' ? self::enc($v) : $v;
		$stmt = $m->prepare('REPLACE INTO `settings` (`k`, `v`) VALUES (?, ?)');
		$stmt->bind_param('ss', $k, $store);
		$stmt->execute();

		self::$cache = null;
	}
}
