<?php
/**
 * GMM multi-store: create / suspend / delete stores. Used by signup.php and cli.php.
 * Every store = its own database (store_<sub>), own DB user, own image and storage folder.
 */
require_once __DIR__ . '/Settings.php';
require_once __DIR__ . '/Mail.php';

class GmmProvision {
	public static array $reserved = ['www', 'admin', 'administrator', 'controlpanel', 'panel', 'estore', 'mail', 'smtp', 'ftp', 'api', 'master', 'template', 'tpl', 'root', 'support', 'help', 'static', 'cdn', 'ns1', 'ns2', 'mysql', 'ssh', 'localhost', 'signup', 'platform', 'default', 'tenants', 'app', 'backend', 'dashboard', 'login', 'logout', 'billing', 'pay', 'payment', 'webhook', 'ovaam', 'webmail', 'imap', 'pop', 'mx'];

	/** Store owners must never get these: they could run code on the shared server. */
	public static array $blocked = ['marketplace/installer', 'marketplace/modification', 'marketplace/startup', 'marketplace/event', 'marketplace/cron', 'marketplace/marketplace', 'design/theme', 'tool/backup', 'common/developer', 'user/api'];

	public static function root(): string {
		return dirname(__DIR__, 2) . '/';
	}

	public static function conf(): array {
		static $conf = null;

		return $conf ??= require __DIR__ . '/conf.php';
	}

	public static function dbPass(string $sub): string {
		return substr(hash_hmac('sha256', 'db|' . $sub, self::conf()['secret']), 0, 24);
	}

	public static function validateSub(string $sub): ?string {
		if (!preg_match('/^[a-z][a-z0-9]{2,23}$/', $sub)) {
			return 'Store address me sirf chhote letters aur numbers (3 se 24) ho sakte hain, aur pehla akshar letter hona chahiye.';
		}

		if (in_array($sub, self::$reserved, true)) {
			return 'Ye naam reserved hai, koi aur naam chuno.';
		}

		return null;
	}

	public static function themes(): array {
		$list = [];

		foreach (glob(self::root() . 'catalog/view/theme/*', GLOB_ONLYDIR) ?: [] as $dir) {
			$code = basename($dir);

			if ($code === 'default') {
				continue;
			}

			$title = ucfirst($code);
			$lang = self::root() . 'extension/gmm/admin/language/en-gb/theme/' . $code . '.php';

			if (is_file($lang) && preg_match("/heading_title'\]\s*=\s*'([^']+)'/", (string)file_get_contents($lang), $m)) {
				$title = $m[1];
			}

			$list[$code] = $title;
		}

		ksort($list);

		return $list;
	}

	public static function prov(): mysqli {
		mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

		$c = self::conf()['prov'];
		$db = new mysqli($c['host'], $c['user'], $c['pass']);
		$db->set_charset('utf8mb4');

		return $db;
	}

	/** One shared connection (a temporary connection object would be closed while a prepared statement still needs it). */
	public static function master(): mysqli {
		static $db = null;

		if ($db === null) {
			$db = self::prov();
			$db->select_db(self::conf()['master']['db']);
		}

		return $db;
	}

	private static function run(string $cmd, array $env = [], ?string $stdin = null, ?string $stdout = null): void {
		$spec = [
			0 => $stdin ? ['file', $stdin, 'r'] : ['pipe', 'r'],
			1 => $stdout ? ['file', $stdout, 'w'] : ['pipe', 'w'],
			2 => ['pipe', 'w']
		];

		$process = proc_open($cmd, $spec, $pipes, null, array_merge(getenv() ?: [], $env));

		if (!is_resource($process)) {
			throw new RuntimeException('Command could not be started');
		}

		if (isset($pipes[0])) {
			fclose($pipes[0]);
			unset($pipes[0]);
		}

		$out = isset($pipes[1]) ? stream_get_contents($pipes[1]) : '';
		$err = stream_get_contents($pipes[2]);

		foreach ($pipes as $pipe) {
			fclose($pipe);
		}

		if (proc_close($process) !== 0) {
			throw new RuntimeException(trim($err) ?: trim($out) ?: 'Command failed');
		}
	}

	private static function mysqlCmd(string $bin, array $c, string $extra = ''): string {
		return $bin . ' -h' . escapeshellarg($c['host']) . ' -u' . escapeshellarg($c['user']) . ' ' . $extra;
	}

	private static function setting(mysqli $db, string $p, string $key, string $value, string $code = 'config'): void {
		$k = $db->real_escape_string($key);

		$db->query("DELETE FROM `{$p}setting` WHERE `store_id` = '0' AND `key` = '" . $k . "'");
		$db->query("INSERT INTO `{$p}setting` SET `store_id` = '0', `code` = '" . $db->real_escape_string($code) . "', `key` = '" . $k . "', `value` = '" . $db->real_escape_string($value) . "', `serialized` = '0'");
	}

	private static function rrmdir(string $dir): void {
		if (is_link($dir) || is_file($dir)) {
			@unlink($dir);

			return;
		}

		if (!is_dir($dir)) {
			return;
		}

		foreach (scandir($dir) ?: [] as $item) {
			if ($item !== '.' && $item !== '..') {
				self::rrmdir($dir . '/' . $item);
			}
		}

		@rmdir($dir);
	}

	/** Forget cached host lookups (after create, suspend, activate, delete). */
	public static function forget(): void {
		foreach (glob(self::root() . 'system/storage/tenants/_cache/*.json') ?: [] as $file) {
			@unlink($file);
		}
	}

	/** Create a complete new store. Returns urls + login. */
	public static function create(array $o): array {
		$conf = self::conf();
		$p = $conf['prefix'];

		$sub = strtolower(trim((string)($o['sub'] ?? '')));
		$name = trim(str_replace(['<', '>'], '', strip_tags((string)($o['name'] ?? ''))));
		$email = trim((string)($o['email'] ?? ''));
		$user = trim((string)($o['user'] ?? '')) ?: $sub;
		$pass = (string)($o['pass'] ?? '');
		$passHash = (string)($o['pass_hash'] ?? '');
		$clientId = (int)($o['client_id'] ?? 0);
		$theme = (string)($o['theme'] ?? 'ecommerce');
		$ip = substr((string)($o['ip'] ?? 'cli'), 0, 45);
		$plan = (string)($o['plan'] ?? ($conf['default_plan'] ?? 'trial'));

		if ($error = self::validateSub($sub)) {
			throw new InvalidArgumentException($error);
		}

		if (mb_strlen($name) < 2 || mb_strlen($name) > 80) {
			throw new InvalidArgumentException('Store ka naam 2 se 80 akshar ka hona chahiye.');
		}

		if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
			throw new InvalidArgumentException('Sahi email daalo.');
		}

		if (!preg_match('/^[A-Za-z0-9._-]{3,30}$/', $user)) {
			throw new InvalidArgumentException('Username 3 se 30 akshar ka ho (letters, numbers, . _ -).');
		}

		if ($passHash === '' && (strlen($pass) < 8 || strlen($pass) > 100)) {
			throw new InvalidArgumentException('Password kam se kam 8 akshar ka hona chahiye.');
		}

		if (!isset(self::themes()[$theme])) {
			throw new InvalidArgumentException('Ye theme maujood nahi hai.');
		}

		$planInfo = self::planInfo($plan);

		if (!$planInfo) {
			throw new InvalidArgumentException('Ye plan maujood nahi hai.');
		}

		$expires = ((int)$planInfo['days'] > 0) ? date('Y-m-d', strtotime('+' . (int)$planInfo['days'] . ' days')) : null;

		$template = self::root() . 'system/storage/tenants/_template/template.sql';

		if (!is_file($template)) {
			throw new RuntimeException('Store template nahi bana hai. Pehle chalao: gmm-tenant template');
		}

		$dbName = 'store_' . $sub;
		$dbUser = 'st_' . $sub;
		$dbPass = self::dbPass($sub);
		$host = $sub . '.' . $conf['main_domain'];
		$scheme = $conf['scheme'] ?? 'http';

		$master = self::master();

		if (self::tenant($sub)) {
			throw new InvalidArgumentException('Ye store address pehle se kisi ne le liya hai, koi aur chuno.');
		}

		$imageDir = self::root() . 'image/tenants/' . $sub;
		$storageDir = self::root() . 'system/storage/tenants/' . $sub;

		if (self::prov()->query("SHOW DATABASES LIKE '" . $dbName . "'")->num_rows > 0 || is_dir($imageDir) || is_dir($storageDir)) {
			throw new InvalidArgumentException('Is naam ka purana data pada hai. Koi aur naam chuno (ya admin se purana data saaf karwao).');
		}

		try {
			$stmt = $master->prepare("INSERT INTO `tenants` (`sub`, `store_name`, `owner_email`, `db_name`, `db_user`, `theme`, `plan`, `expires_at`, `status`, `created_at`, `ip`) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'provisioning', NOW(), ?)");
			$stmt->bind_param('sssssssss', $sub, $name, $email, $dbName, $dbUser, $theme, $plan, $expires, $ip);
			$stmt->execute();
		} catch (mysqli_sql_exception $e) {
			throw new InvalidArgumentException('Ye store address pehle se kisi ne le liya hai, koi aur chuno.');
		}

		if ($clientId > 0) {
			$cq = $master->prepare('UPDATE `tenants` SET `client_id` = ? WHERE `sub` = ?');
			$cq->bind_param('is', $clientId, $sub);
			$cq->execute();
		}

		$dbCreated = $userCreated = false;

		try {
			$db = self::prov();
			$db->query("CREATE DATABASE `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
			$dbCreated = true;
			$db->query("CREATE USER '{$dbUser}'@'localhost' IDENTIFIED BY '" . $db->real_escape_string($dbPass) . "'");
			$userCreated = true;
			$db->query("GRANT ALL PRIVILEGES ON `{$dbName}`.* TO '{$dbUser}'@'localhost'");

			self::run(self::mysqlCmd($conf['mysql_bin'] ?? 'mysql', $conf['prov'], escapeshellarg($dbName)), ['MYSQL_PWD' => $conf['prov']['pass']], $template);

			$db->select_db($dbName);

			self::setting($db, $p, 'config_name', $name);
			self::setting($db, $p, 'config_meta_title', $name);
			self::setting($db, $p, 'config_owner', $user);
			self::setting($db, $p, 'config_email', $email);
			self::setting($db, $p, 'config_url', $scheme . '://' . $host . '/');
			// the home page title comes from config_description (per language)
			$row = $db->query("SELECT `value` FROM `{$p}setting` WHERE `store_id` = '0' AND `key` = 'config_description'")->fetch_assoc();
			$description = $row ? json_decode($row['value'], true) : null;

			if (is_array($description)) {
				foreach ($description as $languageId => $item) {
					$description[$languageId]['meta_title'] = $name;
				}

				$db->query("UPDATE `{$p}setting` SET `value` = '" . $db->real_escape_string(json_encode($description)) . "' WHERE `store_id` = '0' AND `key` = 'config_description'");
			}

			self::setting($db, $p, 'config_theme', $theme);
			self::setting($db, $p, 'theme_' . $theme . '_status', '1', 'theme_' . $theme);

			$db->query("DELETE FROM `{$p}user` WHERE `user_id` <> '1'");

			// store owner: no installer, no code editors, no backups
			$row = $db->query("SELECT `permission` FROM `{$p}user_group` WHERE `user_group_id` = '1'")->fetch_assoc();
			$perm = $row ? json_decode($row['permission'], true) : null;

			if (is_array($perm)) {
				foreach (['access', 'modify'] as $type) {
					if (isset($perm[$type]) && is_array($perm[$type])) {
						$perm[$type] = array_values(array_filter($perm[$type], fn($route) => !in_array($route, self::$blocked, true)));
					}
				}

				$db->query("UPDATE `{$p}user_group` SET `permission` = '" . $db->real_escape_string(json_encode($perm)) . "' WHERE `user_group_id` = '1'");
			}

			$hash = $passHash !== '' ? $passHash : password_hash($pass, PASSWORD_DEFAULT);
			$stmt = $db->prepare("UPDATE `{$p}user` SET `username` = ?, `firstname` = ?, `lastname` = '', `email` = ?, `password` = ?, `status` = '1' WHERE `user_id` = '1'");
			$stmt->bind_param('ssss', $user, $user, $email, $hash);
			$stmt->execute();

			// folders: images + storage (cache, sessions, logs ... all separate)
			foreach (['', '/catalog', '/cache'] as $part) {
				@mkdir($imageDir . $part, 0775, true);
			}

			foreach (glob(self::root() . 'image/*') ?: [] as $file) {
				if (is_file($file)) {
					@copy($file, $imageDir . '/' . basename($file));
				}
			}

			foreach (['cache', 'download', 'logs', 'session', 'upload', 'backup', 'marketplace'] as $part) {
				@mkdir($storageDir . '/' . $part, 0775, true);
			}

			@symlink('../../vendor', $storageDir . '/vendor');

			$master->query("UPDATE `tenants` SET `status` = 'active' WHERE `sub` = '" . $master->real_escape_string($sub) . "'");
			self::forget();
		} catch (Throwable $e) {
			try {
				$db = self::prov();

				if ($dbCreated) {
					$db->query("DROP DATABASE IF EXISTS `{$dbName}`");
				}

				if ($userCreated) {
					$db->query("DROP USER IF EXISTS '{$dbUser}'@'localhost'");
				}
			} catch (Throwable $ignore) {
			}

			self::rrmdir($imageDir);
			self::rrmdir($storageDir);

			$master->query("DELETE FROM `tenants` WHERE `sub` = '" . $master->real_escape_string($sub) . "'");

			throw new RuntimeException('Store nahi ban saka: ' . $e->getMessage());
		}

		$info = [
			'sub'     => $sub,
			'host'    => $host,
			'url'     => $scheme . '://' . $host . '/',
			'admin'   => $scheme . '://' . $host . '/' . ($conf['admin_dir'] ?? 'controlpanel') . '/',
			'user'    => $user,
			'db'      => $dbName,
			'plan'    => $plan,
			'expires' => (string)$expires,
			'email'   => $email,
			'name'    => $name
		];

		GmmMail::welcome($info);

		return $info;
	}

	public static function listing(): array {
		return self::master()->query("SELECT `sub`, `store_name`, `owner_email`, `theme`, `plan`, `expires_at`, `custom_domain`, `status`, `blocked`, `created_at` FROM `tenants` ORDER BY `id`")->fetch_all(MYSQLI_ASSOC);
	}

	public static function setStatus(string $sub, string $status): bool {
		$m = self::master();
		$m->query("UPDATE `tenants` SET `status` = '" . $m->real_escape_string($status) . "', `blocked` = " . ($status === 'suspended' ? 1 : 0) . " WHERE `sub` = '" . $m->real_escape_string($sub) . "'");
		self::forget();

		return $m->affected_rows > 0;
	}

	public static function delete(string $sub): void {
		if (self::validateSub($sub) !== null && !preg_match('/^[a-z][a-z0-9]{2,23}$/', $sub)) {
			throw new InvalidArgumentException('Store ka naam galat hai.');
		}

		$m = self::master();
		$row = $m->query("SELECT `db_name`, `db_user` FROM `tenants` WHERE `sub` = '" . $m->real_escape_string($sub) . "'")->fetch_assoc();

		if (!$row) {
			throw new InvalidArgumentException('Store nahi mila.');
		}

		$db = self::prov();
		$db->query("DROP DATABASE IF EXISTS `{$row['db_name']}`");
		$db->query("DROP USER IF EXISTS '{$row['db_user']}'@'localhost'");

		self::rrmdir(self::root() . 'image/tenants/' . $sub);
		self::rrmdir(self::root() . 'system/storage/tenants/' . $sub);

		$m->query("DELETE FROM `tenants` WHERE `sub` = '" . $m->real_escape_string($sub) . "'");
		self::forget();
	}

	/** Lines for /etc/hosts (local use) */
	public static function hostsLines(): array {
		$conf = self::conf();
		$lines = [];

		foreach (self::listing() as $row) {
			$lines[] = '127.0.0.1 ' . $row['sub'] . '.' . $conf['main_domain'];

			if (!empty($row['custom_domain'])) {
				$lines[] = '127.0.0.1 ' . $row['custom_domain'];
			}
		}

		return $lines;
	}

	/** Build a clean store template from the main store database. */
	public static function buildTemplate(): string {
		$conf = self::conf();
		$p = $conf['prefix'];
		$dir = self::root() . 'system/storage/tenants/_template';
		$dump = $dir . '/main.sql';
		$out = $dir . '/template.sql';
		$tpl = 'store_zz_tpl';
		$main = $conf['main_db'];

		@mkdir($dir, 0775, true);

		self::run(self::mysqlCmd('mysqldump', $main, '--single-transaction --skip-comments ' . escapeshellarg($main['name'])), ['MYSQL_PWD' => $main['pass']], null, $dump);

		$db = self::prov();
		$db->query("DROP DATABASE IF EXISTS `{$tpl}`");
		$db->query("CREATE DATABASE `{$tpl}` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");

		self::run(self::mysqlCmd($conf['mysql_bin'] ?? 'mysql', $conf['prov'], escapeshellarg($tpl)), ['MYSQL_PWD' => $conf['prov']['pass']], $dump);

		$db->select_db($tpl);
		self::clean($db, $p);

		$env = ['MYSQL_PWD' => $conf['prov']['pass']];
		$cmd = self::mysqlCmd('mysqldump', $conf['prov'], '--single-transaction --skip-comments ');

		try {
			self::run($cmd . '--no-tablespaces ' . escapeshellarg($tpl), $env, null, $out);
		} catch (RuntimeException $e) {
			self::run($cmd . escapeshellarg($tpl), $env, null, $out);
		}

		$db->query("DROP DATABASE `{$tpl}`");
		@unlink($dump);

		return $out;
	}

	private static function clean(mysqli $db, string $p): void {
		$db->query('SET FOREIGN_KEY_CHECKS = 0');

		$keep = '/^(customer_group.*|return_(action|reason|status)|subscription_(plan.*|status)|order_status|customer_custom_field|custom_field.*)$/';
		$wipe = '/^(address|api_history|api_session|article.*|topic.*|banner_image|cart|category.*|coupon.*|customer.*|download.*|filter.*|attribute.*|gdpr|gmm_.*|location|manufacturer.*|marketing|module|order.*|product.*|return|return_history|review|session|statistics|subscription|subscription_.*|upload|user_authorize|user_login|user_session|voucher.*|theme|translation)$/';

		foreach ($db->query('SHOW TABLES')->fetch_all() as $row) {
			$table = $row[0];
			$short = strpos($table, $p) === 0 ? substr($table, strlen($p)) : $table;

			if (preg_match($keep, $short) || !preg_match($wipe, $short)) {
				continue;
			}

			$db->query("TRUNCATE TABLE `{$table}`");
		}

		$db->query("DELETE FROM `{$p}seo_url` WHERE `key` IN ('path', 'product_id', 'category_id', 'manufacturer_id', 'article_id', 'topic_id')");
		$db->query("DELETE FROM `{$p}layout_module` WHERE `code` REGEXP '^opencart\\\\.[a-z_]+\\\\.[0-9]+$'");
		$db->query("DELETE FROM `{$p}user` WHERE `user_id` <> '1'");

		$reset = ['config_logo' => '', 'config_icon' => '', 'config_telephone' => '', 'config_address' => '', 'config_comment' => '', 'config_owner' => '', 'config_email' => '', 'config_name' => 'Your Store', 'config_meta_title' => 'Your Store', 'config_theme' => 'basic', 'module_gmmfeatures_whatsapp' => '', 'module_gmmfeatures_call' => ''];

		foreach ($reset as $key => $value) {
			$db->query("UPDATE `{$p}setting` SET `value` = '" . $db->real_escape_string($value) . "' WHERE `store_id` = '0' AND `key` = '" . $db->real_escape_string($key) . "'");
		}

		$db->query('SET FOREIGN_KEY_CHECKS = 1');
	}

	// ------------------------------------------------------------------ master schema, plans, billing
	public static function migrateMaster(): void {
		$m = self::master();
		$has = fn(string $col) => $m->query("SHOW COLUMNS FROM `tenants` LIKE '" . $col . "'")->num_rows > 0;

		if (!$has('plan')) {
			$m->query("ALTER TABLE `tenants` ADD COLUMN `plan` VARCHAR(30) NOT NULL DEFAULT 'trial' AFTER `theme`");
		}

		if (!$has('warned')) {
			$m->query("ALTER TABLE `tenants` ADD COLUMN `warned` VARCHAR(10) NOT NULL DEFAULT ''");
		}

		if (!$has('blocked')) {
			$m->query("ALTER TABLE `tenants` ADD COLUMN `blocked` TINYINT(1) NOT NULL DEFAULT 0");
		}

		if (!$has('client_id')) {
			$m->query("ALTER TABLE `tenants` ADD COLUMN `client_id` INT DEFAULT NULL, ADD KEY `client_id` (`client_id`)");
		}

		$m->query("CREATE TABLE IF NOT EXISTS `clients` (`id` INT NOT NULL AUTO_INCREMENT, `first_name` VARCHAR(60) NOT NULL, `last_name` VARCHAR(60) NOT NULL DEFAULT '', `email` VARCHAR(190) NOT NULL, `password_hash` VARCHAR(255) NOT NULL, `status` ENUM('active','blocked') NOT NULL DEFAULT 'active', `created_at` DATETIME NOT NULL, `last_login` DATETIME DEFAULT NULL, `ip` VARCHAR(45) NOT NULL DEFAULT '', PRIMARY KEY (`id`), UNIQUE KEY `email` (`email`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
		$m->query("CREATE TABLE IF NOT EXISTS `plans` (`code` VARCHAR(30) NOT NULL, `name` VARCHAR(80) NOT NULL, `price` INT NOT NULL DEFAULT 0, `days` INT NOT NULL DEFAULT 30, `active` TINYINT(1) NOT NULL DEFAULT 1, `sort` INT NOT NULL DEFAULT 0, PRIMARY KEY (`code`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
		$m->query("CREATE TABLE IF NOT EXISTS `payments` (`id` INT NOT NULL AUTO_INCREMENT, `sub` VARCHAR(30) NOT NULL, `plan` VARCHAR(30) NOT NULL, `amount` INT NOT NULL, `currency` VARCHAR(5) NOT NULL DEFAULT 'INR', `order_id` VARCHAR(80) NOT NULL, `payment_id` VARCHAR(80) NOT NULL DEFAULT '', `status` ENUM('created','paid','failed') NOT NULL DEFAULT 'created', `created_at` DATETIME NOT NULL, `paid_at` DATETIME DEFAULT NULL, `raw` TEXT, PRIMARY KEY (`id`), UNIQUE KEY `order_id` (`order_id`), KEY `sub` (`sub`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
		$m->query("CREATE TABLE IF NOT EXISTS `settings` (`k` VARCHAR(60) NOT NULL, `v` MEDIUMTEXT NOT NULL, PRIMARY KEY (`k`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

		if ((int)$m->query('SELECT COUNT(*) AS n FROM `plans`')->fetch_assoc()['n'] === 0) {
			$m->query("INSERT INTO `plans` (`code`, `name`, `price`, `days`, `active`, `sort`) VALUES ('trial', 'Free Trial', 0, 14, 1, 1), ('monthly', 'Monthly', 499, 30, 1, 2), ('yearly', 'Yearly', 4999, 365, 1, 3)");
		}
	}

	public static function planInfo(string $code): ?array {
		$stmt = self::master()->prepare('SELECT * FROM `plans` WHERE `code` = ?');
		$stmt->bind_param('s', $code);
		$stmt->execute();

		return $stmt->get_result()->fetch_assoc() ?: null;
	}

	public static function plans(bool $activeOnly = false): array {
		return self::master()->query('SELECT * FROM `plans`' . ($activeOnly ? ' WHERE `active` = 1' : '') . ' ORDER BY `sort`, `code`')->fetch_all(MYSQLI_ASSOC);
	}

	public static function savePlan(string $code, string $name, int $price, int $days, int $active, int $sort): void {
		if (!preg_match('/^[a-z0-9_]{2,30}$/', $code)) {
			throw new InvalidArgumentException('Plan code galat hai.');
		}

		$stmt = self::master()->prepare('REPLACE INTO `plans` (`code`, `name`, `price`, `days`, `active`, `sort`) VALUES (?, ?, ?, ?, ?, ?)');
		$stmt->bind_param('ssiiii', $code, $name, $price, $days, $active, $sort);
		$stmt->execute();
	}

	public static function tenant(string $sub): ?array {
		$stmt = self::master()->prepare('SELECT * FROM `tenants` WHERE `sub` = ?');
		$stmt->bind_param('s', $sub);
		$stmt->execute();

		return $stmt->get_result()->fetch_assoc() ?: null;
	}

	public static function setPlan(string $sub, string $plan): void {
		if (!self::planInfo($plan)) {
			throw new InvalidArgumentException('Ye plan maujood nahi hai.');
		}

		$stmt = self::master()->prepare('UPDATE `tenants` SET `plan` = ? WHERE `sub` = ?');
		$stmt->bind_param('ss', $plan, $sub);
		$stmt->execute();
		self::forget();
	}

	/** Add days to the expiry (from today if already expired). Returns the new date. */
	public static function extend(string $sub, int $days): string {
		$t = self::tenant($sub);

		if (!$t) {
			throw new InvalidArgumentException('Store nahi mila.');
		}

		$base = (!empty($t['expires_at']) && $t['expires_at'] > date('Y-m-d')) ? $t['expires_at'] : date('Y-m-d');
		$new = date('Y-m-d', strtotime($base . ' +' . $days . ' days'));

		self::setExpiry($sub, $new);

		return $new;
	}

	public static function setExpiry(string $sub, ?string $date): void {
		if ($date !== null && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
			throw new InvalidArgumentException('Date aisi ho: 2026-12-31');
		}

		$m = self::master();
		$stmt = $m->prepare("UPDATE `tenants` SET `expires_at` = ?, `warned` = '', `status` = IF(`blocked` = 0, 'active', `status`) WHERE `sub` = ?");
		$stmt->bind_param('ss', $date, $sub);
		$stmt->execute();
		self::forget();
	}

	public static function payToken(string $sub): string {
		require_once __DIR__ . '/resolve.php';

		return substr(gmm_pay_url($sub), strpos(gmm_pay_url($sub), '?t=') + 3);
	}

	public static function parsePayToken(string $token): ?string {
		$parts = explode('.', $token, 2);

		if (count($parts) !== 2) {
			return null;
		}

		$raw = base64_decode(strtr($parts[0], '-_', '+/'), true);

		if ($raw === false || !preg_match('/^([a-z][a-z0-9]{2,23})\|(\d{9,11})$/', $raw, $m)) {
			return null;
		}

		$ok = hash_equals(substr(hash_hmac('sha256', $m[1] . '|' . $m[2], self::conf()['secret']), 0, 32), $parts[1]);

		return ($ok && (time() - (int)$m[2]) < 7 * 86400) ? $m[1] : null;
	}

	private static function mockOn(): bool {
		return GmmSettings::get('razorpay_mock', '0') === '1' && !empty(self::conf()['local_mode']);
	}

	public static function createRazorpayOrder(int $paise, string $receipt, array $notes): array {
		if (self::mockOn()) {
			return ['id' => 'order_test_' . bin2hex(random_bytes(6))];
		}

		$key = GmmSettings::get('razorpay_key_id');
		$secret = GmmSettings::get('razorpay_key_secret');

		if ($key === '' || $secret === '') {
			throw new RuntimeException('Payment abhi chalu nahi hai (Razorpay keys set nahi hain).');
		}

		$ch = curl_init('https://api.razorpay.com/v1/orders');
		curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_USERPWD => $key . ':' . $secret,
			CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_POSTFIELDS => json_encode(['amount' => $paise, 'currency' => 'INR', 'receipt' => $receipt, 'notes' => $notes])]);
		$body = curl_exec($ch);
		$code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
		curl_close($ch);

		$data = json_decode((string)$body, true);

		if ($code !== 200 || empty($data['id'])) {
			throw new RuntimeException('Razorpay: ' . ($data['error']['description'] ?? 'order nahi bana'));
		}

		return $data;
	}

	/** Create a pending payment for a store + plan. */
	public static function startPayment(string $sub, string $planCode): array {
		$t = self::tenant($sub);
		$plan = self::planInfo($planCode);

		if (!$t || !$plan || !$plan['active'] || (int)$plan['price'] <= 0) {
			throw new InvalidArgumentException('Ye plan abhi available nahi hai.');
		}

		$paise = (int)$plan['price'] * 100;
		$order = self::createRazorpayOrder($paise, $sub . '-' . time(), ['store' => $sub, 'plan' => $planCode]);
		$m = self::master();
		$stmt = $m->prepare("INSERT INTO `payments` (`sub`, `plan`, `amount`, `order_id`, `status`, `created_at`) VALUES (?, ?, ?, ?, 'created', NOW())");
		$stmt->bind_param('ssis', $sub, $planCode, $paise, $order['id']);
		$stmt->execute();

		return ['order_id' => $order['id'], 'amount' => $paise, 'plan' => $plan, 'tenant' => $t, 'mock' => self::mockOn()];
	}

	public static function signatureOk(string $orderId, string $paymentId, string $signature): bool {
		$secret = self::mockOn() ? 'gmm_mock_secret' : GmmSettings::get('razorpay_key_secret');

		return $secret !== '' && hash_equals(hash_hmac('sha256', $orderId . '|' . $paymentId, $secret), $signature);
	}

	public static function mockSignature(string $orderId, string $paymentId): string {
		return hash_hmac('sha256', $orderId . '|' . $paymentId, 'gmm_mock_secret');
	}

	/** Mark an order paid and extend the store. Safe to call twice (browser + webhook). */
	public static function fulfill(string $orderId, string $paymentId, string $raw = ''): ?array {
		$m = self::master();
		$m->begin_transaction();

		$stmt = $m->prepare('SELECT * FROM `payments` WHERE `order_id` = ? FOR UPDATE');
		$stmt->bind_param('s', $orderId);
		$stmt->execute();
		$p = $stmt->get_result()->fetch_assoc();

		if (!$p) {
			$m->rollback();

			return null;
		}

		$t = self::tenant($p['sub']);
		$plan = self::planInfo($p['plan']);

		if ($p['status'] === 'paid') {
			$m->commit();

			return ['sub' => $p['sub'], 'plan' => $p['plan'], 'expires' => (string)($t['expires_at'] ?? ''), 'already' => true];
		}

		$base = (!empty($t['expires_at']) && $t['expires_at'] > date('Y-m-d')) ? $t['expires_at'] : date('Y-m-d');
		$expires = date('Y-m-d', strtotime($base . ' +' . (int)$plan['days'] . ' days'));

		$u = $m->prepare("UPDATE `payments` SET `status` = 'paid', `payment_id` = ?, `paid_at` = NOW(), `raw` = ? WHERE `order_id` = ?");
		$u->bind_param('sss', $paymentId, $raw, $orderId);
		$u->execute();

		$u = $m->prepare("UPDATE `tenants` SET `plan` = ?, `expires_at` = ?, `warned` = '', `status` = IF(`blocked` = 0, 'active', `status`) WHERE `sub` = ?");
		$u->bind_param('sss', $p['plan'], $expires, $p['sub']);
		$u->execute();

		$m->commit();
		self::forget();

		GmmMail::receipt(['email' => $t['owner_email'], 'sub' => $p['sub'], 'amount' => (int)$p['amount'], 'plan' => $plan['name'], 'expires' => $expires, 'order_id' => $orderId]);

		return ['sub' => $p['sub'], 'plan' => $p['plan'], 'expires' => $expires, 'already' => false];
	}

	public static function payments(string $sub = '', int $limit = 100): array {
		$m = self::master();

		if ($sub !== '') {
			$stmt = $m->prepare('SELECT * FROM `payments` WHERE `sub` = ? ORDER BY `id` DESC LIMIT ' . (int)$limit);
			$stmt->bind_param('s', $sub);
			$stmt->execute();

			return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
		}

		return $m->query('SELECT * FROM `payments` ORDER BY `id` DESC LIMIT ' . (int)$limit)->fetch_all(MYSQLI_ASSOC);
	}

	public static function stats(): array {
		$m = self::master();
		$one = fn(string $sql) => (int)$m->query($sql)->fetch_assoc()['n'];

		return [
			'total'     => $one('SELECT COUNT(*) AS n FROM `tenants`'),
			'active'    => $one("SELECT COUNT(*) AS n FROM `tenants` WHERE `status` = 'active' AND (`expires_at` IS NULL OR `expires_at` >= CURDATE())"),
			'suspended' => $one("SELECT COUNT(*) AS n FROM `tenants` WHERE `status` = 'suspended' OR (`expires_at` IS NOT NULL AND `expires_at` < CURDATE())"),
			'expiring'  => $one("SELECT COUNT(*) AS n FROM `tenants` WHERE `status` = 'active' AND `expires_at` BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)"),
			'revenue'   => $one("SELECT COALESCE(SUM(`amount`), 0) AS n FROM `payments` WHERE `status` = 'paid' AND `paid_at` >= DATE_FORMAT(CURDATE(), '%Y-%m-01')") / 100
		];
	}

	/** Hourly job: suspend expired stores, warn the ones about to expire. */
	public static function cron(): array {
		$m = self::master();
		$today = strtotime(date('Y-m-d'));
		$done = ['suspended' => 0, 'warned' => 0];

		foreach ($m->query("SELECT * FROM `tenants` WHERE `status` = 'active' AND `expires_at` IS NOT NULL")->fetch_all(MYSQLI_ASSOC) as $t) {
			$days = (int)floor((strtotime($t['expires_at']) - $today) / 86400);
			$pay = self::payUrl($t['sub']);

			if ($days < 0) {
				$u = $m->prepare("UPDATE `tenants` SET `status` = 'suspended', `blocked` = 0, `warned` = 'expired' WHERE `sub` = ?");
				$u->bind_param('s', $t['sub']);
				$u->execute();
				GmmMail::suspended($t, $pay);
				$done['suspended']++;

				continue;
			}

			$bucket = $days <= 1 ? 'd1' : ($days <= 3 ? 'd3' : ($days <= 7 ? 'd7' : ''));

			if ($bucket !== '' && $t['warned'] !== $bucket) {
				$u = $m->prepare('UPDATE `tenants` SET `warned` = ? WHERE `sub` = ?');
				$u->bind_param('ss', $bucket, $t['sub']);
				$u->execute();
				GmmMail::warning($t, max($days, 0), $pay);
				$done['warned']++;
			}
		}

		self::forget();

		return $done;
	}

	public static function payUrl(string $sub): string {
		require_once __DIR__ . '/resolve.php';

		return gmm_pay_url($sub);
	}

	// ------------------------------------------------------------------ custom domain
	public static function validateDomain(string $domain): string {
		$domain = strtolower(trim(preg_replace('#^https?://#i', '', trim($domain)), " \t\n\r/"));
		$conf = self::conf();

		if (!preg_match('/^(?!-)[a-z0-9-]{1,63}(?<!-)(\.(?!-)[a-z0-9-]{1,63}(?<!-))+$/', $domain) || strlen($domain) > 190 || filter_var($domain, FILTER_VALIDATE_IP)) {
			throw new InvalidArgumentException('Domain sahi likho, jaise www.apnashop.com');
		}

		if ($domain === $conf['main_domain'] || substr($domain, -strlen('.' . $conf['main_domain'])) === '.' . $conf['main_domain'] || in_array($domain, $conf['main_hosts'], true)) {
			throw new InvalidArgumentException('Ye domain platform ka hai, apna khud ka domain daalo.');
		}

		return $domain;
	}

	public static function setCustomDomain(string $sub, string $domain, bool $skipDns = false): string {
		$conf = self::conf();
		$domain = self::validateDomain($domain);
		$t = self::tenant($sub);

		if (!$t) {
			throw new InvalidArgumentException('Store nahi mila.');
		}

		$m = self::master();
		$stmt = $m->prepare('SELECT `sub` FROM `tenants` WHERE `custom_domain` = ? AND `sub` <> ?');
		$stmt->bind_param('ss', $domain, $sub);
		$stmt->execute();

		if ($stmt->get_result()->num_rows > 0) {
			throw new InvalidArgumentException('Ye domain kisi aur store par laga hua hai.');
		}

		if (!$skipDns && empty($conf['local_mode'])) {
			$target = $sub . '.' . $conf['main_domain'];
			$ips = (array)($conf['server_ips'] ?? [gethostbyname($conf['main_domain'])]);
			$ok = false;

			foreach (@dns_get_record($domain, DNS_A | DNS_CNAME) ?: [] as $r) {
				if (($r['type'] ?? '') === 'CNAME' && in_array(strtolower(rtrim($r['target'], '.')), [$target, $conf['main_domain']], true)) {
					$ok = true;
				}

				if (($r['type'] ?? '') === 'A' && in_array($r['ip'], $ips, true)) {
					$ok = true;
				}
			}

			if (!$ok) {
				throw new InvalidArgumentException('DNS abhi sahi nahi hai. ' . $domain . ' ka CNAME ' . $target . ' par (ya A record ' . implode(', ', $ips) . ' par) lagao, 10-30 minute baad dobara try karo.');
			}
		}

		$u = $m->prepare('UPDATE `tenants` SET `custom_domain` = ? WHERE `sub` = ?');
		$u->bind_param('ss', $domain, $sub);
		$u->execute();

		self::tenantUrl($t, ($conf['scheme'] ?? 'http') . '://' . $domain . '/');
		self::forget();

		return $domain;
	}

	public static function removeCustomDomain(string $sub): void {
		$conf = self::conf();
		$t = self::tenant($sub);

		if (!$t) {
			throw new InvalidArgumentException('Store nahi mila.');
		}

		$u = self::master()->prepare('UPDATE `tenants` SET `custom_domain` = NULL WHERE `sub` = ?');
		$u->bind_param('s', $sub);
		$u->execute();

		self::tenantUrl($t, ($conf['scheme'] ?? 'http') . '://' . $sub . '.' . $conf['main_domain'] . '/');
		self::forget();
	}

	private static function tenantUrl(array $t, string $url): void {
		$db = self::prov();
		$db->select_db($t['db_name']);
		self::setting($db, self::conf()['prefix'], 'config_url', $url);
	}

	/** nginx server blocks for every custom domain (used by gmm-hosts-sync). */
	public static function nginxConf(): string {
		$out = "# GMM custom domains (auto generated)\n";

		foreach (self::listing() as $row) {
			if (!empty($row['custom_domain'])) {
				$out .= "server {\n    listen 80;\n    server_name " . $row['custom_domain'] . ";\n    client_max_body_size 64m;\n    location / {\n        proxy_pass http://127.0.0.1:8080;\n        proxy_set_header Host \$host;\n        proxy_set_header X-Real-IP \$remote_addr;\n        proxy_set_header X-Forwarded-For \$proxy_add_x_forwarded_for;\n        proxy_set_header X-Forwarded-Proto \$scheme;\n    }\n}\n";
			}
		}

		return $out;
	}

	// ------------------------------------------------------------------ update old stores from the main store
	public static function sync(?string $only = null): array {
		$conf = self::conf();
		$p = $conf['prefix'];
		$main = $conf['main_db'];
		mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
		$src = new mysqli($main['host'], $main['user'], $main['pass'], $main['name']);
		$src->set_charset('utf8mb4');
		$report = [];

		$gmmTables = [];

		foreach ($src->query("SHOW TABLES LIKE '" . $p . "gmm\\_%'")->fetch_all() as $row) {
			$gmmTables[$row[0]] = $src->query('SHOW CREATE TABLE `' . $row[0] . '`')->fetch_row()[1];
		}

		$extensions = $src->query("SELECT `extension`, `type`, `code` FROM `{$p}extension`")->fetch_all(MYSQLI_ASSOC);
		$installs = $src->query("SELECT `name`, `description`, `code`, `version`, `author`, `link` FROM `{$p}extension_install` WHERE `status` = 1")->fetch_all(MYSQLI_ASSOC);
		$events = $src->query("SELECT `code`, `description`, `trigger`, `action`, `status`, `sort_order` FROM `{$p}event` WHERE `code` LIKE 'gmm%'")->fetch_all(MYSQLI_ASSOC);
		$settings = $src->query("SELECT `code`, `key`, `value`, `serialized` FROM `{$p}setting` WHERE `store_id` = 0 AND (`key` LIKE 'theme\\_%' OR `key` LIKE 'module\\_gmmfeatures\\_%')")->fetch_all(MYSQLI_ASSOC);
		$perm = json_decode((string)$src->query("SELECT `permission` FROM `{$p}user_group` WHERE `user_group_id` = 1")->fetch_row()[0], true) ?: [];

		foreach (self::listing() as $row) {
			if ($only !== null && $only !== $row['sub']) {
				continue;
			}

			$t = self::tenant($row['sub']);
			$db = self::prov();
			$db->select_db($t['db_name']);
			$n = ['tables' => 0, 'extensions' => 0, 'events' => 0, 'settings' => 0, 'permissions' => 0];

			foreach ($gmmTables as $name => $ddl) {
				if ($db->query("SHOW TABLES LIKE '" . $name . "'")->num_rows === 0) {
					$db->query(preg_replace('/^CREATE TABLE/', 'CREATE TABLE IF NOT EXISTS', $ddl));
					$n['tables']++;
				}
			}

			foreach ($extensions as $e) {
				$q = "WHERE `extension` = '" . $db->real_escape_string($e['extension']) . "' AND `type` = '" . $db->real_escape_string($e['type']) . "' AND `code` = '" . $db->real_escape_string($e['code']) . "'";

				if ($db->query("SELECT 1 FROM `{$p}extension` " . $q)->num_rows === 0) {
					$db->query("INSERT INTO `{$p}extension` SET `extension` = '" . $db->real_escape_string($e['extension']) . "', `type` = '" . $db->real_escape_string($e['type']) . "', `code` = '" . $db->real_escape_string($e['code']) . "'");
					$n['extensions']++;
				}
			}

			foreach ($installs as $i) {
				if ($db->query("SELECT 1 FROM `{$p}extension_install` WHERE `code` = '" . $db->real_escape_string($i['code']) . "'")->num_rows === 0) {
					$db->query("INSERT INTO `{$p}extension_install` SET `extension_id` = 0, `extension_download_id` = 0, `name` = '" . $db->real_escape_string($i['name']) . "', `description` = '" . $db->real_escape_string($i['description']) . "', `code` = '" . $db->real_escape_string($i['code']) . "', `version` = '" . $db->real_escape_string($i['version']) . "', `author` = '" . $db->real_escape_string($i['author']) . "', `link` = '" . $db->real_escape_string($i['link']) . "', `status` = 1, `date_added` = NOW()");
					$n['extensions']++;
				}
			}

			foreach ($events as $ev) {
				$db->query("DELETE FROM `{$p}event` WHERE `code` = '" . $db->real_escape_string($ev['code']) . "'");
				$db->query("INSERT INTO `{$p}event` SET `code` = '" . $db->real_escape_string($ev['code']) . "', `description` = '" . $db->real_escape_string($ev['description']) . "', `trigger` = '" . $db->real_escape_string($ev['trigger']) . "', `action` = '" . $db->real_escape_string($ev['action']) . "', `status` = '" . (int)$ev['status'] . "', `sort_order` = '" . (int)$ev['sort_order'] . "'");
				$n['events']++;
			}

			foreach ($settings as $s) {
				if ($db->query("SELECT 1 FROM `{$p}setting` WHERE `store_id` = 0 AND `key` = '" . $db->real_escape_string($s['key']) . "'")->num_rows === 0) {
					$db->query("INSERT INTO `{$p}setting` SET `store_id` = 0, `code` = '" . $db->real_escape_string($s['code']) . "', `key` = '" . $db->real_escape_string($s['key']) . "', `value` = '" . $db->real_escape_string($s['value']) . "', `serialized` = '" . (int)$s['serialized'] . "'");
					$n['settings']++;
				}
			}

			$row2 = $db->query("SELECT `permission` FROM `{$p}user_group` WHERE `user_group_id` = 1")->fetch_row();
			$tp = $row2 ? (json_decode((string)$row2[0], true) ?: ['access' => [], 'modify' => []]) : null;

			if ($tp !== null) {
				foreach (['access', 'modify'] as $type) {
					$have = $tp[$type] ?? [];
					$want = array_values(array_diff($perm[$type] ?? [], self::$blocked));
					$add = array_values(array_diff($want, $have));

					if ($add) {
						$tp[$type] = array_values(array_merge($have, $add));
						$n['permissions'] += count($add);
					}
				}

				$db->query("UPDATE `{$p}user_group` SET `permission` = '" . $db->real_escape_string(json_encode($tp)) . "' WHERE `user_group_id` = 1");
			}

			$report[$row['sub']] = $n;
		}

		$src->close();

		return $report;
	}

	// ------------------------------------------------------------------ client ip + rate limits
	/** Real visitor IP. nginx/Apache sit in front, so REMOTE_ADDR is 127.0.0.1; trust X-Real-IP only from loopback. */
	public static function clientIp(): string {
		$ip = (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');

		if (in_array($ip, ['127.0.0.1', '::1'], true)) {
			foreach (['HTTP_X_REAL_IP', 'HTTP_X_FORWARDED_FOR'] as $h) {
				if (!empty($_SERVER[$h])) {
					$c = trim(explode(',', (string)$_SERVER[$h])[0]);

					if (filter_var($c, FILTER_VALIDATE_IP)) {
						return $c;
					}
				}
			}
		}

		return $ip;
	}

	private static function rateFile(string $bucket): string {
		$dir = self::root() . 'system/storage/tenants/_rate';
		@mkdir($dir, 0775, true);

		return $dir . '/' . preg_replace('/[^a-z0-9_]/i', '', $bucket) . '.json';
	}

	public static function rateHits(string $bucket, int $window): int {
		$list = (array)json_decode((string)@file_get_contents(self::rateFile($bucket)), true);

		return count(array_filter($list, fn($t) => $t > time() - $window));
	}

	public static function rateAdd(string $bucket, int $window = 3600): void {
		$file = self::rateFile($bucket);
		$fp = fopen($file, 'c+');

		if (!$fp) {
			return;
		}

		flock($fp, LOCK_EX);
		$list = array_filter((array)json_decode((string)stream_get_contents($fp), true), fn($t) => $t > time() - $window);
		$list[] = time();
		ftruncate($fp, 0);
		rewind($fp);
		fwrite($fp, json_encode(array_values($list)));
		flock($fp, LOCK_UN);
		fclose($fp);
	}

	/** Is this store address free? Returns null if free, or the reason. */
	public static function subTaken(string $sub): ?string {
		if ($e = self::validateSub($sub)) {
			return $e;
		}

		if (self::tenant($sub) || self::prov()->query("SHOW DATABASES LIKE 'store_" . $sub . "'")->num_rows > 0 || is_dir(self::root() . 'image/tenants/' . $sub) || is_dir(self::root() . 'system/storage/tenants/' . $sub)) {
			return 'Ye address pehle se kisi ne le liya hai, koi aur chuno.';
		}

		return null;
	}

	public static function platformHost(): string {
		$c = self::conf();

		return $c['platform_host'] ?? $c['main_domain'];
	}

	/** After a domain change: point every store's own url setting at its new address. */
	public static function rehostUrls(): int {
		$conf = self::conf();
		$n = 0;

		foreach (self::listing() as $row) {
			$t = self::tenant($row['sub']);
			$host = !empty($t['custom_domain']) ? $t['custom_domain'] : $t['sub'] . '.' . $conf['main_domain'];

			self::tenantUrl($t, ($conf['scheme'] ?? 'http') . '://' . $host . '/');
			$n++;
		}

		self::forget();

		return $n;
	}

	// ------------------------------------------------------------------ client accounts (people who own one or more stores)
	public static function client(int $id): ?array {
		$stmt = self::master()->prepare('SELECT * FROM `clients` WHERE `id` = ?');
		$stmt->bind_param('i', $id);
		$stmt->execute();

		return $stmt->get_result()->fetch_assoc() ?: null;
	}

	public static function clientByEmail(string $email): ?array {
		$email = strtolower(trim($email));
		$stmt = self::master()->prepare('SELECT * FROM `clients` WHERE `email` = ?');
		$stmt->bind_param('s', $email);
		$stmt->execute();

		return $stmt->get_result()->fetch_assoc() ?: null;
	}

	public static function clientCreate(string $first, string $last, string $email, string $pass, string $ip = ''): array {
		$first = trim(str_replace(['<', '>'], '', strip_tags($first)));
		$last = trim(str_replace(['<', '>'], '', strip_tags($last)));
		$email = strtolower(trim($email));

		if (mb_strlen($first) < 1 || mb_strlen($first) > 60) {
			throw new InvalidArgumentException('Please enter your first name.');
		}

		if (mb_strlen($last) > 60) {
			throw new InvalidArgumentException('Last name is too long.');
		}

		if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
			throw new InvalidArgumentException('Please enter a valid email address.');
		}

		if (strlen($pass) < 8 || strlen($pass) > 100) {
			throw new InvalidArgumentException('Password must be at least 8 characters.');
		}

		$hash = password_hash($pass, PASSWORD_DEFAULT);
		$ip = substr($ip, 0, 45);
		$m = self::master();

		try {
			$stmt = $m->prepare("INSERT INTO `clients` (`first_name`, `last_name`, `email`, `password_hash`, `created_at`, `ip`) VALUES (?, ?, ?, ?, NOW(), ?)");
			$stmt->bind_param('sssss', $first, $last, $email, $hash, $ip);
			$stmt->execute();
		} catch (mysqli_sql_exception $e) {
			throw new InvalidArgumentException('An account with this email already exists. Please log in.');
		}

		return self::client((int)$m->insert_id);
	}

	public static function clientAuth(string $email, string $pass): ?array {
		$c = self::clientByEmail($email);
		$hash = $c['password_hash'] ?? '$2y$10$abcdefghijklmnopqrstuuabcdefghijklmnopqrstuvwxyz012345';

		if (!password_verify($pass, $hash) || !$c || $c['status'] !== 'active') {
			return null;
		}

		$m = self::master();
		$id = (int)$c['id'];
		$m->query("UPDATE `clients` SET `last_login` = NOW() WHERE `id` = " . $id);

		return $c;
	}

	public static function clientUsername(string $email): string {
		$u = strtolower(preg_replace('/[^a-z0-9._-]/i', '', explode('@', $email)[0]));
		$u = substr($u, 0, 20);

		return strlen($u) >= 3 ? $u : 'owner' . substr(md5($email), 0, 4);
	}

	/** New password for the account; every store's admin login gets the same password. */
	public static function clientSetPassword(int $id, string $new): void {
		if (strlen($new) < 8 || strlen($new) > 100) {
			throw new InvalidArgumentException('Password must be at least 8 characters.');
		}

		$hash = password_hash($new, PASSWORD_DEFAULT);
		$m = self::master();
		$stmt = $m->prepare('UPDATE `clients` SET `password_hash` = ? WHERE `id` = ?');
		$stmt->bind_param('si', $hash, $id);
		$stmt->execute();

		$p = self::conf()['prefix'];

		foreach (self::clientStores($id) as $t) {
			try {
				$db = self::prov();
				$db->select_db($t['db_name']);
				$u = $db->prepare("UPDATE `{$p}user` SET `password` = ? WHERE `user_id` = 1");
				$u->bind_param('s', $hash);
				$u->execute();
			} catch (Throwable $e) {
				error_log('GMM password sync ' . $t['sub'] . ': ' . $e->getMessage());
			}
		}
	}

	public static function clientStores(int $id): array {
		$stmt = self::master()->prepare('SELECT t.*, p.`name` AS plan_name, p.`price` AS plan_price FROM `tenants` t LEFT JOIN `plans` p ON p.`code` = t.`plan` WHERE t.`client_id` = ? ORDER BY t.`id` DESC');
		$stmt->bind_param('i', $id);
		$stmt->execute();

		return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
	}

	public static function clientOwns(int $id, string $sub): bool {
		$t = self::tenant($sub);

		return $t && (int)$t['client_id'] === $id && $id > 0;
	}

	public static function clients(int $limit = 500): array {
		return self::master()->query('SELECT c.*, (SELECT COUNT(*) FROM `tenants` t WHERE t.`client_id` = c.`id`) AS stores FROM `clients` c ORDER BY c.`id` DESC LIMIT ' . (int)$limit)->fetch_all(MYSQLI_ASSOC);
	}

	public static function assignStore(string $sub, string $email): void {
		$c = self::clientByEmail($email);

		if (!$c || !self::tenant($sub)) {
			throw new InvalidArgumentException('Store ya client nahi mila (client ka account pehle ban chuka hona chahiye).');
		}

		$cid = (int)$c['id'];
		$stmt = self::master()->prepare('UPDATE `tenants` SET `client_id` = ? WHERE `sub` = ?');
		$stmt->bind_param('is', $cid, $sub);
		$stmt->execute();
	}

	/** A free store address built from the store name. */
	public static function suggestSub(string $name): string {
		$base = strtolower(preg_replace('/[^a-z0-9]/i', '', $name));
		$base = ltrim($base, '0123456789');
		$base = substr($base, 0, 18);

		if (strlen($base) < 3) {
			$base = 'shop' . $base;
		}

		for ($i = 0; $i < 30; $i++) {
			$try = $i === 0 ? $base : substr($base, 0, 18) . random_int(10, 9999);

			if (self::subTaken($try) === null) {
				return $try;
			}
		}

		throw new RuntimeException('Free address nahi mila, koi alag naam try karo.');
	}

	public static function createStoreForClient(array $client, string $storeName, string $theme, string $ip = '', ?string $sub = null): array {
		$storeName = trim(str_replace(['<', '>'], '', strip_tags($storeName)));
		$sub = $sub !== null && $sub !== '' ? strtolower($sub) : self::suggestSub($storeName);

		return self::create(['sub' => $sub, 'name' => $storeName, 'email' => $client['email'], 'user' => self::clientUsername($client['email']), 'pass_hash' => $client['password_hash'],
			'theme' => $theme, 'ip' => $ip, 'client_id' => (int)$client['id'], 'plan' => self::conf()['default_plan'] ?? 'trial']);
	}

	// ------------------------------------------------------------------ one-click login into a store's panel
	public static function ssoToken(string $sub): string {
		$payload = $sub . '|' . (time() + 60) . '|' . bin2hex(random_bytes(8));
		$sig = substr(hash_hmac('sha256', 'sso|' . $payload, self::conf()['secret']), 0, 32);

		return rtrim(strtr(base64_encode($payload), '+/', '-_'), '=') . '.' . $sig;
	}

	/** Returns the store address (sub) if the token is valid, fresh and not used before. */
	public static function ssoVerify(string $token): ?string {
		$parts = explode('.', $token, 2);

		if (count($parts) !== 2) {
			return null;
		}

		$raw = base64_decode(strtr($parts[0], '-_', '+/'), true);

		if ($raw === false || !preg_match('/^([a-z][a-z0-9]{2,23})\|(\d{9,11})\|([a-f0-9]{16})$/', $raw, $m)) {
			return null;
		}

		if (!hash_equals(substr(hash_hmac('sha256', 'sso|' . $raw, self::conf()['secret']), 0, 32), $parts[1]) || (int)$m[2] < time()) {
			return null;
		}

		$dir = self::root() . 'system/storage/tenants/_sso';
		@mkdir($dir, 0775, true);

		foreach (glob($dir . '/*') ?: [] as $f) {
			if (is_file($f) && filemtime($f) < time() - 600) {
				@unlink($f);
			}
		}

		$h = @fopen($dir . '/' . $m[3], 'x');

		if (!$h) {
			return null;
		}

		fclose($h);

		return $m[1];
	}

	public static function ssoUrl(string $sub): string {
		$c = self::conf();
		$t = self::tenant($sub);
		$host = !empty($t['custom_domain']) ? $t['custom_domain'] : $sub . '.' . $c['main_domain'];

		return ($c['scheme'] ?? 'http') . '://' . $host . '/' . ($c['admin_dir'] ?? 'controlpanel') . '/index.php?route=common/login&gmm_sso=' . self::ssoToken($sub);
	}

	public static function clientSetStatus(int $id, string $status): void {
		if (!in_array($status, ['active', 'blocked'], true)) {
			throw new InvalidArgumentException('Bad status');
		}

		$stmt = self::master()->prepare('UPDATE `clients` SET `status` = ? WHERE `id` = ?');
		$stmt->bind_param('si', $status, $id);
		$stmt->execute();
	}
}
