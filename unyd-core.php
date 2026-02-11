<?php
/**
 * Plugin Name: UNYD Core (Enterprise Backend)
 * Description: UNYD Core – Enterprise Contract v1: REST+Gateway parity, Tokens+Ledger+Idempotency, Plan Engine (OpenAI + Fallback), Providers (Geo/Places/Photo/Events), Cache Center, Circuit Breaker, Diagnostics Selftests, CRM Ledger, Safe Mode.
 * Version: 4.0.0
 * Author: UNYD
 */

if (!defined('ABSPATH')) exit;

define('UNYD_VER', '4.0.0');
define('UNYD_CONTRACT_VERSION', 'unyd.contract.v1');

define('UNYD_OPT_KEY', 'unyd_core_settings');
define('UNYD_LAST_ERROR_KEY', 'unyd_last_error');
define('UNYD_LOG_RING_KEY', 'unyd_log_ring');

define('UNYD_ADMIN_SLUG', 'unyd-system');
define('UNYD_ADMIN_SLUG_APIS', 'unyd-system-apis');
define('UNYD_ADMIN_SLUG_CACHE', 'unyd-system-cache');
define('UNYD_ADMIN_SLUG_CRM', 'unyd-system-crm');
define('UNYD_ADMIN_SLUG_DIAG', 'unyd-system-diag');

define('UNYD_RATE_BUCKET_KEY', 'unyd_rate_bucket'); // per-ip transient
define('UNYD_IDEMP_PREFIX', 'unyd_idemp_');         // idempotency responses transient
define('UNYD_CB_PREFIX', 'unyd_cb_');               // circuit breaker transient
define('UNYD_DB_VERSION_OPT', 'unyd_db_schema_version');
define('UNYD_DB_VERSION', 1);

define('UNYD_MAX_RING', 80);

/**
 * =========================================================
 * SETTINGS
 * =========================================================
 */
function unyd_default_settings(): array {
  return [
    'brand_name' => 'UNYD',

    // Contract / routing / hardening
    'rest_mode'          => 'auto',  // auto|pretty|query
    'plan_require_nonce' => 0,       // optional nonce
    'rate_limit_rpm'     => 60,      // per-ip
    'cors_public'        => 0,       // off by default (safer)

    // Safe mode & privacy
    'safe_mode'          => 0,       // disables expensive providers & openai calls
    'log_ip_hash'        => 1,       // store hashed ip in logs only
    'redact_logs'        => 1,       // do not log prompts / secrets

    // OpenAI
    'openai_api_key' => '',
    'openai_model'   => 'gpt-4o-mini',
    'openai_store'   => 0,
    'plan_timeout'   => 75,
    'http_timeout'   => 25,

    // Tokens
    'start_tokens'       => 50,
    'plan_token_cost'    => 1, // per day
    'dry_run_mode'       => 0, // plan without charging
    'runtime_degrade_ok' => 1, // still return plan

    // Providers
    'mapbox_token'       => '',
    'nominatim_fallback' => 1,
    'mapbox_profile'     => 'walking', // walking|driving|cycling
    'mapbox_static_style'=> 'streets-v12',
    'mapbox_distance'    => 1, // compute distances between timeline blocks
    'wiki_fallback'      => 1, // try Wikipedia/Wikimedia city image for hero


    'google_places_api_key' => '',
    'discover_radius_m'      => 12000,
    'discover_max'           => 24,
    'discover_types'         => 'tourist_attraction,restaurant,cafe,bar,park,museum',
    'discover_ttl_min'       => 120,

    'ticketmaster_api_key'   => '',
    'ticketmaster_country'   => 'DE',
    'ticketmaster_radius_km' => 30,

    // Eventbrite
    'eventbrite_token'     => '',
    'eventbrite_org_id'    => '',     // optional now
    'eventbrite_mode'      => 'auto', // auto|org|search
    'eventbrite_radius_km' => 30,     // used for search mode (lat/lon within)
    'eventbrite_auto_org'  => 1,      // try auto-resolve org id if org_id empty

    // Circuit breaker
    'cb_fail_threshold' => 3,
    'cb_cooldown_sec'   => 120,

    // Performance telemetry (lightweight)
    'telemetry_sample'  => 0.20, // 0..1

    // Limits / safety
    'idemp_ttl_hours'   => 6,
    'cache_max_keys_hint'=> 4000, // informational only
  ];
}

function unyd_get_settings(): array {
  $d = unyd_default_settings();
  $saved = get_option(UNYD_OPT_KEY, []);
  if (!is_array($saved)) $saved = [];
  $s = array_merge($d, $saved);

  $s['brand_name'] = sanitize_text_field((string)$s['brand_name']);
  $s['rest_mode']  = in_array((string)$s['rest_mode'], ['auto','pretty','query'], true) ? (string)$s['rest_mode'] : 'auto';

  foreach ([
    'plan_require_nonce','openai_store','nominatim_fallback','runtime_degrade_ok','dry_run_mode',
    'cors_public','safe_mode','log_ip_hash','redact_logs',
    'eventbrite_auto_org','wiki_fallback','mapbox_distance'
  ] as $k) $s[$k] = ((int)$s[$k] ? 1 : 0);

  foreach ([
    'http_timeout','plan_timeout','start_tokens','plan_token_cost','discover_radius_m','discover_max','discover_ttl_min',
    'ticketmaster_radius_km','rate_limit_rpm','cb_fail_threshold','cb_cooldown_sec','idemp_ttl_hours','cache_max_keys_hint',
    'eventbrite_radius_km'
  ] as $k) $s[$k] = (int)$s[$k];

  $s['http_timeout'] = max(8, min(60, $s['http_timeout']));
  $s['plan_timeout'] = max(20, min(180, $s['plan_timeout']));
  $s['rate_limit_rpm']= max(10, min(900, $s['rate_limit_rpm']));

  $s['discover_radius_m'] = max(1000, min(50000, $s['discover_radius_m']));
  $s['discover_max']      = max(5, min(50, $s['discover_max']));
  $s['discover_ttl_min']  = max(5, min(1440, $s['discover_ttl_min']));

  $s['ticketmaster_country'] = strtoupper(trim((string)$s['ticketmaster_country']));
  if ($s['ticketmaster_country'] === '') $s['ticketmaster_country'] = 'DE';
  $s['ticketmaster_radius_km'] = max(1, min(200, $s['ticketmaster_radius_km']));

  $s['eventbrite_radius_km'] = max(1, min(200, $s['eventbrite_radius_km']));
  $s['eventbrite_mode'] = in_array((string)$s['eventbrite_mode'], ['auto','org','search'], true) ? (string)$s['eventbrite_mode'] : 'auto';

  $s['mapbox_profile'] = in_array((string)$s['mapbox_profile'], ['walking','driving','cycling'], true) ? (string)$s['mapbox_profile'] : 'walking';
  $s['mapbox_static_style'] = preg_replace('/[^a-z0-9\-]/i','', (string)$s['mapbox_static_style']);
  if ($s['mapbox_static_style'] === '') $s['mapbox_static_style'] = 'streets-v12';

  $s['cb_fail_threshold'] = max(1, min(10, $s['cb_fail_threshold']));
  $s['cb_cooldown_sec']   = max(10, min(3600, $s['cb_cooldown_sec']));

  $s['telemetry_sample'] = (float)$s['telemetry_sample'];
  if (!is_finite($s['telemetry_sample'])) $s['telemetry_sample'] = 0.2;
  $s['telemetry_sample'] = max(0.0, min(1.0, $s['telemetry_sample']));

  foreach ([
    'openai_api_key','openai_model','google_places_api_key','ticketmaster_api_key','eventbrite_token','eventbrite_org_id',
    'mapbox_token','discover_types','mapbox_profile','mapbox_static_style'
  ] as $k) $s[$k] = trim((string)$s[$k]);

  if ($s['openai_model'] === '') $s['openai_model'] = $d['openai_model'];

  return $s;
}

function unyd_save_settings(array $new): void {
  $d = unyd_default_settings();
  $c = $d;
  foreach ($d as $k => $v) {
    if (!array_key_exists($k, $new)) continue;
    $c[$k] = is_string($new[$k]) ? wp_unslash($new[$k]) : $new[$k];
  }
  update_option(UNYD_OPT_KEY, $c, false);
  update_option(UNYD_OPT_KEY, unyd_get_settings(), false);
}

/**
 * =========================================================
 * CAPS
 * =========================================================
 */
function unyd_admin_cap(): string { return 'manage_options'; }

/**
 * =========================================================
 * REST URL helpers (pretty vs query) + computed
 * =========================================================
 */
function unyd_rest_base_url(string $mode = 'auto'): string {
  $mode = in_array($mode, ['auto','pretty','query'], true) ? $mode : 'auto';
  if ($mode === 'query') return home_url('/index.php?rest_route=');
  if ($mode === 'pretty') return rtrim(home_url('/wp-json/'), '/') . '/';
  $ps = (string)get_option('permalink_structure', '');
  if ($ps === '') return home_url('/index.php?rest_route=');
  return rtrim(home_url('/wp-json/'), '/') . '/';
}
function unyd_rest_url(string $route, string $mode = 'auto'): string {
  $base = unyd_rest_base_url($mode);
  $route = ltrim($route, '/');
  if (strpos($base, 'rest_route=') !== false) {
    if ($route !== '' && $route[0] !== '/') $route = '/'.$route;
    return $base.$route;
  }
  return $base.$route;
}

/**
 * =========================================================
 * ERROR + LOG RING (sanitized)
 * =========================================================
 */
function unyd_set_last_error(string $context, string $message, array $extra = []): void {
  update_option(UNYD_LAST_ERROR_KEY, [
    'at' => current_time('mysql'),
    'context' => $context,
    'message' => $message,
    'extra' => $extra,
  ], false);
}
function unyd_get_last_error(): array {
  $x = get_option(UNYD_LAST_ERROR_KEY, []);
  return is_array($x) ? $x : [];
}
function unyd_log_ip_hint(array $settings): string {
  $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
  if ($ip === '') $ip = '0.0.0.0';
  if ((int)$settings['log_ip_hash'] !== 1) return $ip;
  return 'ip#'.substr(hash('sha256', $ip), 0, 16);
}
function unyd_log(string $type, array $data = []): void {
  $s = unyd_get_settings();
  if ((int)$s['redact_logs'] === 1) {
    foreach (['prompt','openai_prompt','raw','api_key','Authorization'] as $k) {
      if (isset($data[$k])) $data[$k] = '[REDACTED]';
    }
  }
  $data['_ip'] = unyd_log_ip_hint($s);

  $ring = get_option(UNYD_LOG_RING_KEY, []);
  if (!is_array($ring)) $ring = [];
  $ring[] = [
    'at' => current_time('mysql'),
    'type' => $type,
    'data' => $data,
  ];
  if (count($ring) > UNYD_MAX_RING) $ring = array_slice($ring, -UNYD_MAX_RING);
  update_option(UNYD_LOG_RING_KEY, $ring, false);
}
function unyd_get_ring(): array {
  $ring = get_option(UNYD_LOG_RING_KEY, []);
  return is_array($ring) ? $ring : [];
}

/**
 * =========================================================
 * CONTRACT HELPERS (ok/data/error/health/ts/request_id)
 * =========================================================
 */
function unyd_req_id_from_request($req = null): string {
  $id = '';
  if ($req instanceof WP_REST_Request) {
    $id = (string)$req->get_header('x-unyd-request-id');
    if ($id === '') $id = (string)$req->get_param('request_id');
    $body = $req->get_json_params();
    if ($id === '' && is_array($body)) $id = (string)($body['request_id'] ?? '');
  } else {
    $id = (string)($_SERVER['HTTP_X_UNYD_REQUEST_ID'] ?? '');
    if ($id === '' && isset($_REQUEST['request_id'])) $id = (string)$_REQUEST['request_id'];
  }
  $id = trim($id);
  if ($id === '' || strlen($id) > 120) $id = wp_generate_uuid4();
  return $id;
}

function unyd_contract_health_base(): array {
  return [
    'contract' => UNYD_CONTRACT_VERSION,
    'version' => UNYD_VER,
    'sources' => [],
    'runtime_errors' => [],
    'counts' => [],
    'idempotent_billing' => false,
    'rest_blocked' => false,
    'content_type' => '',
    'waf_hint' => '',
  ];
}

function unyd_contract_ok($payload, string $request_id, array $health = []): array {
  $h = array_merge(unyd_contract_health_base(), $health);
  return [
    'ok' => true,
    'contract' => UNYD_CONTRACT_VERSION,
    'request_id' => $request_id,
    'ts' => time(),
    'health' => $h,
    'data' => $payload,
  ];
}

function unyd_contract_err(string $code, string $message, string $request_id, int $http = 400, array $extra = [], array $health = []): array {
  $h = array_merge(unyd_contract_health_base(), $health);
  return [
    'ok' => false,
    'contract' => UNYD_CONTRACT_VERSION,
    'request_id' => $request_id,
    'ts' => time(),
    'error' => [
      'code' => $code,
      'message' => $message,
      'extra' => $extra,
    ],
    'health' => $h,
  ];
}

/**
 * =========================================================
 * NON-JSON detector / WAF hint (wp-json sometimes returns HTML)
 * =========================================================
 */
function unyd_is_json_like(string $body): bool {
  $t = ltrim($body);
  if ($t === '') return false;
  return ($t[0] === '{' || $t[0] === '[');
}
function unyd_waf_hint_from_response(int $code, string $contentType, string $body): string {
  $ct = strtolower($contentType);
  if ($code >= 200 && $code < 300 && (strpos($ct, 'application/json') !== false)) return '';
  if ($code >= 200 && $code < 300 && !unyd_is_json_like($body)) return 'Antwort ist kein JSON (möglicher WAF/Rewrite/IONOS Filter). Nutze Gateway ?unyd_api=...';
  if ($code === 403) return '403 – WAF/Firewall möglich. Nutze Gateway und prüfe IONOS Schutz.';
  if ($code === 404) return '404 – REST Route evtl. geblockt. Nutze Gateway ?unyd_api=...';
  return '';
}

/**
 * =========================================================
 * RATE LIMIT (per IP bucket)
 * =========================================================
 */
function unyd_client_ip(): string {
  $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
  return $ip ?: '0.0.0.0';
}
function unyd_rate_limit_check(array $settings): bool {
  $rpm = (int)$settings['rate_limit_rpm'];
  if ($rpm <= 0) return true;

  $ip = unyd_client_ip();
  $k = UNYD_RATE_BUCKET_KEY.'_'.md5($ip);
  $bucket = get_transient($k);
  if (!is_array($bucket)) $bucket = ['t'=>time(), 'c'=>0];

  $now = time();
  $t0 = (int)($bucket['t'] ?? $now);
  $c  = (int)($bucket['c'] ?? 0);

  if (($now - $t0) >= 60) { $t0 = $now; $c = 0; }
  $c++;

  set_transient($k, ['t'=>$t0,'c'=>$c], 70);
  return ($c <= $rpm);
}

/**
 * =========================================================
 * IDEMPOTENCY (full responses)
 * =========================================================
 */
function unyd_idemp_key(string $request_id, string $scope): string {
  return UNYD_IDEMP_PREFIX.md5($scope.'|'.$request_id);
}
function unyd_idemp_get(string $request_id, string $scope): ?array {
  $v = get_transient(unyd_idemp_key($request_id, $scope));
  return is_array($v) ? $v : null;
}
function unyd_idemp_set(string $request_id, string $scope, array $response, int $ttl_sec): void {
  set_transient(unyd_idemp_key($request_id, $scope), $response, max(60, $ttl_sec));
}

/**
 * =========================================================
 * TOKENS + LEDGER (DB)
 * =========================================================
 */
function unyd_tokens_get(int $user_id): int {
  $t = (int)get_user_meta($user_id, 'unyd_tokens', true);
  return max(0, $t);
}
function unyd_tokens_set(int $user_id, int $tokens): void {
  update_user_meta($user_id, 'unyd_tokens', max(0, $tokens));
}
function unyd_tokens_ensure(int $user_id): void {
  $existing = get_user_meta($user_id, 'unyd_tokens', true);
  if ($existing === '' || $existing === null) {
    $s = unyd_get_settings();
    unyd_tokens_set($user_id, (int)$s['start_tokens']);
  }
}
function unyd_ledger_table(): string {
  global $wpdb;
  return $wpdb->prefix.'unyd_token_ledger';
}
function unyd_ledger_init_db(): void {
  global $wpdb;
  $table = unyd_ledger_table();
  $charset = $wpdb->get_charset_collate();
  require_once ABSPATH.'wp-admin/includes/upgrade.php';

  $sql = "CREATE TABLE {$table} (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    request_id VARCHAR(120) NOT NULL,
    delta INT NOT NULL,
    balance_after INT NOT NULL,
    reason VARCHAR(80) NOT NULL,
    meta LONGTEXT NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uniq_user_req (user_id, request_id),
    KEY idx_user_time (user_id, created_at),
    KEY idx_reason (reason)
  ) {$charset};";
  dbDelta($sql);

  update_option(UNYD_DB_VERSION_OPT, UNYD_DB_VERSION, false);
}
function unyd_ledger_apply(int $user_id, string $request_id, int $delta, string $reason, array $meta = []): array {
  global $wpdb;
  $table = unyd_ledger_table();

  unyd_tokens_ensure($user_id);
  $before = unyd_tokens_get($user_id);
  $after  = max(0, $before + $delta);

  $inserted = $wpdb->query($wpdb->prepare(
    "INSERT INTO {$table} (user_id, request_id, delta, balance_after, reason, meta, created_at)
     VALUES (%d, %s, %d, %d, %s, %s, %s)",
    $user_id, $request_id, $delta, $after, $reason, wp_json_encode($meta), current_time('mysql')
  ));

  if ($inserted === false) {
    $row = $wpdb->get_row($wpdb->prepare(
      "SELECT delta, balance_after, reason, created_at FROM {$table} WHERE user_id=%d AND request_id=%s LIMIT 1",
      $user_id, $request_id
    ), ARRAY_A);

    return [
      'ok' => true,
      'idempotent' => true,
      'before' => $before,
      'after' => (int)($row['balance_after'] ?? $before),
      'delta' => (int)($row['delta'] ?? 0),
      'reason'=> (string)($row['reason'] ?? ''),
    ];
  }

  unyd_tokens_set($user_id, $after);

  return [
    'ok' => true,
    'idempotent' => false,
    'before' => $before,
    'after' => $after,
    'delta' => $delta,
    'reason'=> $reason,
  ];
}

/**
 * =========================================================
 * CIRCUIT BREAKER (per provider)
 * =========================================================
 */
function unyd_cb_key(string $provider): string {
  return UNYD_CB_PREFIX.md5($provider);
}
function unyd_cb_state(string $provider): array {
  $v = get_transient(unyd_cb_key($provider));
  if (!is_array($v)) $v = ['fails'=>0,'until'=>0,'last'=>''];
  return $v;
}
function unyd_cb_is_open(string $provider, array $settings): bool {
  $st = unyd_cb_state($provider);
  return ((int)($st['until'] ?? 0) > time());
}
function unyd_cb_fail(string $provider, array $settings, string $reason): void {
  $st = unyd_cb_state($provider);
  $fails = (int)($st['fails'] ?? 0) + 1;
  $until = (int)($st['until'] ?? 0);
  $threshold = (int)$settings['cb_fail_threshold'];
  $cooldown  = (int)$settings['cb_cooldown_sec'];

  if ($fails >= $threshold) $until = time() + $cooldown;
  set_transient(unyd_cb_key($provider), ['fails'=>$fails,'until'=>$until,'last'=>$reason], max(60, $cooldown));
}
function unyd_cb_ok(string $provider): void {
  delete_transient(unyd_cb_key($provider));
}

/**
 * =========================================================
 * HTTP CLIENT (retry/backoff + content-type capture)
 * =========================================================
 */
function unyd_http_get(string $url, int $timeout, array $headers = [], int $tries = 2): array {
  $timeout = max(5, $timeout);
  $headers = array_merge([
    'Accept' => 'application/json',
    'User-Agent' => 'UNYD-Core/'.UNYD_VER.' (+'.parse_url(home_url(), PHP_URL_HOST).')',
  ], $headers);

  $lastErr = '';
  for ($i=0; $i<$tries; $i++) {
    $res = wp_remote_get($url, [
      'timeout' => $timeout,
      'redirection' => 3,
      'headers' => $headers,
    ]);
    if (!is_wp_error($res)) {
      $code = (int)wp_remote_retrieve_response_code($res);
      $body = (string)wp_remote_retrieve_body($res);
      $ct   = (string)wp_remote_retrieve_header($res, 'content-type');
      return ['ok'=>true,'code'=>$code,'body'=>$body,'ct'=>$ct,'headers'=>wp_remote_retrieve_headers($res)];
    }
    $lastErr = $res->get_error_message();
    usleep(150000 * ($i+1));
  }
  return ['ok'=>false,'code'=>0,'body'=>'','ct'=>'','error'=>$lastErr,'headers'=>[]];
}
function unyd_http_post_json(string $url, array $payload, int $timeout, array $headers = [], int $tries = 2): array {
  $timeout = max(8, $timeout);
  $headers = array_merge([
    'Content-Type' => 'application/json; charset=utf-8',
    'Accept' => 'application/json',
    'User-Agent' => 'UNYD-Core/'.UNYD_VER.' (+'.parse_url(home_url(), PHP_URL_HOST).')',
  ], $headers);

  $lastErr = '';
  for ($i=0; $i<$tries; $i++) {
    $res = wp_remote_post($url, [
      'timeout' => $timeout,
      'redirection' => 0,
      'headers' => $headers,
      'body' => wp_json_encode($payload),
    ]);
    if (!is_wp_error($res)) {
      $code = (int)wp_remote_retrieve_response_code($res);
      $body = (string)wp_remote_retrieve_body($res);
      $ct   = (string)wp_remote_retrieve_header($res, 'content-type');
      return ['ok'=>true,'code'=>$code,'body'=>$body,'ct'=>$ct,'headers'=>wp_remote_retrieve_headers($res)];
    }
    $lastErr = $res->get_error_message();
    usleep(200000 * ($i+1));
  }
  return ['ok'=>false,'code'=>0,'body'=>'','ct'=>'','error'=>$lastErr,'headers'=>[]];
}
function unyd_json_decode_safe(string $raw): array {
  $j = json_decode($raw, true);
  return is_array($j) ? $j : [];
}

/**
 * =========================================================
 * UTIL
 * =========================================================
 */
function unyd_norm_text(string $s, int $max = 180): string {
  $s = trim(preg_replace('/\s+/', ' ', $s));
  if ($s === '') return '';
  if (mb_strlen($s) > $max) $s = mb_substr($s, 0, $max - 1).'…';
  return $s;
}
function unyd_picsum(string $seed): string {
  $seed = preg_replace('/[^a-z0-9\-_.]/i', '-', strtolower($seed));
  $seed = trim($seed, '-');
  if ($seed === '') $seed = 'unyd';
  return 'https://picsum.photos/seed/'.rawurlencode($seed).'/960/540';
}
function unyd_parse_date_ymd(string $ymd): string {
  $ymd = trim($ymd);
  if (!preg_match('/^\d{4}\-\d{2}\-\d{2}$/', $ymd)) return '';
  return $ymd;
}
function unyd_time_hhmm_to_parts(string $hhmm): array {
  $hhmm = trim($hhmm);
  if (!preg_match('/^(\d{1,2})\:(\d{2})$/', $hhmm, $m)) return [0,0,false];
  $h = (int)$m[1];
  $min = (int)$m[2];
  if ($h < 0 || $h > 47 || $min < 0 || $min > 59) return [0,0,false];
  return [$h, $min, true];
}
function unyd_build_time_window_utc(string $dateYmd, string $startHHMM, string $endHHMM, string $tz = 'Europe/Berlin'): array {
  $dateYmd = unyd_parse_date_ymd($dateYmd);
  if ($dateYmd === '') throw new Exception('date_invalid');

  [$sh, $sm, $ok1] = unyd_time_hhmm_to_parts($startHHMM);
  [$eh, $em, $ok2] = unyd_time_hhmm_to_parts($endHHMM);
  if (!$ok1 || !$ok2) throw new Exception('invalid_time');

  $startDayOffset = intdiv($sh, 24);
  $endDayOffset   = intdiv($eh, 24);
  $shReal = $sh % 24;
  $ehReal = $eh % 24;

  $tzObj = new DateTimeZone($tz);

  $start = new DateTime($dateYmd.' 00:00:00', $tzObj);
  $start->modify('+'.$startDayOffset.' day');
  $start->setTime($shReal, $sm, 0);

  $end = new DateTime($dateYmd.' 00:00:00', $tzObj);
  $end->modify('+'.$endDayOffset.' day');
  $end->setTime($ehReal, $em, 0);

  if ($end <= $start) $end->modify('+1 day');

  $utc = new DateTimeZone('UTC');
  $start->setTimezone($utc);
  $end->setTimezone($utc);

  return [
    'start_utc' => $start->format('Y-m-d\TH:i:s\Z'),
    'end_utc'   => $end->format('Y-m-d\TH:i:s\Z'),
  ];
}

/**
 * =========================================================
 * REQUIRED KEYS
 * (Eventbrite org_id is NOT required anymore; token is enough.)
 * =========================================================
 */
function unyd_missing_keys(array $s): array {
  $m = [];
  if ($s['openai_api_key'] === '') $m[] = 'openai_api_key';
  if ($s['mapbox_token'] === '') $m[] = 'mapbox_token';
  if ($s['google_places_api_key'] === '') $m[] = 'google_places_api_key';
  if ($s['ticketmaster_api_key'] === '') $m[] = 'ticketmaster_api_key';
  if ($s['eventbrite_token'] === '') $m[] = 'eventbrite_token';
  return $m;
}

/**
 * =========================================================
 * PROVIDERS: GEO (Mapbox + Nominatim)
 * =========================================================
 */
function unyd_mapbox_forward_geocode(string $query, array $settings): array {
  if ((int)$settings['safe_mode'] === 1) throw new Exception('safe_mode');
  if (unyd_cb_is_open('mapbox', $settings)) throw new Exception('cb_open');

  $token = (string)$settings['mapbox_token'];
  if ($token === '') throw new Exception('mapbox_missing');
  $q = trim($query);
  if ($q === '') throw new Exception('city_missing');

  $url = 'https://api.mapbox.com/geocoding/v5/mapbox.places/'.rawurlencode($q).'.json'
    .'?access_token='.rawurlencode($token)
    .'&limit=1&language=de';

  $r = unyd_http_get($url, (int)$settings['http_timeout']);
  if (!$r['ok']) { unyd_cb_fail('mapbox',$settings,'http_error'); throw new Exception('mapbox_http'); }
  if ((int)$r['code'] < 200 || (int)$r['code'] >= 300) { unyd_cb_fail('mapbox',$settings,'http_'.$r['code']); throw new Exception('mapbox_http_'.$r['code']); }

  $j = unyd_json_decode_safe($r['body']);
  $feat = $j['features'][0] ?? null;
  if (!is_array($feat)) { unyd_cb_fail('mapbox',$settings,'no_result'); throw new Exception('mapbox_no_result'); }

  $center = $feat['center'] ?? [];
  if (!is_array($center) || count($center) < 2) { unyd_cb_fail('mapbox',$settings,'bad_center'); throw new Exception('mapbox_bad_center'); }

  unyd_cb_ok('mapbox');

  return [
    'provider' => 'mapbox',
    'query' => $q,
    'lat' => (float)$center[1],
    'lon' => (float)$center[0],
    'place_name' => (string)($feat['place_name'] ?? $q),
  ];
}

function unyd_nominatim_fallback(string $query, array $settings): array {
  if ((int)$settings['safe_mode'] === 1) throw new Exception('safe_mode');
  if (unyd_cb_is_open('nominatim', $settings)) throw new Exception('cb_open');

  $q = trim($query);
  if ($q === '') throw new Exception('city_missing');
  $url = 'https://nominatim.openstreetmap.org/search?format=jsonv2&limit=1&accept-language=de&q='.rawurlencode($q);

  $r = unyd_http_get($url, min(12, (int)$settings['http_timeout']), [
    'User-Agent' => 'UNYD-Core/'.UNYD_VER.' ('.parse_url(home_url(), PHP_URL_HOST).')'
  ]);
  if (!$r['ok']) { unyd_cb_fail('nominatim',$settings,'http_error'); throw new Exception('nominatim_http'); }
  if ((int)$r['code'] < 200 || (int)$r['code'] >= 300) { unyd_cb_fail('nominatim',$settings,'http_'.$r['code']); throw new Exception('nominatim_http_'.$r['code']); }

  $j = json_decode($r['body'], true);
  if (!is_array($j) || empty($j[0])) { unyd_cb_fail('nominatim',$settings,'no_result'); throw new Exception('nominatim_no_result'); }

  $row = $j[0];
  $lat = (float)($row['lat'] ?? 0);
  $lon = (float)($row['lon'] ?? 0);
  if (!is_finite($lat) || !is_finite($lon) || abs($lat)>90 || abs($lon)>180) { unyd_cb_fail('nominatim',$settings,'bad_coords'); throw new Exception('nominatim_bad_coords'); }

  unyd_cb_ok('nominatim');

  return [
    'provider' => 'nominatim',
    'query' => $q,
    'lat' => $lat,
    'lon' => $lon,
    'place_name' => (string)($row['display_name'] ?? $q),
  ];

}

/**
 * =========================================================
 * MAPBOX: Static Map (Hero fallback) + Directions distance
 * =========================================================
 */
function unyd_mapbox_static_map_url(float $lat, float $lon, array $settings, int $w = 1200, int $h = 700, int $zoom = 12): string {
  if ((int)$settings['safe_mode'] === 1) return '';
  $token = (string)($settings['mapbox_token'] ?? '');
  if ($token === '') return '';
  $w = max(320, min(1280, $w));
  $h = max(240, min(1280, $h));
  $zoom = max(3, min(18, $zoom));
  $style = (string)($settings['mapbox_static_style'] ?? 'streets-v12');
  $style = preg_replace('/[^a-z0-9\-]/i','', $style);
  if ($style === '') $style = 'streets-v12';

  // marker: lon,lat
  $overlay = 'pin-s+7c3aed('.$lon.','.$lat.')';
  $url = 'https://api.mapbox.com/styles/v1/mapbox/'.rawurlencode($style).'/static/'
    .$overlay.'/'.$lon.','.$lat.','.$zoom.'/'.(int)$w.'x'.(int)$h
    .'?access_token='.rawurlencode($token);
  return $url;
}

function unyd_mapbox_route_distance(float $fromLat, float $fromLon, float $toLat, float $toLon, array $settings, string $profile = ''): array {
  if ((int)$settings['safe_mode'] === 1) throw new Exception('safe_mode');
  if ((int)($settings['mapbox_distance'] ?? 1) !== 1) throw new Exception('distance_disabled');
  if (unyd_cb_is_open('mapbox_directions', $settings)) throw new Exception('cb_open');

  $token = (string)($settings['mapbox_token'] ?? '');
  if ($token === '') throw new Exception('mapbox_missing');

  $profile = $profile !== '' ? $profile : (string)($settings['mapbox_profile'] ?? 'walking');
  if (!in_array($profile, ['walking','driving','cycling'], true)) $profile = 'walking';

  $key = 'unyd_dist_' . md5($profile.'|'.round($fromLat,4).','.round($fromLon,4).'|'.round($toLat,4).','.round($toLon,4));
  $cached = get_transient($key);
  if (is_array($cached) && isset($cached['distance_m'])) return $cached + ['cached'=>true];

  $url = 'https://api.mapbox.com/directions/v5/mapbox/'.$profile.'/'
    .rawurlencode($fromLon.','.$fromLat).';'.rawurlencode($toLon.','.$toLat)
    .'?access_token='.rawurlencode($token)
    .'&overview=false&geometries=polyline6&alternatives=false&steps=false';

  $r = unyd_http_get($url, min(20, (int)$settings['http_timeout']), ['Accept'=>'application/json'], 1);
  if (!$r['ok']) { unyd_cb_fail('mapbox_directions',$settings,'http_error'); throw new Exception('mapbox_dir_http'); }
  if ((int)$r['code'] < 200 || (int)$r['code'] >= 300) { unyd_cb_fail('mapbox_directions',$settings,'http_'.$r['code']); throw new Exception('mapbox_dir_http_'.$r['code']); }

  $j = unyd_json_decode_safe($r['body']);
  $route = $j['routes'][0] ?? null;
  if (!is_array($route)) { unyd_cb_fail('mapbox_directions',$settings,'no_route'); throw new Exception('mapbox_dir_no_route'); }

  $dist = (float)($route['distance'] ?? 0);
  $dur  = (float)($route['duration'] ?? 0);
  if (!is_finite($dist) || $dist <= 0) { unyd_cb_fail('mapbox_directions',$settings,'bad_distance'); throw new Exception('mapbox_dir_bad'); }

  unyd_cb_ok('mapbox_directions');

  $out = ['distance_m'=>(int)round($dist), 'duration_s'=>(int)round($dur)];
  set_transient($key, $out, 24 * HOUR_IN_SECONDS);
  return $out + ['cached'=>false];
}

/**
 * =========================================================
 * HERO: Wikipedia/Wikimedia city image fallback (no key)
 * =========================================================
 */
function unyd_wiki_city_image(string $city, array $settings): string {
  if ((int)$settings['safe_mode'] === 1) return '';
  if ((int)($settings['wiki_fallback'] ?? 1) !== 1) return '';
  if (unyd_cb_is_open('wiki', $settings)) return '';

  $city = trim($city);
  if ($city === '') return '';

  $cacheKey = 'unyd_wiki_img_' . md5(mb_strtolower($city));
  $cached = get_transient($cacheKey);
  if (is_string($cached) && $cached !== '') return $cached;

  $try = function(string $base) use ($city, $settings): string {
    $title = str_replace(' ', '_', $city);
    $url = rtrim($base, '/') . '/page/summary/' . rawurlencode($title);
    $r = unyd_http_get($url, min(12, (int)$settings['http_timeout']), ['Accept'=>'application/json'], 1);
    if (!$r['ok'] || (int)$r['code'] < 200 || (int)$r['code'] >= 300) return '';
    $j = unyd_json_decode_safe($r['body']);
    $img = (string)($j['originalimage']['source'] ?? $j['thumbnail']['source'] ?? '');
    if ($img === '') return '';
    return $img;
  };

  $img = $try('https://de.wikipedia.org/api/rest_v1');
  if ($img === '') $img = $try('https://en.wikipedia.org/api/rest_v1');

  if ($img !== '') {
    set_transient($cacheKey, $img, 72 * HOUR_IN_SECONDS);
    unyd_cb_ok('wiki');
    return $img;
  }

  unyd_cb_fail('wiki', $settings, 'no_image');
  set_transient($cacheKey, '', 6 * HOUR_IN_SECONDS);
  return '';
}

/**
 * =========================================================
 * PROVIDERS: GOOGLE PLACES (LEGACY Web Service)
 * =========================================================
 */
function unyd_google_places_types(array $settings): array {
  $raw = (string)$settings['discover_types'];
  $parts = array_filter(array_map('trim', explode(',', $raw)));
  $out = [];
  foreach ($parts as $p) {
    $p = preg_replace('/[^a-zA-Z0-9_]/', '', $p);
    if ($p !== '') $out[] = $p;
  }
  if (empty($out)) $out = ['tourist_attraction','restaurant','cafe','park','museum'];
  return array_values(array_unique($out));
}

function unyd_google_places_search_nearby(float $lat, float $lon, array $settings): array {
  if ((int)$settings['safe_mode'] === 1) throw new Exception('safe_mode');
  if (unyd_cb_is_open('gplaces', $settings)) throw new Exception('cb_open');

  $key = (string)$settings['google_places_api_key'];
  if ($key === '') throw new Exception('gplaces_missing');

  $radius = (int)$settings['discover_radius_m'];
  $max    = (int)$settings['discover_max'];
  $types  = unyd_google_places_types($settings);

  $base = 'https://maps.googleapis.com/maps/api/place/nearbysearch/json';

  $all = [];
  $seen = [];

  foreach ($types as $t) {
    if (count($all) >= $max) break;

    $url = add_query_arg([
      'location' => $lat.','.$lon,
      'radius'   => (string)$radius,
      'type'     => $t,
      'language' => 'de',
      'key'      => $key,
    ], $base);

    $r = unyd_http_get($url, (int)$settings['http_timeout'], ['Accept'=>'application/json'], 1);
    if (!$r['ok']) { unyd_cb_fail('gplaces',$settings,'http_error'); throw new Exception('gplaces_http'); }
    if ((int)$r['code'] < 200 || (int)$r['code'] >= 300) {
      unyd_cb_fail('gplaces',$settings,'http_'.$r['code']);
      throw new Exception('gplaces_http_'.$r['code']);
    }

    $j = unyd_json_decode_safe($r['body']);

    $status = (string)($j['status'] ?? '');
    if ($status !== '' && $status !== 'OK' && $status !== 'ZERO_RESULTS') {
      $msg = (string)($j['error_message'] ?? '');
      unyd_cb_fail('gplaces',$settings,'status_'.$status);
      throw new Exception('gplaces_status_'.$status.($msg ? '_'.$msg : ''));
    }

    $results = $j['results'] ?? [];
    if (!is_array($results)) $results = [];

    foreach ($results as $p) {
      if (!is_array($p)) continue;
      $pid = (string)($p['place_id'] ?? '');
      $name = (string)($p['name'] ?? '');
      if ($pid === '' || $name === '') continue;
      if (isset($seen[$pid])) continue;

      $seen[$pid] = true;
      $all[] = $p;

      if (count($all) >= $max) break;
    }
  }

  unyd_cb_ok('gplaces');
  return $all;
}

/**
 * =========================================================
 * HERO: Google Places city photo (Text Search)
 * - tries to fetch a photo reference for the city itself (not a random nearby POI)
 * - cached for performance
 * =========================================================
 */
function unyd_google_city_photo_ref(string $city, array $settings): array {
  if ((int)$settings['safe_mode'] === 1) throw new Exception('safe_mode');
  if (unyd_cb_is_open('gplaces_city', $settings)) throw new Exception('cb_open');

  $key = (string)$settings['google_places_api_key'];
  if ($key === '') throw new Exception('gplaces_missing');

  $city = trim($city);
  if ($city === '') throw new Exception('city_missing');

  $cacheKey = 'unyd_city_photo_ref_' . md5(strtolower($city));
  $cached = get_transient($cacheKey);
  if (is_array($cached) && !empty($cached['photo'])) return $cached;

  $base = 'https://maps.googleapis.com/maps/api/place/textsearch/json';
  $url = add_query_arg([
    'query'    => $city,
    'language' => 'de',
    'region'   => 'de',
    'key'      => $key,
  ], $base);

  $r = unyd_http_get($url, (int)$settings['http_timeout'], ['Accept'=>'application/json'], 1);
  if (!$r['ok']) { unyd_cb_fail('gplaces_city',$settings,'http_error'); throw new Exception('gplaces_city_http'); }
  if ((int)$r['code'] < 200 || (int)$r['code'] >= 300) {
    unyd_cb_fail('gplaces_city',$settings,'http_'.$r['code']);
    throw new Exception('gplaces_city_http_'.$r['code']);
  }

  $j = unyd_json_decode_safe($r['body']);
  $status = (string)($j['status'] ?? '');
  if ($status !== '' && $status !== 'OK' && $status !== 'ZERO_RESULTS') {
    $msg = (string)($j['error_message'] ?? '');
    unyd_cb_fail('gplaces_city',$settings,'status_'.$status);
    throw new Exception('gplaces_city_status_'.$status.($msg ? '_'.$msg : ''));
  }

  $photo = '';
  $placeId = '';
  $placeName = '';
  $results = $j['results'] ?? [];
  if (is_array($results) && !empty($results[0]) && is_array($results[0])) {
    $top = $results[0];
    $placeId = (string)($top['place_id'] ?? '');
    $placeName = (string)($top['name'] ?? '');
    $photos = $top['photos'] ?? [];
    if (is_array($photos) && !empty($photos[0]['photo_reference'])) {
      $photo = (string)$photos[0]['photo_reference'];
    }
  }

  if ($photo === '') {
    // Cache a short negative result to avoid hammering the API
    set_transient($cacheKey, ['photo'=>'','place_id'=>$placeId,'name'=>$placeName], 20 * MINUTE_IN_SECONDS);
    unyd_cb_ok('gplaces_city');
    return ['photo'=>'','place_id'=>$placeId,'name'=>$placeName];
  }

  $out = ['photo'=>$photo,'place_id'=>$placeId,'name'=>$placeName];
  set_transient($cacheKey, $out, 12 * HOUR_IN_SECONDS);
  unyd_cb_ok('gplaces_city');
  return $out;
}

/**
 * =========================================================
 * PHOTO PROXY (server key) + cache photo URL
 * =========================================================
 */
function unyd_place_photo_url(string $photoReference, array $settings, int $max = 1000): string {
  $photoReference = trim($photoReference);
  if ($photoReference === '') return '';
  $max = max(200, min(1600, (int)$max));
  return add_query_arg([
    'unyd_api' => 'photo',
    'ref' => $photoReference,
    'max' => $max,
  ], home_url('/'));
}

function unyd_places_photo_proxy_raw(string $ref, int $max, array $settings): array {
  if ((int)$settings['safe_mode'] === 1) throw new Exception('safe_mode');
  if (unyd_cb_is_open('gphoto', $settings)) throw new Exception('cb_open');

  $key = (string)$settings['google_places_api_key'];
  if ($key === '') throw new Exception('gplaces_missing');

  $ref = trim($ref);
  if ($ref === '' || strlen($ref) < 10 || strlen($ref) > 1200) {
    throw new Exception('photo_bad_ref');
  }
  $max = max(80, min(1600, (int)$max));

  $cacheKey = 'unyd_photo_uri_' . md5($ref.'|'.$max);
  $cached = get_transient($cacheKey);
  if (is_string($cached) && $cached !== '') {
    return ['ok'=>true,'url'=>$cached,'cached'=>true];
  }

  $url = add_query_arg([
    'maxwidth'       => (string)$max,
    'photoreference' => $ref,
    'key'            => $key,
  ], 'https://maps.googleapis.com/maps/api/place/photo');

  $res = wp_remote_get($url, [
    'timeout' => min(15, (int)$settings['http_timeout']),
    'redirection' => 0,
    'headers' => [
      'User-Agent' => 'UNYD-Core/'.UNYD_VER.' (+'.parse_url(home_url(), PHP_URL_HOST).')',
      'Accept' => 'image/*,*/*;q=0.8',
    ],
  ]);

  if (is_wp_error($res)) {
    unyd_cb_fail('gphoto',$settings,'http_error');
    throw new Exception('photo_http');
  }

  $code = (int)wp_remote_retrieve_response_code($res);
  $headers = wp_remote_retrieve_headers($res);
  $loc = '';
  if (is_array($headers) || $headers instanceof ArrayAccess) {
    $loc = (string)($headers['location'] ?? $headers['Location'] ?? '');
  }

  if ($code === 302 && $loc !== '') {
    set_transient($cacheKey, $loc, 12 * HOUR_IN_SECONDS);
    unyd_cb_ok('gphoto');
    return ['ok'=>true,'url'=>$loc,'cached'=>false];
  }

  unyd_cb_fail('gphoto',$settings,'no_location_'.$code);
  throw new Exception('photo_no_location');
}

/**
 * =========================================================
 * EVENTS: Ticketmaster + Eventbrite
 * =========================================================
 */
function unyd_ticketmaster_events(float $lat, float $lon, array $settings, string $startIso = '', string $endIso = ''): array {
  if ((int)$settings['safe_mode'] === 1) throw new Exception('safe_mode');
  if (unyd_cb_is_open('ticketmaster', $settings)) throw new Exception('cb_open');

  $key = (string)$settings['ticketmaster_api_key'];
  if ($key === '') throw new Exception('tm_missing');

  $radiusKm = (int)$settings['ticketmaster_radius_km'];
  $country  = (string)$settings['ticketmaster_country'];

  $url = 'https://app.ticketmaster.com/discovery/v2/events.json'
    .'?apikey='.rawurlencode($key)
    .'&latlong='.rawurlencode($lat.','.$lon)
    .'&radius='.rawurlencode((string)$radiusKm)
    .'&unit=km'
    .'&countryCode='.rawurlencode($country)
    .'&size=20'
    .'&sort=date,asc';

  if ($startIso !== '') $url .= '&startDateTime='.rawurlencode($startIso);
  if ($endIso !== '')   $url .= '&endDateTime='.rawurlencode($endIso);

  $r = unyd_http_get($url, (int)$settings['http_timeout']);
  if (!$r['ok']) { unyd_cb_fail('ticketmaster',$settings,'http_error'); throw new Exception('tm_http'); }
  if ((int)$r['code'] < 200 || (int)$r['code'] >= 300) { unyd_cb_fail('ticketmaster',$settings,'http_'.$r['code']); throw new Exception('tm_http_'.$r['code']); }

  $j = unyd_json_decode_safe($r['body']);
  $events = $j['_embedded']['events'] ?? [];
  if (!is_array($events)) $events = [];

  unyd_cb_ok('ticketmaster');
  return $events;
}

/**
 * -------------------------
 * Eventbrite helpers (NEW)
 * -------------------------
 */
function unyd_eventbrite_headers(array $settings): array {
  $token = (string)$settings['eventbrite_token'];
  if ($token === '') throw new Exception('eb_missing_token');
  return [
    'Authorization' => 'Bearer '.$token,
  ];
}

function unyd_eventbrite_list_orgs(array $settings): array {
  $url = 'https://www.eventbriteapi.com/v3/users/me/organizations/';
  $r = unyd_http_get($url, (int)$settings['http_timeout'], unyd_eventbrite_headers($settings));
  if (!$r['ok']) throw new Exception('eb_http');
  if ((int)$r['code'] < 200 || (int)$r['code'] >= 300) throw new Exception('eb_http_'.$r['code']);

  $j = unyd_json_decode_safe($r['body']);
  $orgs = $j['organizations'] ?? [];
  if (!is_array($orgs)) $orgs = [];
  return $orgs;
}

function unyd_eventbrite_resolve_org_id(array $settings): string {
  $orgId = trim((string)$settings['eventbrite_org_id']);
  if ($orgId !== '') return $orgId;

  if ((int)($settings['eventbrite_auto_org'] ?? 1) !== 1) return '';

  $token = (string)$settings['eventbrite_token'];
  $cacheKey = 'unyd_eb_orgid_' . md5($token);
  $cached = get_transient($cacheKey);
  if (is_string($cached) && $cached !== '') return $cached;

  $orgs = unyd_eventbrite_list_orgs($settings);

  foreach ($orgs as $o) {
    if (!is_array($o)) continue;
    $id = trim((string)($o['id'] ?? ''));
    if ($id !== '') {
      set_transient($cacheKey, $id, 6 * HOUR_IN_SECONDS);
      return $id;
    }
  }
  return '';
}

function unyd_eventbrite_org_events(array $settings, string $orgId): array {
  if ((int)$settings['safe_mode'] === 1) throw new Exception('safe_mode');
  if (unyd_cb_is_open('eventbrite', $settings)) throw new Exception('cb_open');

  $orgId = trim($orgId);
  if ($orgId === '') throw new Exception('eb_missing_org');

  $url = 'https://www.eventbriteapi.com/v3/organizations/'.rawurlencode($orgId).'/events/?status=live,started&order_by=start_asc';
  $r = unyd_http_get($url, (int)$settings['http_timeout'], unyd_eventbrite_headers($settings));
  if (!$r['ok']) { unyd_cb_fail('eventbrite',$settings,'http_error'); throw new Exception('eb_http'); }
  if ((int)$r['code'] < 200 || (int)$r['code'] >= 300) { unyd_cb_fail('eventbrite',$settings,'http_'.$r['code']); throw new Exception('eb_http_'.$r['code']); }

  $j = unyd_json_decode_safe($r['body']);
  $events = $j['events'] ?? [];
  if (!is_array($events)) $events = [];

  unyd_cb_ok('eventbrite');
  return $events;
}

function unyd_eventbrite_search_events(float $lat, float $lon, array $settings, string $startIso = '', string $endIso = ''): array {
  if ((int)$settings['safe_mode'] === 1) throw new Exception('safe_mode');
  if (unyd_cb_is_open('eventbrite_search', $settings)) throw new Exception('cb_open');

  $within = max(1, (int)($settings['eventbrite_radius_km'] ?? 30));
  $base = 'https://www.eventbriteapi.com/v3/events/search/';

  $args = [
    'location.latitude' => $lat,
    'location.longitude'=> $lon,
    'location.within'   => $within.'km',
    'expand'            => 'venue',
    'sort_by'           => 'date',
    'page'              => 1,
  ];

  if ($startIso !== '') $args['start_date.range_start'] = $startIso;
  if ($endIso !== '')   $args['start_date.range_end']   = $endIso;

  $url = add_query_arg($args, $base);

  $r = unyd_http_get($url, (int)$settings['http_timeout'], unyd_eventbrite_headers($settings));
  if (!$r['ok']) { unyd_cb_fail('eventbrite_search',$settings,'http_error'); throw new Exception('eb_search_http'); }
  if ((int)$r['code'] < 200 || (int)$r['code'] >= 300) { unyd_cb_fail('eventbrite_search',$settings,'http_'.$r['code']); throw new Exception('eb_search_http_'.$r['code']); }

  $j = unyd_json_decode_safe($r['body']);
  $events = $j['events'] ?? [];
  if (!is_array($events)) $events = [];

  unyd_cb_ok('eventbrite_search');
  return $events;
}

function unyd_eventbrite_events(float $lat, float $lon, array $settings, string $startIso = '', string $endIso = ''): array {
  $mode = (string)($settings['eventbrite_mode'] ?? 'auto');
  if (!in_array($mode, ['auto','org','search'], true)) $mode = 'auto';

  if ($mode === 'search') {
    return unyd_eventbrite_search_events($lat, $lon, $settings, $startIso, $endIso);
  }

  if ($mode === 'org') {
    $orgId = trim((string)$settings['eventbrite_org_id']);
    if ($orgId === '') throw new Exception('eb_missing_org');
    return unyd_eventbrite_org_events($settings, $orgId);
  }

  $orgId = unyd_eventbrite_resolve_org_id($settings);
  if ($orgId !== '') {
    try {
      return unyd_eventbrite_org_events($settings, $orgId);
    } catch (Exception $e) {
      // fall through
    }
  }
  return unyd_eventbrite_search_events($lat, $lon, $settings, $startIso, $endIso);
}

function unyd_eventbrite_filter_by_date(array $events, string $dateYmd, string $tz = 'Europe/Berlin'): array {
  $dateYmd = unyd_parse_date_ymd($dateYmd);
  if ($dateYmd === '') return array_slice($events, 0, 12);

  $tzObj = new DateTimeZone($tz);
  $out = [];
  foreach ($events as $e) {
    if (!is_array($e)) continue;

    $utc = (string)($e['start']['utc'] ?? $e['start']['local'] ?? '');
    if ($utc === '') continue;

    try {
      $dt = (strpos($utc, 'Z') !== false || strpos($utc, '+') !== false)
        ? new DateTime($utc)
        : new DateTime($utc, new DateTimeZone('UTC'));

      if (strpos($utc, 'Z') === false && strpos($utc, '+') === false) $dt->setTimezone(new DateTimeZone('UTC'));

      $dt->setTimezone($tzObj);
      if ($dt->format('Y-m-d') === $dateYmd) $out[] = $e;
    } catch (Exception $ex) {}
  }
  if (empty($out)) return array_slice($events, 0, 10);
  return array_slice($out, 0, 12);
}

function unyd_events_logic(float $lat, float $lon, array $settings, string $startIso = '', string $endIso = '', string $dateYmd = ''): array {
  $events = [];
  $errors = [];

  try {
    $tm = unyd_ticketmaster_events($lat, $lon, $settings, $startIso, $endIso);
    foreach ($tm as $e) {
      if (!is_array($e)) continue;
      $events[] = [
        'source' => 'ticketmaster',
        'id' => (string)($e['id'] ?? ''),
        'name' => (string)($e['name'] ?? ''),
        'url'  => (string)($e['url'] ?? ''),
        'date' => (string)($e['dates']['start']['dateTime'] ?? $e['dates']['start']['localDate'] ?? ''),
        'venue'=> (string)($e['_embedded']['venues'][0]['name'] ?? ''),
        'city' => (string)($e['_embedded']['venues'][0]['city']['name'] ?? ''),
        'lat'  => (float)($e['_embedded']['venues'][0]['location']['latitude'] ?? 0),
        'lon'  => (float)($e['_embedded']['venues'][0]['location']['longitude'] ?? 0),
      ];
      if (count($events) >= 18) break;
    }
  } catch (Exception $e) {
    $errors[] = 'ticketmaster: '.$e->getMessage();
  }

  try {
    $ebAll = unyd_eventbrite_events($lat, $lon, $settings, $startIso, $endIso);
    $ebFiltered = $dateYmd ? unyd_eventbrite_filter_by_date($ebAll, $dateYmd) : array_slice($ebAll, 0, 12);

    foreach ($ebFiltered as $e) {
      if (!is_array($e)) continue;

      $venueName = '';
      $venueCity = '';

      if (isset($e['venue']) && is_array($e['venue'])) {
        $venueName = (string)($e['venue']['name'] ?? '');
        $venueCity = (string)($e['venue']['address']['city'] ?? '');
      }

      $events[] = [
        'source' => 'eventbrite',
        'id' => (string)($e['id'] ?? ''),
        'name' => (string)($e['name']['text'] ?? ''),
        'url'  => (string)($e['url'] ?? ''),
        'date' => (string)($e['start']['utc'] ?? $e['start']['local'] ?? ''),
        'venue'=> $venueName,
        'city' => $venueCity,
        'lat'  => (float)($e['venue']['latitude'] ?? 0),
        'lon'  => (float)($e['venue']['longitude'] ?? 0),
      ];
      if (count($events) >= 24) break;
    }
  } catch (Exception $e) {
    $errors[] = 'eventbrite: '.$e->getMessage();
  }

  return ['events'=>$events,'errors'=>$errors];
}

/*  >>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>
    AB HIER: REST, GATEWAY, BRIDGE, ADMIN UI, DIAGNOSTICS, ETC.
    (Dein Code bleibt unverändert – nur Provider Tests wurden
     erweitert + OpenAI Test ergänzt.)
    >>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>>> */

/**
 * =========================================================
 * DISCOVER (cached + lock)
 * =========================================================
 */
function unyd_guess_chip_from_types(array $types): string {
  $s = strtolower(implode(' ', $types));
  if (strpos($s, 'museum') !== false) return 'culture';
  if (strpos($s, 'park') !== false) return 'nature';
  if (strpos($s, 'restaurant') !== false || strpos($s,'cafe') !== false || strpos($s,'bar') !== false) return 'food';
  if (strpos($s, 'tourist_attraction') !== false || strpos($s,'point_of_interest') !== false) return 'view';
  return 'all';
}

function unyd_discover_cache_key(float $lat, float $lon, string $city, array $settings): string {
  $radius = (int)$settings['discover_radius_m'];
  $max    = (int)$settings['discover_max'];
  $types  = implode('-', unyd_google_places_types($settings));

  $r = 0.02;
  $latR = round($lat / $r) * $r;
  $lonR = round($lon / $r) * $r;

  $cityN = strtolower(substr(trim($city), 0, 40));
  $cityN = preg_replace('/[^a-z0-9\-_.]/i', '-', $cityN);

  return 'unyd_places_v4_r'.$radius.'_m'.$max.'_t'.md5($types).'_'.$latR.'_'.$lonR.'_'.$cityN;
}

function unyd_discover_logic(float $lat, float $lon, string $city, array $settings): array {
  $cacheKey = unyd_discover_cache_key($lat, $lon, $city, $settings);
  $cached = get_transient($cacheKey);
  if (is_array($cached) && !empty($cached['ok'])) {
    $cached['_cache'] = ['hit'=>true,'key'=>$cacheKey];
    return $cached;
  }

  $lockKey = $cacheKey.'_lock';
  if (get_transient($lockKey)) {
    return [
      'ok'=>true,
      'source'=>'lock-fallback',
      'city'=>$city,
      'lat'=>$lat,'lon'=>$lon,
      'items'=>['trending'=>[],'secrets'=>[]],
      'note'=>'Busy: Cache wird aufgebaut. Bitte in 3–10 Sekunden neu laden.',
      '_cache'=>['hit'=>false,'locked'=>true,'key'=>$cacheKey],
    ];
  }
  set_transient($lockKey, 1, 30);
  $t0 = microtime(true);

  try {
    $places = unyd_google_places_search_nearby($lat, $lon, $settings);

    $items = [];
    foreach ($places as $p) {
      if (!is_array($p)) continue;

      $pid  = (string)($p['place_id'] ?? '');
      $name = (string)($p['name'] ?? '');
      if ($name === '') continue;

      $addr = (string)($p['vicinity'] ?? $p['formatted_address'] ?? '');
      $types = $p['types'] ?? [];
      if (!is_array($types)) $types = [];

      $photoRef = '';
      $photos = $p['photos'] ?? [];
      if (is_array($photos) && !empty($photos[0]['photo_reference'])) $photoRef = (string)$photos[0]['photo_reference'];

      $tag = $types[0] ?? 'place';
      $img = $photoRef ? unyd_place_photo_url($photoRef, $settings, 1100) : unyd_picsum($city.'-'.$name);

      $rating = isset($p['rating']) ? (float)$p['rating'] : null;
      $ratingCount = isset($p['user_ratings_total']) ? (int)$p['user_ratings_total'] : null;

      $mapsUrl = $pid !== '' ? ('https://www.google.com/maps/place/?q=place_id:'.rawurlencode($pid)) : '';

      $items[] = [
        'id' => $pid ? ('gplaces:'.$pid) : ('gplaces:'.md5($name.$addr)),
        'title' => $name,
        'tag' => (string)$tag,
        'chip' => unyd_guess_chip_from_types($types),
        'meta' => $addr !== '' ? $addr : $city,
        'text' => unyd_norm_text("Spot: {$name} – passend für deinen Plan in {$city}."),
        'img'  => $img,
        'photo'=> $photoRef,
        'rating' => $rating,
        'rating_count' => $ratingCount,
        'url' => $mapsUrl,
      ];

      if (count($items) >= (int)$settings['discover_max']) break;
    }

    if (count($items) < 6) throw new Exception('discover_too_few');

    $trending = array_slice($items, 0, 10);
    $secrets  = array_slice($items, 10, 10);
    if (count($secrets) < 6) $secrets = array_slice($items, 6, 10);
    $secrets = array_map(function($it){ $it['chip'] = 'secret'; return $it; }, $secrets);

    $out = [
      'ok'=>true,
      'source'=>'google-places-legacy',
      'city'=>$city,
      'lat'=>$lat,'lon'=>$lon,
      'items'=>[
        'trending'=>array_values($trending),
        'secrets'=>array_values($secrets),
      ],
      '_debug'=>[
        'ms'=>(int)round((microtime(true)-$t0)*1000),
        'cacheKey'=>$cacheKey,
      ]
    ];

    $ttl = (int)$settings['discover_ttl_min'] * MINUTE_IN_SECONDS;
    set_transient($cacheKey, $out, $ttl);
    delete_transient($lockKey);

    $out['_cache'] = ['hit'=>false,'key'=>$cacheKey];
    return $out;

  } catch (Exception $e) {
    delete_transient($lockKey);

    $base = [
      ['title'=>'Altstadt-Spaziergang','tag'=>'city','chip'=>'all'],
      ['title'=>'Aussichtspunkt','tag'=>'view','chip'=>'view'],
      ['title'=>'Museum','tag'=>'museum','chip'=>'culture'],
      ['title'=>'Park','tag'=>'park','chip'=>'nature'],
      ['title'=>'Streetfood','tag'=>'food','chip'=>'food'],
      ['title'=>'Hidden Corner','tag'=>'secret','chip'=>'secret'],
      ['title'=>'Café Pause','tag'=>'cafe','chip'=>'food'],
      ['title'=>'Sonnenuntergang','tag'=>'view','chip'=>'view'],
    ];
    $fallback = [];
    foreach ($base as $k=>$b) {
      $fallback[] = [
        'id'=>'fallback:'.($k+1).':'.md5($city.'-'.$b['title']),
        'title'=>$b['title'],
        'tag'=>$b['tag'],
        'chip'=>$b['chip'],
        'meta'=>$city,
        'text'=>'Discover Fallback aktiv – externe Quelle temporär nicht erreichbar.',
        'img'=>unyd_picsum($city.'-'.$b['title']),
        'photo'=>'',
        'url'=>'',
      ];
    }

    $out = [
      'ok'=>true,
      'source'=>'fallback-only',
      'city'=>$city,
      'lat'=>$lat,'lon'=>$lon,
      'items'=>[
        'trending'=>array_slice($fallback,0,6),
        'secrets'=>array_slice($fallback,2,6),
      ],
      'note'=>'Provider temporär nicht erreichbar – fallback aktiv.',
      '_debug'=>['error'=>$e->getMessage()],
    ];

    $ttl = min(30 * MINUTE_IN_SECONDS, (int)$settings['discover_ttl_min'] * MINUTE_IN_SECONDS);
    set_transient($cacheKey, $out, $ttl);
    $out['_cache'] = ['hit'=>false,'key'=>$cacheKey];
    return $out;
  }
}

/**
 * =========================================================
 * OPENAI PLAN ENGINE (Responses API + schema strict)
 * =========================================================
 */
function unyd_openai_schema(): array {
  return [
    'type' => 'object',
    'additionalProperties' => false,
    'properties' => [
      'title' => ['type'=>'string'],
      'timezone' => ['type'=>'string'],
      'days' => [
        'type'=>'array',
        'items'=>[
          'type'=>'object',
          'additionalProperties'=>false,
          'properties'=>[
            'date' => ['type'=>'string'],
            'blocks' => [
              'type'=>'array',
              'items'=>[
                'type'=>'object',
                'additionalProperties'=>false,
                'properties'=>[
                  'time'  => ['type'=>'string'],
                  'title' => ['type'=>'string'],
                  'type'  => ['type'=>'string'],
                  'notes' => ['type'=>'string'],
                ],
                'required'=>['time','title','type','notes']
              ]
            ]
          ],
          'required'=>['date','blocks']
        ]
      ],
      'shopping_list' => ['type'=>'array','items'=>['type'=>'string']],
      'tips' => ['type'=>'array','items'=>['type'=>'string']],
    ],
    'required' => ['title','timezone','days','shopping_list','tips']
  ];
}

function unyd_openai_call_plan(array $input, array $settings): array {
  if ((int)$settings['safe_mode'] === 1) throw new Exception('safe_mode');
  if (unyd_cb_is_open('openai', $settings)) throw new Exception('cb_open');

  $key = (string)$settings['openai_api_key'];
  if ($key === '') throw new Exception('openai_missing');

  $schema = unyd_openai_schema();

  $prompt =
    "Du bist UNYD Tagesplan-Engine.\n".
    "Erstelle einen Plan strikt als JSON gemäß Schema.\n".
    "PRIORITÄTEN:\n".
    "1) Plan muss IMMER sinnvoll sein (auch wenn Quellen fehlen).\n".
    "2) Zeiten realistisch, Pausen+Puffer.\n".
    "3) days[0].date MUSS exakt base_date sein.\n".
    "4) Nutze echte Namen aus places_candidates/events_candidates für Block-Titel, wenn möglich (keine generischen Titel).\n".
    "INPUT JSON:\n".wp_json_encode($input, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);

  $body = [
    'model' => (string)$settings['openai_model'],
    'input' => [[
      'role' => 'user',
      'content' => [[ 'type'=>'input_text', 'text'=>$prompt ]]
    ]],
    'text' => [
      'format' => [
        'type' => 'json_schema',
        'name' => 'unyd_plan_v1',
        'strict' => true,
        'schema' => $schema,
      ]
    ],
    'store' => ((int)$settings['openai_store'] === 1),
  ];

  $r = unyd_http_post_json('https://api.openai.com/v1/responses', $body, (int)$settings['plan_timeout'], [
    'Authorization' => 'Bearer '.$key,
  ], 2);

  if (!$r['ok']) { unyd_cb_fail('openai',$settings,'http_error'); throw new Exception('openai_http'); }
  if ((int)$r['code'] < 200 || (int)$r['code'] >= 300) {
    $j = unyd_json_decode_safe($r['body']);
    $msg = (string)($j['error']['message'] ?? '');
    unyd_cb_fail('openai',$settings,'http_'.$r['code']);
    throw new Exception('openai_http_'.$r['code'].($msg?('_'.$msg):''));
  }

  $j = unyd_json_decode_safe($r['body']);

  $outText = '';
  $output = $j['output'] ?? [];
  if (is_array($output)) {
    foreach ($output as $item) {
      if (!is_array($item)) continue;
      if (($item['type'] ?? '') === 'message') {
        $content = $item['content'] ?? [];
        if (is_array($content)) {
          foreach ($content as $c) {
            if (is_array($c) && ($c['type'] ?? '') === 'output_text') {
              $outText = (string)($c['text'] ?? '');
              break 2;
            }
          }
        }
      }
    }
  }
  if (trim($outText) === '') { unyd_cb_fail('openai',$settings,'empty_output'); throw new Exception('openai_empty_output'); }

  $plan = json_decode($outText, true);
  if (!is_array($plan)) { unyd_cb_fail('openai',$settings,'non_json'); throw new Exception('openai_non_json'); }

  unyd_cb_ok('openai');
  return $plan;
}

function unyd_plan_normalize(array $plan, array $input): array {
  if (empty($plan['timezone'])) $plan['timezone'] = (string)($input['timezone'] ?? 'Europe/Berlin');
  if (!isset($plan['shopping_list']) || !is_array($plan['shopping_list'])) $plan['shopping_list'] = [];
  if (!isset($plan['tips']) || !is_array($plan['tips'])) $plan['tips'] = [];
  if (empty($plan['tips'])) $plan['tips'] = ['Tipp: Plane genug Puffer zwischen Spots ein.'];
  if (!isset($plan['days']) || !is_array($plan['days'])) $plan['days'] = [];
  if (empty($plan['title'])) $plan['title'] = 'Dein UNYD Tagesplan';
  return $plan;
}

function unyd_plan_validate(array $plan, string $baseDate): array {
  if (empty($plan['title']) || empty($plan['timezone'])) return [false, 'plan_missing_title_or_tz'];
  if (!isset($plan['days'][0]['date'])) return [false, 'plan_missing_day0'];
  if ((string)$plan['days'][0]['date'] !== $baseDate) return [false, 'plan_date_mismatch'];
  if (!isset($plan['days'][0]['blocks']) || !is_array($plan['days'][0]['blocks'])) return [false, 'plan_blocks_missing'];
  if (count($plan['days'][0]['blocks']) < 2) return [false, 'plan_blocks_too_few'];
  return [true, 'ok'];
}

/**
 * =========================================================
 * RESULT BUILDER
 * =========================================================
 */

/**
 * Post-process plan blocks: pick concrete place/event names from candidates and add distance/meta into notes.
 * Keeps schema compatible (still title/type/time/notes), but makes titles specific.
 */
function unyd_enrich_plan_blocks_with_candidates(array $plan, array $placesCtx, array $eventsAll, array $settings): array {
  if (empty($plan['days'][0]['blocks']) || !is_array($plan['days'][0]['blocks'])) return $plan;

  // Index candidates
  $places = [];
  foreach ($placesCtx as $p) {
    if (!is_array($p) || empty($p['id'])) continue;
    $p['rating'] = isset($p['rating']) ? (float)$p['rating'] : 0.0;
    $p['rating_count'] = isset($p['rating_count']) ? (int)$p['rating_count'] : 0;
    $p['lat'] = isset($p['lat']) ? (float)$p['lat'] : 0.0;
    $p['lon'] = isset($p['lon']) ? (float)$p['lon'] : 0.0;
    $p['has_photo'] = !empty($p['photo']);
    $places[] = $p;
  }

  usort($places, function($a,$b){
    $sa = (int)round(($a['rating'] ?? 0)*100) + min(9999, (int)($a['rating_count'] ?? 0)) + ((int)($a['has_photo'] ?? 0))*100000;
    $sb = (int)round(($b['rating'] ?? 0)*100) + min(9999, (int)($b['rating_count'] ?? 0)) + ((int)($b['has_photo'] ?? 0))*100000;
    return $sb <=> $sa;
  });

  $events = [];
  foreach (($eventsAll ?? []) as $e) {
    if (!is_array($e)) continue;
    $name = (string)($e['name'] ?? '');
    if ($name === '') continue;
    $e['lat'] = isset($e['lat']) ? (float)$e['lat'] : 0.0;
    $e['lon'] = isset($e['lon']) ? (float)$e['lon'] : 0.0;
    $events[] = $e;
  }

  $usedPlace = [];
  $usedEvent = [];

  $pickPlace = function(array $block) use (&$places, &$usedPlace): ?array {
    $t = strtolower((string)($block['type'] ?? ''));
    $want = 'any';
    if (strpos($t,'food') !== false || strpos($t,'restaurant') !== false || strpos($t,'cafe') !== false) $want = 'food';
    else if (strpos($t,'culture') !== false || strpos($t,'museum') !== false || strpos($t,'art') !== false) $want = 'culture';
    else if (strpos($t,'nature') !== false || strpos($t,'park') !== false || strpos($t,'walk') !== false) $want = 'nature';
    else if (strpos($t,'shopping') !== false || strpos($t,'mall') !== false) $want = 'shopping';
    else if (strpos($t,'view') !== false || strpos($t,'sight') !== false || strpos($t,'spot') !== false) $want = 'sight';

    foreach ($places as $p) {
      if (!empty($usedPlace[$p['id']])) continue;
      $chip = strtolower((string)($p['chip'] ?? ''));
      if ($want === 'any' || $chip === $want) {
        $usedPlace[$p['id']] = 1;
        return $p;
      }
    }
    // fallback: any unused
    foreach ($places as $p) {
      if (empty($usedPlace[$p['id']])) { $usedPlace[$p['id']] = 1; return $p; }
    }
    return null;
  };

  $pickEvent = function() use (&$events, &$usedEvent): ?array {
    foreach ($events as $e) {
      $id = (string)($e['id'] ?? md5($e['name'] ?? ''));
      if (!empty($usedEvent[$id])) continue;
      $usedEvent[$id] = 1;
      return $e;
    }
    return null;
  };

  $prev = null;
  $distCalls = 0;

  foreach ($plan['days'][0]['blocks'] as $i => $b) {
    if (!is_array($b)) continue;

    $type = strtolower((string)($b['type'] ?? ''));
    $chosen = null;
    $chosenType = '';

    if (strpos($type,'event') !== false || strpos($type,'concert') !== false || strpos($type,'festival') !== false) {
      $chosen = $pickEvent();
      $chosenType = 'event';
      if ($chosen) {
        $plan['days'][0]['blocks'][$i]['title'] = (string)($chosen['name'] ?? $b['title'] ?? 'Event');
      }
    } else {
      $chosen = $pickPlace($b);
      $chosenType = 'place';
      if ($chosen) {
        $plan['days'][0]['blocks'][$i]['title'] = (string)($chosen['name'] ?? $b['title'] ?? 'Ort');
      }
    }

    // Build nice notes
    $notes = (string)($b['notes'] ?? '');
    $metaParts = [];

    if ($chosenType === 'place' && is_array($chosen)) {
      $addr = trim((string)($chosen['address'] ?? ''));
      if ($addr !== '') $metaParts[] = '📍 '.$addr;
      $r = (float)($chosen['rating'] ?? 0);
      $rc = (int)($chosen['rating_count'] ?? 0);
      if ($r > 0) $metaParts[] = '⭐ '.number_format($r, 1, ',', '').($rc>0 ? ' ('.$rc.')' : '');
      $murl = (string)($chosen['maps'] ?? '');
      if ($murl !== '') $metaParts[] = '🗺️ '.$murl;
    } elseif ($chosenType === 'event' && is_array($chosen)) {
      $venue = trim((string)($chosen['venue'] ?? ''));
      if ($venue !== '') $metaParts[] = '📍 '.$venue;
      $url = (string)($chosen['url'] ?? '');
      if ($url !== '') $metaParts[] = '🎟️ '.$url;
    }

    // Distance from previous chosen location
    if ($chosen && is_array($chosen) && $prev && is_array($prev)) {
      $fromLat = (float)($prev['lat'] ?? 0); $fromLon = (float)($prev['lon'] ?? 0);
      $toLat   = (float)($chosen['lat'] ?? 0); $toLon   = (float)($chosen['lon'] ?? 0);
      if ($fromLat && $fromLon && $toLat && $toLon && $distCalls < 10) {
        try {
          $d = unyd_mapbox_route_distance($fromLat, $fromLon, $toLat, $toLon, $settings, (string)($settings['mapbox_profile'] ?? 'walking'));
          $km = ((int)$d['distance_m']) / 1000.0;
          $min = max(1, (int)round(((int)$d['duration_s']) / 60));
          $metaParts[] = '↔️ ca. '.number_format($km, 1, ',', '').' km • ~'.$min.' min ('.$settings['mapbox_profile'].')';
          $distCalls++;
        } catch (Exception $e) {
          // ignore distance errors silently
        }
      }
    }

    if (!empty($metaParts)) {
      $meta = implode(' • ', $metaParts);
      $notes = trim($notes);
      $notes = ($notes !== '' ? $notes."

" : '') . $meta;
      $plan['days'][0]['blocks'][$i]['notes'] = $notes;
    }

    $prev = $chosen && is_array($chosen) ? $chosen : $prev;
  }

  return $plan;
}


function unyd_build_result_payload(array $plan, array $placesCtx, array $eventsAll, array $settings, string $city, float $lat = 0.0, float $lon = 0.0): array {
  $blocks = [];
  if (isset($plan['days'][0]['blocks']) && is_array($plan['days'][0]['blocks'])) $blocks = $plan['days'][0]['blocks'];

  $timeline = [];
  foreach ($blocks as $b) {
    if (!is_array($b)) continue;
    $timeline[] = [
      'time' => (string)($b['time'] ?? ''),
      'title' => (string)($b['title'] ?? ''),
      'type' => (string)($b['type'] ?? ''),
      'notes' => (string)($b['notes'] ?? ''),
    ];
  }

  // HERO image priority:
  // 1) Google Places city photo via Text Search (city itself)
  // 2) Best Google Place photo from candidates
  // 3) Wikipedia/Wikimedia city image (no key)
  // 4) Mapbox static map (uses your Mapbox token)
  // 5) Picsum fallback
  $hero = [
    'title' => $city,
    'img' => unyd_picsum('hero-'.$city),
    'source' => 'fallback',
    'attribution' => '',
  ];

  // (1) Try to use a real city photo via Google Places Text Search.
  // This gives you a Düsseldorf photo for “Düsseldorf”, instead of a random nearby POI.
  try {
    $cph = unyd_google_city_photo_ref($city, $settings);
    if (!empty($cph['photo'])) {
      $hero['img'] = unyd_place_photo_url((string)$cph['photo'], $settings, 1400);
      $hero['source'] = 'google_places_city_textsearch';
    }
  } catch (Exception $e) {
    // ignore – fallback to candidate photos / wiki / mapbox
  }

  // If no lat/lon passed, try to infer from first place candidate
  if ((!is_finite($lat) || !is_finite($lon) || $lat == 0.0 || $lon == 0.0) && !empty($placesCtx[0]) && is_array($placesCtx[0])) {
    $lat = (float)($placesCtx[0]['lat'] ?? 0);
    $lon = (float)($placesCtx[0]['lon'] ?? 0);
  }

  // If we already have a city-level photo, keep it (don’t overwrite with a random POI photo).
  if (($hero['source'] ?? '') !== 'google_places_city_textsearch') {
    $bestPhoto = '';
    $bestScore = -1;
    foreach ($placesCtx as $p) {
      if (!is_array($p)) continue;
      $photo = (string)($p['photo'] ?? '');
      if ($photo === '') continue;
      $rating = isset($p['rating']) ? (float)$p['rating'] : 0;
      $rc = isset($p['rating_count']) ? (int)$p['rating_count'] : 0;
      $score = (int)round($rating * 100) + min(9999, $rc);
      if ($score > $bestScore) { $bestScore = $score; $bestPhoto = $photo; }
    }
    if ($bestPhoto !== '') {
      $hero['img'] = unyd_place_photo_url($bestPhoto, $settings, 1200);
      $hero['source'] = 'google_places_photo';
    }
  }

  if (($hero['img'] ?? '') === '' || ($hero['source'] ?? '') === 'fallback') {
    $wiki = unyd_wiki_city_image($city, $settings);
    if ($wiki !== '') {
      $hero['img'] = $wiki;
      $hero['source'] = 'wikipedia';
      $hero['attribution'] = 'Wikipedia/Wikimedia';
    } else {
      $static = (is_finite($lat) && is_finite($lon) && abs($lat) <= 90 && abs($lon) <= 180)
        ? unyd_mapbox_static_map_url((float)$lat, (float)$lon, $settings, 1200, 700, 12)
        : '';
      if ($static !== '') {
        $hero['img'] = $static;
        $hero['source'] = 'mapbox_static';
        $hero['attribution'] = 'Mapbox';
      }
    }
  }

  $alternatives = [];
  foreach ($eventsAll as $e) {
    if (!is_array($e)) continue;
    $name = (string)($e['name'] ?? '');
    if ($name === '') continue;
    $alternatives[] = [
      'kind' => 'event',
      'source' => (string)($e['source'] ?? ''),
      'title' => $name,
      'meta' => trim((string)($e['venue'] ?? '')),
      'date' => (string)($e['date'] ?? ''),
      'url'  => (string)($e['url'] ?? ''),
      'img'  => unyd_picsum('event-'.$name),
    ];
    if (count($alternatives) >= 10) break;
  }

  foreach ($placesCtx as $p) {
    if (!is_array($p)) continue;
    $name = (string)($p['name'] ?? '');
    if ($name === '') continue;

    $photo = (string)($p['photo'] ?? '');
    $img = '';
    if ($photo !== '') $img = unyd_place_photo_url($photo, $settings, 950);
    if ($img === '') $img = (string)($p['fallback_image'] ?? unyd_picsum('place-'.$name));

    $alternatives[] = [
      'kind' => 'place',
      'source' => 'google',
      'title' => $name,
      'meta' => (string)($p['address'] ?? ''),
      'date' => '',
      'url'  => (string)($p['maps'] ?? ''),
      'img'  => $img,
      'photo'=> $photo,
      'rating'=> $p['rating'] ?? null,
    ];
    if (count($alternatives) >= 18) break;
  }

  $media = [];
  foreach ($placesCtx as $p) {
    if (!is_array($p)) continue;
    $name = (string)($p['name'] ?? '');
    if ($name === '') continue;

    $photo = (string)($p['photo'] ?? '');
    $img = '';
    if ($photo !== '') $img = unyd_place_photo_url($photo, $settings, 1100);
    if ($img === '') $img = (string)($p['fallback_image'] ?? unyd_picsum('media-'.$name));

    $media[] = [
      'title' => $name,
      'img' => $img,
      'photo' => $photo,
      'url' => (string)($p['maps'] ?? ''),
    ];
    if (count($media) >= 20) break;
  }

  return [
    'hero' => $hero,
    'timeline' => $timeline,
    'alternatives' => $alternatives,
    'media' => $media,
  ];
}

/**
 * =========================================================
 * PLAN LOGIC (billing + idempotency + degrade)
 * =========================================================
 */
function unyd_require_nonce_if_enabled(WP_REST_Request $req, array $settings): bool {
  if ((int)$settings['plan_require_nonce'] !== 1) return true;
  $nonce = (string)$req->get_header('x-wp-nonce');
  return (bool)wp_verify_nonce($nonce, 'wp_rest');
}

function unyd_plan_logic(array $payload, array $settings, string $request_id, int $user_id, array &$health): array {
  $city = sanitize_text_field((string)($payload['city'] ?? ''));
  $date = unyd_parse_date_ymd(sanitize_text_field((string)($payload['date'] ?? '')));
  $days = max(1, min(7, (int)($payload['days'] ?? 1)));
  $startHHMM = sanitize_text_field((string)($payload['start'] ?? '10:00'));
  $endHHMM   = sanitize_text_field((string)($payload['end'] ?? '20:00'));

  if ($city === '') throw new Exception('city_missing');
  if ($date === '') throw new Exception('date_invalid');

  $cached = unyd_idemp_get($request_id, 'plan');
  if (is_array($cached)) {
    $health['sources'][] = 'idempotency:hit';
    return $cached + ['_idempotent'=>true];
  }

  if (!unyd_rate_limit_check($settings)) throw new Exception('rate_limited');

  unyd_tokens_ensure($user_id);

  $costPerDay = max(0, (int)$settings['plan_token_cost']);
  $cost = $costPerDay * $days;

  $dry = ((int)$settings['dry_run_mode'] === 1);
  if ($dry) $cost = 0;

  $balance = unyd_tokens_get($user_id);
  if ($cost > 0 && $balance < $cost) throw new Exception('tokens_insufficient');

  $charge = ['ok'=>true,'idempotent'=>false];
  if ($cost > 0) {
    $charge = unyd_ledger_apply($user_id, $request_id, -$cost, 'plan_generate', [
      'days'=>$days,'city'=>$city,'date'=>$date
    ]);
  }
  $health['idempotent_billing'] = (bool)($charge['idempotent'] ?? false);
  $balance_after = unyd_tokens_get($user_id);

  // Geocode
  try {
    $geo = unyd_mapbox_forward_geocode($city, $settings);
    $health['sources'][] = 'geocode:mapbox';
  } catch (Exception $e) {
    $health['runtime_errors'][] = 'mapbox_failed:'.$e->getMessage();
    if ((int)$settings['nominatim_fallback'] === 1) {
      $geo = unyd_nominatim_fallback($city, $settings);
      $health['sources'][] = 'geocode:nominatim';
    } else {
      throw $e;
    }
  }

  $lat = (float)$geo['lat'];
  $lon = (float)$geo['lon'];

  $win = unyd_build_time_window_utc($date, $startHHMM, $endHHMM, 'Europe/Berlin');
  $tmStart = (string)$win['start_utc'];
  $tmEnd   = (string)$win['end_utc'];

  // Places candidates (LEGACY)
  $placesCtx = [];
  try {
    $raw = unyd_google_places_search_nearby($lat, $lon, $settings);
    foreach ($raw as $p) {
      if (!is_array($p)) continue;
      $name = (string)($p['name'] ?? '');
      if ($name === '') continue;

      $photoRef = '';
      $photos = $p['photos'] ?? [];
      if (is_array($photos) && !empty($photos[0]['photo_reference'])) $photoRef = (string)$photos[0]['photo_reference'];

      $pid = (string)($p['place_id'] ?? '');
      $maps = $pid !== '' ? ('https://www.google.com/maps/place/?q=place_id:'.rawurlencode($pid)) : '';

      $fallbackImg = unyd_picsum($city.'-'.$name);
      $placesCtx[] = [
        'id' => $pid,
        'name' => $name,
        'address' => (string)($p['vicinity'] ?? $p['formatted_address'] ?? ''),
        'lat' => (float)($p['geometry']['location']['lat'] ?? 0),
        'lon' => (float)($p['geometry']['location']['lng'] ?? 0),

        'types' => $p['types'] ?? [],
        'rating' => $p['rating'] ?? null,
        'rating_count' => $p['user_ratings_total'] ?? null,
        'maps' => $maps,
        'photo' => $photoRef,
        'img' => $photoRef ? unyd_place_photo_url($photoRef, $settings, 1100) : $fallbackImg,
        'fallback_image' => $fallbackImg,
      ];
      if (count($placesCtx) >= 18) break;
    }
    $health['sources'][] = 'places:google_legacy';
  } catch (Exception $e) {
    $health['runtime_errors'][] = 'places_failed:'.$e->getMessage();
  }

  // Events candidates
  $eventsAll = [];
  try {
    $ev = unyd_events_logic($lat, $lon, $settings, $tmStart, $tmEnd, $date);
    $eventsAll = $ev['events'] ?? [];
    foreach ((array)($ev['errors'] ?? []) as $er) $health['runtime_errors'][] = 'events:'.$er;
    $health['sources'][] = 'events:ticketmaster+eventbrite';
  } catch (Exception $e) {
    $health['runtime_errors'][] = 'events_failed:'.$e->getMessage();
  }

  // Minimum candidates (never empty)
  while (count($placesCtx) < 10) {
    $placesCtx[] = [
      'id' => '',
      'name' => 'Freier Slot / Spaziergang',
      'address' => $city,
      'types' => ['walk'],
      'rating' => null,
      'maps' => '',
      'photo' => '',
      'img' => unyd_picsum($city.'-walk'),
      'fallback_image' => unyd_picsum($city.'-walk'),
    ];
  }
  $health['counts'] = ['places'=>count($placesCtx), 'events'=>count($eventsAll)];

  // OpenAI input
  $input = [
    'city' => $city,
    'lat' => $lat,
    'lon' => $lon,
    'days' => $days,
    'base_date' => $date,
    'time_window' => ['start'=>$startHHMM,'end'=>$endHHMM],
    'timezone' => 'Europe/Berlin',
    'style' => [
      'pace' => sanitize_text_field((string)($payload['pace'] ?? 'balanced')),
      'budget' => sanitize_text_field((string)($payload['budget'] ?? 'normal')),
      'interests' => is_array($payload['interests'] ?? null) ? $payload['interests'] : [],
    ],
    'places_candidates' => $placesCtx,
    'events_candidates' => $eventsAll,
    'health' => [
      'sources' => $health['sources'],
      'runtime_errors' => $health['runtime_errors'],
      'geo_place_name' => (string)($geo['place_name'] ?? ''),
    ],
    'rules' => [
      'days[0].date must equal base_date exactly',
      'Keep times realistic and include breaks',
      'If sources are empty, still create a good plan using generic activities',
      'shopping_list must exist (can be empty)',
    ],
  ];

  $plan = [];
  try {
    $plan = unyd_openai_call_plan($input, $settings);
    $plan = unyd_plan_normalize($plan, $input);
    [$ok, $why] = unyd_plan_validate($plan, $date);
    if (!$ok) throw new Exception($why);
    $health['sources'][] = 'plan:openai';
  } catch (Exception $e) {
    $health['runtime_errors'][] = 'openai_failed:'.$e->getMessage();

    if ((int)$settings['runtime_degrade_ok'] === 1) {
      $plan = [
        'title' => "UNYD Plan – {$city}",
        'timezone' => 'Europe/Berlin',
        'days' => [[
          'date' => $date,
          'blocks' => [
            ['time'=>$startHHMM,'title'=>'Ankommen & Orientierung','type'=>'start','notes'=>'Kurz in Ruhe ankommen, Route checken.'],
            ['time'=>'12:00','title'=>'Entdecken (Top Spots)','type'=>'explore','notes'=>'Nutze die vorgeschlagenen Orte – starte mit den bestbewerteten.'],
            ['time'=>'14:00','title'=>'Essen & Pause','type'=>'food','notes'=>'Puffer einbauen, entspannt essen.'],
            ['time'=>'16:00','title'=>'Optionales Event','type'=>'event','notes'=>'Wenn ein Event passt: Ticketmaster/Eventbrite checken.'],
            ['time'=>$endHHMM,'title'=>'Ausklang','type'=>'end','notes'=>'Letzter Spot oder Spaziergang, dann Heimweg.'],
          ]
        ]],
        'shopping_list' => [],
        'tips' => ['Tipp: 10–20 Minuten Puffer pro Wechsel einplanen.'],
      ];
      $health['sources'][] = 'plan:fallback';
    } else {
      if ($cost > 0 && empty($charge['idempotent'])) {
        unyd_ledger_apply($user_id, $request_id.'-refund', +$cost, 'plan_refund', ['reason'=>'openai_failed']);
      }
      throw $e;
    }
  }

  // Make block titles concrete (Restaurant XY etc.) and add distance/meta into notes
  $plan = unyd_enrich_plan_blocks_with_candidates($plan, $placesCtx, $eventsAll, $settings);

  $result = unyd_build_result_payload($plan, $placesCtx, $eventsAll, $settings, $city, $lat, $lon);

  $response = [
    'plan' => $plan,
    'result' => $result,
    'meta' => [
      'city' => $city,
      'lat' => $lat,
      'lon' => $lon,
      'tm_window_utc' => ['start'=>$tmStart,'end'=>$tmEnd],
      'cost' => $cost,
      'remainingTokens' => $balance_after,
      'dry_run' => ((int)$settings['dry_run_mode'] === 1),
      'safe_mode' => ((int)$settings['safe_mode'] === 1),
    ],
    'candidates' => [
      'places' => $placesCtx,
      'events' => $eventsAll,
    ],
  ];

  $ttl = max(1, (int)$settings['idemp_ttl_hours']) * HOUR_IN_SECONDS;
  unyd_idemp_set($request_id, 'plan', $response, $ttl);

  return $response;
}

/**
 * =========================================================
 * REST ENDPOINTS (wp-json)
 * =========================================================
 */
add_action('rest_api_init', function () {
  register_rest_route('unyd/v1', '/meta', [
    'methods' => 'GET',
    'permission_callback' => '__return_true',
    'callback' => function(WP_REST_Request $req) {
      $s = unyd_get_settings();
      $rid = unyd_req_id_from_request($req);

      $payload = [
        'version' => UNYD_VER,
        'contract' => UNYD_CONTRACT_VERSION,
        'server' => [
          'php' => PHP_VERSION,
          'wp'  => get_bloginfo('version'),
          'site'=> home_url('/'),
        ],
        'rest' => [
          'mode' => $s['rest_mode'],
          'root_pretty' => rtrim(home_url('/wp-json/'), '/') . '/',
          'root_query'  => home_url('/index.php?rest_route='),
          'unyd_pretty' => rtrim(home_url('/wp-json/unyd/v1'), '/'),
          'unyd_query'  => rtrim(home_url('/index.php?rest_route=/unyd/v1'), '/'),
          'gateway'     => add_query_arg(['unyd_api'=>'meta'], home_url('/')),
        ],
        'missing_keys' => unyd_missing_keys($s),
        'security' => [
          'plan_require_nonce' => (int)$s['plan_require_nonce'],
          'rate_limit_rpm'     => (int)$s['rate_limit_rpm'],
          'safe_mode'          => (int)$s['safe_mode'],
          'cors_public'        => (int)$s['cors_public'],
        ],
      ];

      return new WP_REST_Response(unyd_contract_ok($payload, $rid, ['sources'=>['rest:meta']]), 200);
    }
  ]);

  register_rest_route('unyd/v1', '/tokens', [
    'methods' => 'GET',
    'permission_callback' => function(){ return is_user_logged_in(); },
    'callback' => function(WP_REST_Request $req){
      $s = unyd_get_settings();
      $rid = unyd_req_id_from_request($req);
      $uid = (int)get_current_user_id();
      if (!$uid) return new WP_REST_Response(unyd_contract_err('auth_required','Bitte einloggen', $rid, 401), 401);

      unyd_tokens_ensure($uid);

      $payload = [
        'tokens' => unyd_tokens_get($uid),
        'start_tokens' => (int)$s['start_tokens'],
      ];
      return new WP_REST_Response(unyd_contract_ok($payload, $rid, ['sources'=>['rest:tokens']]), 200);
    }
  ]);

  register_rest_route('unyd/v1', '/discover', [
    'methods' => 'GET',
    'permission_callback' => '__return_true',
    'callback' => function(WP_REST_Request $req){
      $s = unyd_get_settings();
      $rid = unyd_req_id_from_request($req);

      $lat = (float)$req->get_param('lat');
      $lon = (float)$req->get_param('lon');
      $city= sanitize_text_field((string)$req->get_param('city'));
      if ($city === '') $city = 'Deine Nähe';

      if (!is_finite($lat) || !is_finite($lon) || abs($lat)>90 || abs($lon)>180) {
        return new WP_REST_Response(unyd_contract_err('bad_request','Ungültige Koordinaten', $rid, 400), 400);
      }

      $data = unyd_discover_logic($lat, $lon, $city, $s);
      return new WP_REST_Response(unyd_contract_ok($data, $rid, ['sources'=>['rest:discover']]), 200);
    }
  ]);

  register_rest_route('unyd/v1', '/events', [
    'methods' => 'GET',
    'permission_callback' => '__return_true',
    'callback' => function(WP_REST_Request $req){
      $s = unyd_get_settings();
      $rid = unyd_req_id_from_request($req);

      $lat = (float)$req->get_param('lat');
      $lon = (float)$req->get_param('lon');
      if (!is_finite($lat) || !is_finite($lon) || abs($lat)>90 || abs($lon)>180) {
        return new WP_REST_Response(unyd_contract_err('bad_request','Ungültige Koordinaten', $rid, 400), 400);
      }

      $start = sanitize_text_field((string)$req->get_param('start'));
      $end   = sanitize_text_field((string)$req->get_param('end'));
      $date  = sanitize_text_field((string)$req->get_param('date'));

      $data = unyd_events_logic($lat, $lon, $s, $start, $end, $date);
      return new WP_REST_Response(unyd_contract_ok($data, $rid, ['sources'=>['rest:events']]), 200);
    }
  ]);

  register_rest_route('unyd/v1', '/plan', [
    'methods' => 'POST',
    'permission_callback' => '__return_true',
    'callback' => function(WP_REST_Request $req){
      $s = unyd_get_settings();
      $rid = unyd_req_id_from_request($req);

      $health = unyd_contract_health_base();
      $health['sources'][] = 'rest:plan';

      if (!is_user_logged_in()) return new WP_REST_Response(unyd_contract_err('auth_required','Bitte einloggen', $rid, 401, [], $health), 401);
      if (!unyd_rate_limit_check($s)) return new WP_REST_Response(unyd_contract_err('rate_limited','Zu viele Anfragen', $rid, 429, [], $health), 429);
      if (!unyd_require_nonce_if_enabled($req, $s)) return new WP_REST_Response(unyd_contract_err('nonce_invalid','Nonce ungültig', $rid, 403, [], $health), 403);

      $payload = $req->get_json_params();
      if (!is_array($payload)) $payload = [];

      try {
        $uid = (int)get_current_user_id();
        $data = unyd_plan_logic($payload, $s, $rid, $uid, $health);
        return new WP_REST_Response(unyd_contract_ok($data, $rid, $health), 200);
      } catch (Exception $e) {
        $raw = $e->getMessage();
        unyd_set_last_error('plan', $raw, ['request_id'=>$rid]);
        unyd_log('plan_error', ['request_id'=>$rid,'err'=>$raw]);

        $map = [
          'city_missing' => ['bad_request','City fehlt', 400],
          'date_invalid' => ['bad_request','Datum fehlt/ungültig (YYYY-MM-DD)', 400],
          'tokens_insufficient' => ['payment_required','Nicht genug Tokens', 402],
          'rate_limited' => ['rate_limited','Zu viele Anfragen', 429],
          'nonce_invalid' => ['forbidden','Nonce ungültig', 403],
        ];
        if (isset($map[$raw])) {
          [$ec,$msg,$http] = $map[$raw];
          return new WP_REST_Response(unyd_contract_err($ec, $msg, $rid, $http, ['raw'=>$raw], $health), $http);
        }
        return new WP_REST_Response(unyd_contract_err('server_error','Plan fehlgeschlagen', $rid, 500, ['raw'=>$raw], $health), 500);
      }
    }
  ]);

  register_rest_route('unyd/v1', '/photo', [
    'methods' => 'GET',
    'permission_callback' => '__return_true',
    'callback' => function(WP_REST_Request $req){
      $s = unyd_get_settings();
      $rid = unyd_req_id_from_request($req);

      $ref = (string)$req->get_param('ref');
      if ($ref === '') $ref = (string)$req->get_param('name');
      $max  = (int)$req->get_param('max');
      if ($max <= 0) $max = 900;

      try {
        $x = unyd_places_photo_proxy_raw($ref, $max, $s);
        wp_redirect($x['url'], 302);
        exit;
      } catch (Exception $e) {
        unyd_set_last_error('photo', $e->getMessage(), ['ref'=>$ref,'max'=>$max]);
        return new WP_REST_Response(unyd_contract_err('bad_gateway','Photo proxy failed', $rid, 502, ['raw'=>$e->getMessage()]), 502);
      }
    }
  ]);
});

/**
 * =========================================================
 * GATEWAY FALLBACK
 * =========================================================
 */
add_action('parse_request', function($wp){
  $api = isset($_GET['unyd_api']) ? (string)$_GET['unyd_api'] : '';
  if ($api === '') return;

  $s = unyd_get_settings();
  $rid = unyd_req_id_from_request(null);
  $health = unyd_contract_health_base();
  $health['sources'][] = 'gateway:'.$api;

  $send = function($arr, int $http=200) {
    status_header($http);
    nocache_headers();
    header('Content-Type: application/json; charset=utf-8');
    echo wp_json_encode($arr, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    exit;
  };

  if (!unyd_rate_limit_check($s) && $api !== 'photo') {
    $send(unyd_contract_err('rate_limited','Zu viele Anfragen', $rid, 429, [], $health), 429);
  }

  try {
    if ($api === 'meta') {
      $payload = [
        'version' => UNYD_VER,
        'contract' => UNYD_CONTRACT_VERSION,
        'server' => ['php'=>PHP_VERSION,'wp'=>get_bloginfo('version'),'site'=>home_url('/')],
        'rest' => [
          'mode' => $s['rest_mode'],
          'unyd_pretty' => rtrim(home_url('/wp-json/unyd/v1'), '/'),
          'unyd_query'  => rtrim(home_url('/index.php?rest_route=/unyd/v1'), '/'),
          'gateway'     => add_query_arg(['unyd_api'=>'meta'], home_url('/')),
        ],
        'missing_keys' => unyd_missing_keys($s),
        'security' => [
          'plan_require_nonce' => (int)$s['plan_require_nonce'],
          'rate_limit_rpm' => (int)$s['rate_limit_rpm'],
          'safe_mode' => (int)$s['safe_mode'],
        ],
      ];
      $send(unyd_contract_ok($payload, $rid, $health), 200);
    }

    if ($api === 'tokens') {
      if (!is_user_logged_in()) $send(unyd_contract_err('auth_required','Bitte einloggen', $rid, 401, [], $health), 401);
      $uid = (int)get_current_user_id();
      unyd_tokens_ensure($uid);
      $payload = ['tokens'=>unyd_tokens_get($uid),'start_tokens'=>(int)$s['start_tokens']];
      $send(unyd_contract_ok($payload, $rid, $health), 200);
    }

    if ($api === 'discover') {
      $lat = (float)($_GET['lat'] ?? 0);
      $lon = (float)($_GET['lon'] ?? 0);
      $city= sanitize_text_field((string)($_GET['city'] ?? 'Deine Nähe'));
      if (!is_finite($lat) || !is_finite($lon) || abs($lat)>90 || abs($lon)>180) {
        $send(unyd_contract_err('bad_request','Ungültige Koordinaten', $rid, 400, [], $health), 400);
      }
      $data = unyd_discover_logic($lat, $lon, $city, $s);
      $send(unyd_contract_ok($data, $rid, $health), 200);
    }

    if ($api === 'events') {
      $lat = (float)($_GET['lat'] ?? 0);
      $lon = (float)($_GET['lon'] ?? 0);
      if (!is_finite($lat) || !is_finite($lon) || abs($lat)>90 || abs($lon)>180) {
        $send(unyd_contract_err('bad_request','Ungültige Koordinaten', $rid, 400, [], $health), 400);
      }
      $start = sanitize_text_field((string)($_GET['start'] ?? ''));
      $end   = sanitize_text_field((string)($_GET['end'] ?? ''));
      $date  = sanitize_text_field((string)($_GET['date'] ?? ''));
      $data = unyd_events_logic($lat, $lon, $s, $start, $end, $date);
      $send(unyd_contract_ok($data, $rid, $health), 200);
    }

    if ($api === 'photo') {
      $ref = (string)($_GET['ref'] ?? '');
      if ($ref === '') $ref = (string)($_GET['name'] ?? '');
      $max  = (int)($_GET['max'] ?? 900);
      $x = unyd_places_photo_proxy_raw($ref, $max, $s);
      wp_redirect($x['url'], 302);
      exit;
    }

    if ($api === 'plan') {
      if (!is_user_logged_in()) $send(unyd_contract_err('auth_required','Bitte einloggen', $rid, 401, [], $health), 401);

      if ((int)$s['plan_require_nonce'] === 1) {
        $nonce = (string)($_SERVER['HTTP_X_WP_NONCE'] ?? '');
        if (!wp_verify_nonce($nonce, 'wp_rest')) {
          $send(unyd_contract_err('forbidden','Nonce ungültig', $rid, 403, [], $health), 403);
        }
      }

      $raw = file_get_contents('php://input');
      $payload = json_decode($raw, true);
      if (!is_array($payload)) $payload = [];

      $uid = (int)get_current_user_id();
      $data = unyd_plan_logic($payload, $s, $rid, $uid, $health);
      $send(unyd_contract_ok($data, $rid, $health), 200);
    }

    if ($api === 'diff') {
      if (!current_user_can(unyd_admin_cap())) $send(unyd_contract_err('forbidden','Admin required', $rid, 403, [], $health), 403);
      $data = unyd_rest_vs_gateway_diff();
      $send(unyd_contract_ok($data, $rid, $health), 200);
    }

    $send(unyd_contract_err('not_found','Unknown unyd_api', $rid, 404, [], $health), 404);

  } catch (Exception $e) {
    $raw = $e->getMessage();
    unyd_set_last_error('gateway', $raw, ['api'=>$api,'request_id'=>$rid]);
    unyd_log('gateway_error', ['api'=>$api,'request_id'=>$rid,'err'=>$raw]);
    $send(unyd_contract_err('server_error','Gateway failed', $rid, 500, ['raw'=>$raw], $health), 500);
  }
});

/**
 * =========================================================
 * FRONTEND BRIDGE
 * =========================================================
 */
add_action('wp_enqueue_scripts', function(){
  if (is_admin()) return;
  $s = unyd_get_settings();
  $root = unyd_rest_base_url((string)$s['rest_mode']);

  wp_register_script('unyd-core-bridge', '', [], UNYD_VER, true);
  wp_enqueue_script('unyd-core-bridge');
  wp_add_inline_script('unyd-core-bridge',
    'window.UNYDA = ' . wp_json_encode([
      'contract' => UNYD_CONTRACT_VERSION,
      'version'  => UNYD_VER,
      'rest_root'=> $root,
      'nonce'    => wp_create_nonce('wp_rest'),
      'gateway'  => home_url('/?unyd_api='),
    ]) . ';',
    'before'
  );
}, 20);

/**
 * =========================================================
 * ADMIN UI: System + Settings + Cache Center + CRM + Diagnostics
 * =========================================================
 */
add_action('admin_menu', function () {
  if (!current_user_can(unyd_admin_cap())) return;

  add_menu_page(
    'UNYD System',
    'UNYD',
    unyd_admin_cap(),
    UNYD_ADMIN_SLUG,
    'unyd_admin_page_system',
    'dashicons-superhero-alt',
    58
  );

  add_submenu_page(UNYD_ADMIN_SLUG,'UNYD – Settings','Settings', unyd_admin_cap(), UNYD_ADMIN_SLUG_APIS,'unyd_admin_page_settings');
  add_submenu_page(UNYD_ADMIN_SLUG,'UNYD – Diagnostics','Diagnostics', unyd_admin_cap(), UNYD_ADMIN_SLUG_DIAG,'unyd_admin_page_diag');
  add_submenu_page(UNYD_ADMIN_SLUG,'UNYD – Cache Center','Cache Center', unyd_admin_cap(), UNYD_ADMIN_SLUG_CACHE,'unyd_admin_page_cache');
  add_submenu_page(UNYD_ADMIN_SLUG,'UNYD – CRM (Users/Tokens/Ledger)','CRM', unyd_admin_cap(), UNYD_ADMIN_SLUG_CRM,'unyd_admin_page_crm');

  add_submenu_page(
    UNYD_ADMIN_SLUG,
    'UNYD – Provider Tests',
    'Provider Tests',
    unyd_admin_cap(),
    'unyd-provider-tests',
    'unyd_admin_page_provider_tests'
  );
}, 20);

function unyd_admin_notice_box(string $type, string $html): void {
  $cls = 'notice';
  if ($type === 'success') $cls .= ' notice-success';
  elseif ($type === 'warning') $cls .= ' notice-warning';
  elseif ($type === 'error') $cls .= ' notice-error';
  else $cls .= ' notice-info';
  echo '<div class="'.esc_attr($cls).'"><p>'.$html.'</p></div>';
}

function unyd_admin_page_system() {
  if (!current_user_can(unyd_admin_cap())) return;
  $s = unyd_get_settings();
  $missing = unyd_missing_keys($s);
  $err = unyd_get_last_error();

  $gw = function($api, $args = []) {
    return add_query_arg(array_merge(['unyd_api'=>$api], $args), home_url('/'));
  };

  echo '<div class="wrap">';
  echo '<h1>UNYD System</h1>';
  echo '<p><b>Version:</b> '.esc_html(UNYD_VER).' &nbsp; <b>Contract:</b> '.esc_html(UNYD_CONTRACT_VERSION).'</p>';

  if (empty($missing)) {
    unyd_admin_notice_box('success', '<b>Keys OK.</b> Alle Pflicht-Keys gesetzt.');
  } else {
    unyd_admin_notice_box('warning', '<b>Missing Keys:</b> '.esc_html(implode(', ', $missing)));
  }

  if ((int)$s['safe_mode'] === 1) {
    unyd_admin_notice_box('warning', '<b>SAFE MODE ist AN.</b> OpenAI/Provider Calls sind eingeschränkt.');
  }

  echo '<h2>Status</h2>';
  echo '<table class="widefat striped"><tbody>';
  echo '<tr><td><b>REST Mode</b></td><td>'.esc_html($s['rest_mode']).'</td></tr>';
  echo '<tr><td><b>REST Pretty</b></td><td><code>'.esc_html(rtrim(home_url('/wp-json/unyd/v1'), '/').'/meta').'</code></td></tr>';
  echo '<tr><td><b>REST Query</b></td><td><code>'.esc_html(home_url('/index.php?rest_route=/unyd/v1/meta')).'</code></td></tr>';
  echo '<tr><td><b>Gateway Meta</b></td><td><code>'.esc_html($gw('meta')).'</code></td></tr>';
  echo '</tbody></table>';

  echo '<h2>Quick Tests</h2>';
  echo '<p>Wenn /wp-json “Text/HTML” liefert → meistens WAF/IONOS/Rewrite. Gateway ist dann dein sicherer Weg.</p>';
  echo '<ul style="list-style:disc;padding-left:20px">';
  echo '<li><a target="_blank" rel="noopener" href="'.esc_url($gw('meta')).'">Gateway: meta</a></li>';
  echo '<li><a target="_blank" rel="noopener" href="'.esc_url($gw('tokens')).'">Gateway: tokens (logged-in)</a></li>';
  echo '<li><a target="_blank" rel="noopener" href="'.esc_url($gw('discover',['lat'=>51.523,'lon'=>6.929,'city'=>'Bottrop'])).'">Gateway: discover sample</a></li>';
  echo '<li><a target="_blank" rel="noopener" href="'.esc_url($gw('diff')).'">Gateway: rest-vs-gateway diff (admin)</a></li>';
  echo '</ul>';

  echo '<h2>Last Error</h2>';
  if (!empty($err)) {
    echo '<pre style="background:#fff;border:1px solid #ccd0d4;padding:12px;max-width:1200px;overflow:auto;">'.esc_html(wp_json_encode($err, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)).'</pre>';
  } else {
    echo '<p>No error stored.</p>';
  }

  echo '<p><a class="button button-primary" href="'.esc_url(admin_url('admin.php?page='.UNYD_ADMIN_SLUG_DIAG)).'">Open Diagnostics</a> ';
  echo '<a class="button" href="'.esc_url(admin_url('admin.php?page='.UNYD_ADMIN_SLUG_APIS)).'">Open Settings</a></p>';

  echo '</div>';
}

function unyd_admin_page_settings() {
  if (!current_user_can(unyd_admin_cap())) return;
  $s = unyd_get_settings();

  if (isset($_POST['unyd_save']) && check_admin_referer('unyd_save_settings')) {
    $new = $s;
    foreach (unyd_default_settings() as $k=>$v) {
      if (!array_key_exists($k, $_POST)) continue;
      $new[$k] = is_string($_POST[$k]) ? wp_unslash($_POST[$k]) : $_POST[$k];
    }
    foreach ([
      'plan_require_nonce','openai_store','nominatim_fallback','runtime_degrade_ok','dry_run_mode',
      'cors_public','safe_mode','log_ip_hash','redact_logs',
      'eventbrite_auto_org'
    ] as $k) $new[$k] = isset($_POST[$k]) ? 1 : 0;

    unyd_save_settings($new);
    $s = unyd_get_settings();
    unyd_admin_notice_box('success', 'Saved.');
  }

  echo '<div class="wrap"><h1>UNYD – Settings</h1>';
  echo '<form method="post">';
  wp_nonce_field('unyd_save_settings');

  echo '<h2>API Keys</h2>';
  echo '<table class="form-table"><tbody>';
  $fields = [
    ['k'=>'openai_api_key','label'=>'OpenAI API Key','type'=>'password'],
    ['k'=>'openai_model','label'=>'OpenAI Model','type'=>'text'],
    ['k'=>'google_places_api_key','label'=>'Google Places API Key','type'=>'password'],
    ['k'=>'mapbox_token','label'=>'Mapbox Token','type'=>'password'],
    ['k'=>'ticketmaster_api_key','label'=>'Ticketmaster API Key','type'=>'password'],
    ['k'=>'ticketmaster_country','label'=>'TM Country','type'=>'text'],
    ['k'=>'eventbrite_token','label'=>'Eventbrite Token','type'=>'password'],
    ['k'=>'eventbrite_org_id','label'=>'Eventbrite Org ID (optional)','type'=>'text'],
  ];
  foreach ($fields as $f) {
    $k = $f['k'];
    echo '<tr><th><label for="'.esc_attr($k).'">'.esc_html($f['label']).'</label></th><td>';
    echo '<input style="width:560px;max-width:100%" id="'.esc_attr($k).'" name="'.esc_attr($k).'" type="'.esc_attr($f['type']).'" value="'.esc_attr((string)$s[$k]).'">';
    echo '</td></tr>';
  }

  echo '<tr><th>Eventbrite Mode</th><td>';
  echo '<select name="eventbrite_mode">';
  foreach (['auto','org','search'] as $m) {
    echo '<option value="'.esc_attr($m).'" '.selected($s['eventbrite_mode'],$m,false).'>'.esc_html($m).'</option>';
  }
  echo '</select><br><small>auto = Org (auto-resolve) → fallback to Search (no org). search = immer ohne Org-ID (Location Search).</small>';
  echo '</td></tr>';

  echo '<tr><th>Eventbrite Search Radius (km)</th><td>';
  echo '<input name="eventbrite_radius_km" type="number" value="'.esc_attr((string)$s['eventbrite_radius_km']).'" style="width:110px"> ';
  echo '<label style="margin-left:10px"><input type="checkbox" name="eventbrite_auto_org" '.checked((int)$s['eventbrite_auto_org'],1,false).'> Auto-resolve Org ID (wenn leer)</label>';
  echo '</td></tr>';

  echo '</tbody></table>';

  echo '<h2>Routing & Security</h2>';
  echo '<table class="form-table"><tbody>';

  echo '<tr><th>REST Mode</th><td><select name="rest_mode">';
  foreach (['auto','pretty','query'] as $m) echo '<option value="'.esc_attr($m).'" '.selected($s['rest_mode'],$m,false).'>'.esc_html($m).'</option>';
  echo '</select></td></tr>';

  echo '<tr><th>Timeouts</th><td>';
  echo 'HTTP <input name="http_timeout" type="number" value="'.esc_attr((string)$s['http_timeout']).'" style="width:90px"> ';
  echo 'Plan <input name="plan_timeout" type="number" value="'.esc_attr((string)$s['plan_timeout']).'" style="width:90px">';
  echo '</td></tr>';

  echo '<tr><th>Rate limit</th><td>';
  echo 'RPM <input name="rate_limit_rpm" type="number" value="'.esc_attr((string)$s['rate_limit_rpm']).'" style="width:110px">';
  echo '</td></tr>';

  echo '<tr><th>Tokens</th><td>';
  echo 'Start <input name="start_tokens" type="number" value="'.esc_attr((string)$s['start_tokens']).'" style="width:110px"> ';
  echo 'Cost/day <input name="plan_token_cost" type="number" value="'.esc_attr((string)$s['plan_token_cost']).'" style="width:110px">';
  echo '</td></tr>';

  echo '<tr><th>Toggles</th><td>';
  echo '<label><input type="checkbox" name="plan_require_nonce" '.checked((int)$s['plan_require_nonce'],1,false).'> Plan requires nonce</label><br>';
  echo '<label><input type="checkbox" name="runtime_degrade_ok" '.checked((int)$s['runtime_degrade_ok'],1,false).'> Runtime degrade OK</label><br>';
  echo '<label><input type="checkbox" name="nominatim_fallback" '.checked((int)$s['nominatim_fallback'],1,false).'> Nominatim fallback</label><br>';
  echo '<label><input type="checkbox" name="dry_run_mode" '.checked((int)$s['dry_run_mode'],1,false).'> Dry-run mode (no token charge)</label><br>';
  echo '<label><input type="checkbox" name="safe_mode" '.checked((int)$s['safe_mode'],1,false).'> SAFE MODE (disable expensive calls)</label><br>';
  echo '</td></tr>';

  echo '<tr><th>Privacy</th><td>';
  echo '<label><input type="checkbox" name="log_ip_hash" '.checked((int)$s['log_ip_hash'],1,false).'> IP hashing in logs</label><br>';
  echo '<label><input type="checkbox" name="redact_logs" '.checked((int)$s['redact_logs'],1,false).'> Redact logs</label><br>';
  echo '</td></tr>';

  echo '</tbody></table>';

  echo '<p><button class="button button-primary" type="submit" name="unyd_save" value="1">Save</button></p>';
  echo '</form></div>';
}

/**
 * =========================================================
 * DIAGNOSTICS (unverändert)
 * =========================================================
 */
function unyd_http_probe(string $url, int $timeout = 10): array {
  $r = unyd_http_get($url, $timeout, ['Accept'=>'application/json'], 1);
  if (!$r['ok']) return ['ok'=>false,'http'=>0,'ct'=>'','json_like'=>false,'snippet'=>'','error'=>($r['error'] ?? 'http_error')];

  $body = (string)$r['body'];
  $ct   = (string)$r['ct'];
  $code = (int)$r['code'];
  $snippet = substr($body, 0, 220);
  return [
    'ok' => ($code >= 200 && $code < 300),
    'http' => $code,
    'ct' => $ct,
    'json_like' => unyd_is_json_like($body),
    'snippet' => $snippet,
    'waf_hint' => unyd_waf_hint_from_response($code, $ct, $body),
  ];
}

function unyd_selftest_run(): array {
  $s = unyd_get_settings();
  $base = home_url('/');
  $tests = [];

  $tests['gateway_meta'] = [
    'url' => add_query_arg(['unyd_api'=>'meta'], $base),
  ];
  $tests['rest_meta_pretty'] = [
    'url' => rtrim(home_url('/wp-json/unyd/v1/meta'), '/'),
  ];
  $tests['rest_meta_query'] = [
    'url' => home_url('/index.php?rest_route=/unyd/v1/meta'),
  ];
  $tests['gateway_discover_sample'] = [
    'url' => add_query_arg(['unyd_api'=>'discover','lat'=>51.523,'lon'=>6.929,'city'=>'Bottrop'], $base),
  ];

  foreach ($tests as $k => $t) {
    $tests[$k] = array_merge($t, unyd_http_probe((string)$t['url'], 12));
  }

  $note = '';
  $rest = $tests['rest_meta_pretty'];
  if ($rest['ok'] && $rest['json_like'] === false) $note = 'REST liefert kein JSON → wahrscheinlich WAF/IONOS. Gateway ist der sichere Weg.';
  if (!$rest['ok'] && (int)$rest['http'] === 404) $note = 'REST 404 → Gateway nutzen (unyd_api=...).';

  return [
    'server' => [
      'php' => PHP_VERSION,
      'wp' => get_bloginfo('version'),
      'site' => home_url('/'),
      'rest_mode' => (string)$s['rest_mode'],
    ],
    'missing_keys' => unyd_missing_keys($s),
    'tests' => $tests,
    'note' => $note,
  ];
}

function unyd_rest_vs_gateway_diff(): array {
  $base = home_url('/');
  $pairs = [
    ['name'=>'meta','rest'=>rtrim(home_url('/wp-json/unyd/v1/meta'), '/'),'gw'=>add_query_arg(['unyd_api'=>'meta'], $base)],
    ['name'=>'discover','rest'=>rtrim(home_url('/wp-json/unyd/v1/discover'), '/').'?lat=51.523&lon=6.929&city=Bottrop','gw'=>add_query_arg(['unyd_api'=>'discover','lat'=>51.523,'lon'=>6.929,'city'=>'Bottrop'], $base)],
  ];

  $out = [];
  foreach ($pairs as $p) {
    $r1 = unyd_http_probe($p['rest'], 12);
    $r2 = unyd_http_probe($p['gw'], 12);

    $out[] = [
      'name' => $p['name'],
      'rest' => $r1,
      'gateway' => $r2,
      'diff_hint' => ($r1['ok'] && $r2['ok']) ? 'OK' : (($r2['ok'] && !$r1['ok']) ? 'Gateway wins (REST blocked?)' : 'Both fail'),
    ];
  }
  return $out;
}

function unyd_explain_error(string $raw): string {
  $raw = trim($raw);
  if ($raw === '') return 'Kein Fehlertext vorhanden.';
  if (strpos($raw, 'openai_') === 0) return 'OpenAI Call fehlgeschlagen. Prüfe API Key/Model/Timeout. Wenn SAFE MODE an ist: ausschalten.';
  if (strpos($raw, 'gplaces_') === 0) return 'Google Places Fehlermeldung. Prüfe Places Key, Billing, API aktiv, Quoten.';
  if (strpos($raw, 'mapbox_') === 0) return 'Mapbox Fehlermeldung. Prüfe Token + Geocoding API aktiv.';
  if (strpos($raw, 'tm_') === 0) return 'Ticketmaster Fehlermeldung. Prüfe API Key, Country, Quoten.';
  if (strpos($raw, 'eb_') === 0) return 'Eventbrite Fehlermeldung. Prüfe Token/Scopes. Org optional; Search Mode nutzen.';
  if ($raw === 'tokens_insufficient') return 'Nicht genug Tokens. Vergib Tokens im CRM oder reduziere cost/day.';
  if ($raw === 'rate_limited') return 'Rate Limit aktiv. RPM erhöhen oder Client drosseln.';
  if ($raw === 'nonce_invalid') return 'Nonce ungültig. Entweder Nonce im Frontend senden oder plan_require_nonce deaktivieren.';
  if ($raw === 'safe_mode') return 'SAFE MODE ist aktiv. Deaktiviere Safe Mode in Settings.';
  return 'Unbekannt/sonstiges. Siehe Logs + Selftest.';
}

function unyd_admin_page_diag() {
  if (!current_user_can(unyd_admin_cap())) return;

  $bundle = null;
  if (isset($_POST['unyd_run_selftest']) && check_admin_referer('unyd_diag')) {
    $bundle = unyd_selftest_run();
    unyd_admin_notice_box('success', 'Selftest ausgeführt.');
  }

  if (isset($_POST['unyd_export_bundle']) && check_admin_referer('unyd_diag')) {
    $s = unyd_get_settings();
    $safeSettings = $s;
    foreach (['openai_api_key','google_places_api_key','mapbox_token','ticketmaster_api_key','eventbrite_token'] as $k) {
      if (!empty($safeSettings[$k])) $safeSettings[$k] = '***';
    }
    $out = [
      'ts' => time(),
      'site' => home_url('/'),
      'plugin' => ['ver'=>UNYD_VER,'contract'=>UNYD_CONTRACT_VERSION],
      'settings' => $safeSettings,
      'last_error' => unyd_get_last_error(),
      'ring' => unyd_get_ring(),
      'selftest' => unyd_selftest_run(),
    ];
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="unyd-diagnostic-bundle.json"');
    echo wp_json_encode($out, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    exit;
  }

  $err = unyd_get_last_error();
  $explain = '';
  if (!empty($err['message'])) $explain = unyd_explain_error((string)$err['message']);

  echo '<div class="wrap"><h1>UNYD – Diagnostics</h1>';
  echo '<form method="post">';
  wp_nonce_field('unyd_diag');

  echo '<p><button class="button button-primary" name="unyd_run_selftest" value="1">Run Selftest</button> ';
  echo '<button class="button" name="unyd_export_bundle" value="1">Export Diagnostic Bundle (sanitized)</button></p>';

  if (is_array($bundle)) {
    echo '<h2>Selftest Report</h2>';
    echo '<pre style="background:#fff;border:1px solid #ccd0d4;padding:12px;max-width:1200px;overflow:auto;">'.esc_html(wp_json_encode($bundle, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)).'</pre>';
  }

  echo '<h2>REST vs Gateway Diff</h2>';
  $diff = unyd_rest_vs_gateway_diff();
  echo '<pre style="background:#fff;border:1px solid #ccd0d4;padding:12px;max-width:1200px;overflow:auto;">'.esc_html(wp_json_encode($diff, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)).'</pre>';

  echo '<h2>Last Error</h2>';
  if (!empty($err)) {
    echo '<p><b>Explain:</b> '.esc_html($explain).'</p>';
    echo '<pre style="background:#fff;border:1px solid #ccd0d4;padding:12px;max-width:1200px;overflow:auto;">'.esc_html(wp_json_encode($err, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)).'</pre>';
  } else {
    echo '<p>No error stored.</p>';
  }

  echo '</form></div>';
}

/**
 * =========================================================
 * CACHE CENTER (unverändert)
 * =========================================================
 */
function unyd_cache_purge_prefix(string $prefix): int {
  global $wpdb;
  $like = '_transient_%'.$wpdb->esc_like($prefix).'%';
  $opt1 = $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $like));
  $like2 = '_transient_timeout_%'.$wpdb->esc_like($prefix).'%';
  $opt2 = $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $like2));
  return (int)($opt1 + $opt2);
}

function unyd_admin_page_cache() {
  if (!current_user_can(unyd_admin_cap())) return;

  $done = '';
  if (isset($_POST['unyd_purge']) && check_admin_referer('unyd_cache')) {
    $what = sanitize_text_field((string)($_POST['what'] ?? ''));
    if ($what === 'idemp') $n = unyd_cache_purge_prefix(UNYD_IDEMP_PREFIX);
    elseif ($what === 'places') $n = unyd_cache_purge_prefix('unyd_places_v');
    elseif ($what === 'photo') $n = unyd_cache_purge_prefix('unyd_photo_uri_');
    elseif ($what === 'cb') $n = unyd_cache_purge_prefix(UNYD_CB_PREFIX);
    else $n = 0;
    $done = "Purge done: {$n} rows deleted (best-effort).";
    unyd_log('cache_purge', ['what'=>$what,'rows'=>$n]);
  }

  echo '<div class="wrap"><h1>UNYD – Cache Center</h1>';
  echo '<form method="post">';
  wp_nonce_field('unyd_cache');

  if ($done) unyd_admin_notice_box('success', esc_html($done));

  echo '<p>Hier kannst du Caches/Idempotency/CircuitBreaker “resetten”.</p>';
  echo '<table class="form-table"><tbody>';
  echo '<tr><th>Purge</th><td>';
  echo '<select name="what">';
  echo '<option value="idemp">Idempotency cache (responses)</option>';
  echo '<option value="places">Places discover cache</option>';
  echo '<option value="photo">PhotoUri cache</option>';
  echo '<option value="cb">Circuit Breaker states</option>';
  echo '</select> ';
  echo '<button class="button" name="unyd_purge" value="1">Purge</button>';
  echo '</td></tr>';
  echo '</tbody></table>';

  echo '</form></div>';
}

/**
 * =========================================================
 * CRM (unverändert)
 * =========================================================
 */
function unyd_admin_page_crm() {
  if (!current_user_can(unyd_admin_cap())) return;

  global $wpdb;
  $table = unyd_ledger_table();

  if (isset($_POST['unyd_grant']) && check_admin_referer('unyd_crm')) {
    $uid = (int)($_POST['user_id'] ?? 0);
    $amt = (int)($_POST['amount'] ?? 0);
    $reason = sanitize_text_field((string)($_POST['reason'] ?? 'admin_grant'));
    if ($uid > 0 && $amt !== 0) {
      $rid = 'admin-'.wp_generate_uuid4();
      unyd_ledger_apply($uid, $rid, $amt, $reason, ['by'=>get_current_user_id()]);
      unyd_admin_notice_box('success', 'Tokens updated for user #'.esc_html((string)$uid).' (delta '.esc_html((string)$amt).')');
      unyd_log('crm_grant', ['user_id'=>$uid,'delta'=>$amt,'reason'=>$reason]);
    } else {
      unyd_admin_notice_box('error', 'Invalid user/delta.');
    }
  }

  $q = sanitize_text_field((string)($_GET['q'] ?? ''));
  $users = get_users([
    'number' => 20,
    'search' => $q ? '*'.$q.'*' : '',
    'search_columns' => ['user_login','user_email','display_name'],
    'orderby' => 'registered',
    'order' => 'DESC',
  ]);

  $rows = $wpdb->get_results("SELECT * FROM {$table} ORDER BY id DESC LIMIT 60", ARRAY_A);
  if (!is_array($rows)) $rows = [];

  echo '<div class="wrap"><h1>UNYD – CRM</h1>';

  echo '<form method="get" style="margin-bottom:12px">';
  echo '<input type="hidden" name="page" value="'.esc_attr(UNYD_ADMIN_SLUG_CRM).'">';
  echo '<input type="text" name="q" value="'.esc_attr($q).'" placeholder="Search users..." style="width:320px"> ';
  echo '<button class="button">Search</button>';
  echo '</form>';

  echo '<h2>Users (Top 20)</h2>';
  echo '<table class="widefat striped"><thead><tr><th>ID</th><th>User</th><th>Email</th><th>Tokens</th></tr></thead><tbody>';
  foreach ($users as $u) {
    $uid = (int)$u->ID;
    unyd_tokens_ensure($uid);
    echo '<tr>';
    echo '<td>'.esc_html((string)$uid).'</td>';
    echo '<td>'.esc_html($u->user_login).' / '.esc_html($u->display_name).'</td>';
    echo '<td>'.esc_html($u->user_email).'</td>';
    echo '<td><b>'.esc_html((string)unyd_tokens_get($uid)).'</b></td>';
    echo '</tr>';
  }
  if (empty($users)) echo '<tr><td colspan="4">No users.</td></tr>';
  echo '</tbody></table>';

  echo '<h2>Grant / Spend Tokens</h2>';
  echo '<form method="post">';
  wp_nonce_field('unyd_crm');
  echo '<p>User ID: <input type="number" name="user_id" style="width:120px" required> ';
  echo 'Delta: <input type="number" name="amount" style="width:120px" required> ';
  echo 'Reason: <input type="text" name="reason" value="admin_grant" style="width:200px"> ';
  echo '<button class="button button-primary" name="unyd_grant" value="1">Apply</button></p>';
  echo '</form>';

  echo '<h2>Ledger (last 60)</h2>';
  echo '<table class="widefat striped"><thead><tr><th>ID</th><th>User</th><th>Request</th><th>Δ</th><th>Balance</th><th>Reason</th><th>At</th></tr></thead><tbody>';
  foreach ($rows as $r) {
    echo '<tr>';
    echo '<td>'.esc_html((string)$r['id']).'</td>';
    echo '<td>'.esc_html((string)$r['user_id']).'</td>';
    echo '<td><code>'.esc_html((string)$r['request_id']).'</code></td>';
    echo '<td>'.esc_html((string)$r['delta']).'</td>';
    echo '<td><b>'.esc_html((string)$r['balance_after']).'</b></td>';
    echo '<td>'.esc_html((string)$r['reason']).'</td>';
    echo '<td>'.esc_html((string)$r['created_at']).'</td>';
    echo '</tr>';
  }
  if (empty($rows)) echo '<tr><td colspan="7">No ledger rows yet.</td></tr>';
  echo '</tbody></table>';

  echo '</div>';
}

/**
 * =========================================================
 * OPTIONAL CORS (unverändert)
 * =========================================================
 */
add_action('rest_api_init', function() {
  $s = unyd_get_settings();
  if ((int)$s['cors_public'] !== 1) return;

  add_filter('rest_pre_serve_request', function($served, $result, $request, $server) {
    $route = (string)$request->get_route();
    $method = (string)$request->get_method();
    if ($method === 'GET' && (strpos($route, '/unyd/v1/meta') !== false || strpos($route, '/unyd/v1/discover') !== false || strpos($route, '/unyd/v1/events') !== false)) {
      header('Access-Control-Allow-Origin: *');
      header('Vary: Origin');
    }
    return $served;
  }, 10, 4);
});

/**
 * =========================================================
 * WP-CLI (unverändert)
 * =========================================================
 */
if (defined('WP_CLI') && WP_CLI) {
  WP_CLI::add_command('unyd selftest', function() {
    $data = unyd_selftest_run();
    WP_CLI::log(wp_json_encode($data, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
  });
}

/**
 * =========================================================
 * DB upgrader routine
 * =========================================================
 */
function unyd_maybe_upgrade_db(): void {
  $v = (int)get_option(UNYD_DB_VERSION_OPT, 0);
  if ($v < UNYD_DB_VERSION) {
    unyd_ledger_init_db();
  }
}

/**
 * =========================================================
 * Activation / Init
 * =========================================================
 */
register_activation_hook(__FILE__, function(){
  $saved = get_option(UNYD_OPT_KEY, null);
  if (!is_array($saved)) update_option(UNYD_OPT_KEY, unyd_default_settings(), false);
  unyd_ledger_init_db();
});

add_action('init', function() {
  unyd_maybe_upgrade_db();
});

/**
 * =========================================================
 * PROVIDER TESTS – Admin UI (UPGRADED)
 * - Testet Provider + (wo sinnvoll) deinen Endpoint (REST+Gateway) in einem Rutsch
 * - Added: OpenAI test
 * =========================================================
 */

/**
 * Build WP_Http cookie jar from current request (so server-side self-calls can be authenticated if needed)
 */
function unyd_http_cookies_from_globals(): array {
  $cookies = [];
  foreach ($_COOKIE as $name => $value) {
    if ($name === '' || $value === '') continue;
    $cookies[] = new WP_Http_Cookie(['name'=>$name,'value'=>$value]);
  }
  return $cookies;
}

/**
 * Endpoint URLs helper (REST pretty/query + gateway)
 */
function unyd_provider_endpoint_urls(string $kind, array $args = []): array {
  $kind = trim($kind);
  $base = home_url('/');

  if ($kind === 'meta') {
    $restPretty = rtrim(home_url('/wp-json/unyd/v1/meta'), '/');
    $restQuery  = home_url('/index.php?rest_route=/unyd/v1/meta');
    $gw         = add_query_arg(['unyd_api'=>'meta'], $base);
    return ['rest_pretty'=>$restPretty,'rest_query'=>$restQuery,'gateway'=>$gw];
  }

  if ($kind === 'discover') {
    $restPretty = rtrim(home_url('/wp-json/unyd/v1/discover'), '/');
    $restQuery  = home_url('/index.php?rest_route=/unyd/v1/discover');
    $gw         = add_query_arg(['unyd_api'=>'discover'], $base);
    if (!empty($args)) { $restPretty = add_query_arg($args, $restPretty); $restQuery = add_query_arg($args, $restQuery); $gw = add_query_arg($args, $gw); }
    return ['rest_pretty'=>$restPretty,'rest_query'=>$restQuery,'gateway'=>$gw];
  }

  if ($kind === 'events') {
    $restPretty = rtrim(home_url('/wp-json/unyd/v1/events'), '/');
    $restQuery  = home_url('/index.php?rest_route=/unyd/v1/events');
    $gw         = add_query_arg(['unyd_api'=>'events'], $base);
    if (!empty($args)) { $restPretty = add_query_arg($args, $restPretty); $restQuery = add_query_arg($args, $restQuery); $gw = add_query_arg($args, $gw); }
    return ['rest_pretty'=>$restPretty,'rest_query'=>$restQuery,'gateway'=>$gw];
  }

  return ['rest_pretty'=>'','rest_query'=>'','gateway'=>''];
}

function unyd_run_endpoint_checks(array $checksSpec): array {
  // $checksSpec: [['name'=>'REST meta (pretty)','method'=>'GET','url'=>'...'], ...]
  $out = [];
  $cookies = unyd_http_cookies_from_globals();

  foreach ($checksSpec as $c) {
    if (!is_array($c)) continue;
    $name = (string)($c['name'] ?? 'check');
    $method = strtoupper((string)($c['method'] ?? 'GET'));
    $url = (string)($c['url'] ?? '');
    $timeout = (int)($c['timeout'] ?? 12);
    $expectJson = (int)($c['expect_json'] ?? 1);

    $row = [
      'name' => $name,
      'method' => $method,
      'url' => $url,
      'ok' => false,
      'http' => 0,
      'ct' => '',
      'json_like' => false,
      'waf_hint' => '',
      'snippet' => '',
    ];

    if ($url === '') {
      $row['snippet'] = 'missing_url';
      $out[] = $row;
      continue;
    }

    if ($method === 'POST') {
      $payload = is_array($c['body'] ?? null) ? (array)$c['body'] : [];
      $headers = is_array($c['headers'] ?? null) ? (array)$c['headers'] : [];
      $headers = array_merge(['Accept'=>'application/json','Content-Type'=>'application/json; charset=utf-8'], $headers);

      $res = wp_remote_post($url, [
        'timeout' => max(8, $timeout),
        'redirection' => 0,
        'headers' => $headers,
        'body' => wp_json_encode($payload),
        'cookies' => $cookies,
      ]);

      if (is_wp_error($res)) {
        $row['snippet'] = 'http_error: '.$res->get_error_message();
        $out[] = $row;
        continue;
      }

      $row['http'] = (int)wp_remote_retrieve_response_code($res);
      $body = (string)wp_remote_retrieve_body($res);
      $row['ct'] = (string)wp_remote_retrieve_header($res, 'content-type');
      $row['json_like'] = unyd_is_json_like($body);
      $row['snippet'] = substr($body, 0, 260);
      $row['waf_hint'] = unyd_waf_hint_from_response($row['http'], $row['ct'], $body);
      $row['ok'] = ($row['http'] >= 200 && $row['http'] < 300) && ($expectJson ? $row['json_like'] : true);
      $out[] = $row;
      continue;
    }

    // GET
    $r = unyd_http_get($url, $timeout, ['Accept'=>'application/json'], 1);
    if (!$r['ok']) {
      $row['snippet'] = 'http_error: '.(string)($r['error'] ?? 'unknown');
      $out[] = $row;
      continue;
    }
    $row['http'] = (int)$r['code'];
    $body = (string)$r['body'];
    $row['ct'] = (string)$r['ct'];
    $row['json_like'] = unyd_is_json_like($body);
    $row['snippet'] = substr($body, 0, 260);
    $row['waf_hint'] = unyd_waf_hint_from_response($row['http'], $row['ct'], $body);
    $row['ok'] = ($row['http'] >= 200 && $row['http'] < 300) && ($expectJson ? $row['json_like'] : true);
    $out[] = $row;
  }

  return $out;
}

function unyd_admin_page_provider_tests() {
  if (!current_user_can(unyd_admin_cap())) return;

  $s = unyd_get_settings();

  $lat  = isset($_GET['lat']) ? (float) $_GET['lat'] : 51.523;
  $lon  = isset($_GET['lon']) ? (float) $_GET['lon'] : 6.929;
  $city = isset($_GET['city']) ? sanitize_text_field((string) $_GET['city']) : 'Bottrop';

  // UI toggle for Eventbrite without org
  $ebNoOrg = isset($_GET['eb_no_org']) ? (int)$_GET['eb_no_org'] : 0;

  $result = get_transient('unyd_provider_test_last_result');
  if (!is_array($result)) $result = [];

  echo '<div class="wrap"><h1>UNYD – Provider Tests</h1>';
  echo '<p>Hier prüfst du serverseitig: (1) Provider-Key/Token greift (2) dein System-Endpunkt liefert JSON (REST + Gateway).</p>';
  echo '<p><b>Google Places läuft hier bewusst über LEGACY (maps.googleapis.com) – identisch zum Browser-Test.</b></p>';

  echo '<form method="get" action="">';
  echo '<input type="hidden" name="page" value="unyd-provider-tests">';
  echo '<table class="form-table"><tbody>';
  echo '<tr><th>City</th><td><input name="city" value="'.esc_attr($city).'" style="width:320px"></td></tr>';
  echo '<tr><th>Lat / Lon</th><td><input name="lat" value="'.esc_attr((string)$lat).'" style="width:140px"> <input name="lon" value="'.esc_attr((string)$lon).'" style="width:140px"></td></tr>';
  echo '<tr><th>Eventbrite</th><td>';
  echo '<label><input type="checkbox" name="eb_no_org" value="1" '.checked($ebNoOrg,1,false).'> Ohne Org-ID (Search)</label>';
  echo '<br><small>Wenn aktiv: Test nutzt /events/search/ (Location), Org wird ignoriert.</small>';
  echo '</td></tr>';
  echo '</tbody></table>';
  echo '<p><button class="button">Update Location</button></p>';
  echo '</form>';

  $btn = function(string $label, string $action) use ($lat, $lon, $city, $ebNoOrg) {
    $url = admin_url('admin-post.php');
    $nonce = wp_create_nonce('unyd_provider_test');
    echo '<form method="post" action="'.esc_url($url).'" style="display:inline-block;margin-right:10px;margin-bottom:8px;">';
    echo '<input type="hidden" name="_wpnonce" value="'.esc_attr($nonce).'">';
    echo '<input type="hidden" name="action" value="unyd_provider_test">';
    echo '<input type="hidden" name="t" value="'.esc_attr($action).'">';
    echo '<input type="hidden" name="lat" value="'.esc_attr((string)$lat).'">';
    echo '<input type="hidden" name="lon" value="'.esc_attr((string)$lon).'">';
    echo '<input type="hidden" name="city" value="'.esc_attr((string)$city).'">';
    echo '<input type="hidden" name="eb_no_org" value="'.esc_attr((string)$ebNoOrg).'">';
    echo '<button class="button button-primary">'.esc_html($label).'</button>';
    echo '</form>';
  };

  echo '<h2>One-Click Tests</h2>';
  $btn('Test Mapbox Geocode (+ meta endpoint)', 'mapbox');
  $btn('Test Google Places Nearby (+ discover endpoint)', 'gplaces');
  $btn('Test Ticketmaster (+ events endpoint)', 'ticketmaster');
  $btn('Test Eventbrite Token (/users/me) (+ events endpoint)', 'eventbrite_me');
  $btn('Test Eventbrite (Auto: Org→Search) (+ events endpoint)', 'eventbrite_auto');
  $btn('Test OpenAI (schema JSON)', 'openai');

  echo '<hr><h2>Last Result</h2>';

  if (!empty($result)) {
    $badge = function($ok) {
      $c = $ok ? '#2e7d32' : '#b71c1c';
      $t = $ok ? 'OK' : 'FAIL';
      return '<span style="display:inline-block;padding:4px 10px;border-radius:999px;background:'.$c.';color:#fff;font-weight:700;">'.$t.'</span>';
    };

    echo '<table class="widefat striped"><tbody>';
    echo '<tr><td><b>Provider</b></td><td>'.esc_html((string)($result['provider'] ?? '')).'</td></tr>';
    echo '<tr><td><b>Status</b></td><td>'.$badge(!empty($result['ok'])).' &nbsp; HTTP: <code>'.esc_html((string)($result['http'] ?? '')).'</code></td></tr>';
    echo '<tr><td><b>Message</b></td><td>'.esc_html((string)($result['message'] ?? '')).'</td></tr>';
    echo '<tr><td><b>Hint</b></td><td>'.esc_html((string)($result['hint'] ?? '')).'</td></tr>';
    echo '<tr><td><b>URL</b></td><td><code>'.esc_html((string)($result['url'] ?? '')).'</code></td></tr>';
    echo '</tbody></table>';

    if (!empty($result['snippet'])) {
      echo '<h3>Snippet</h3>';
      echo '<pre style="background:#fff;border:1px solid #ccd0d4;padding:12px;max-width:1200px;overflow:auto;">'
        . esc_html((string)$result['snippet'])
        . '</pre>';
    }

    if (!empty($result['checks']) && is_array($result['checks'])) {
      echo '<h3>Endpoint Checks</h3>';
      echo '<table class="widefat striped"><thead><tr>';
      echo '<th>Status</th><th>Name</th><th>Method</th><th>HTTP</th><th>JSON?</th><th>WAF Hint</th><th>URL</th>';
      echo '</tr></thead><tbody>';
      foreach ($result['checks'] as $c) {
        if (!is_array($c)) continue;
        $ok = !empty($c['ok']);
        echo '<tr>';
        echo '<td>'.$badge($ok).'</td>';
        echo '<td>'.esc_html((string)($c['name'] ?? '')).'</td>';
        echo '<td><code>'.esc_html((string)($c['method'] ?? '')).'</code></td>';
        echo '<td><code>'.esc_html((string)($c['http'] ?? '')).'</code></td>';
        echo '<td>'.(!empty($c['json_like']) ? 'yes' : 'no').'</td>';
        echo '<td>'.esc_html((string)($c['waf_hint'] ?? '')).'</td>';
        echo '<td><code>'.esc_html((string)($c['url'] ?? '')).'</code></td>';
        echo '</tr>';
      }
      echo '</tbody></table>';

      // show small snippets
      echo '<h4>Check Snippets</h4>';
      echo '<pre style="background:#fff;border:1px solid #ccd0d4;padding:12px;max-width:1200px;overflow:auto;">';
      foreach ($result['checks'] as $c) {
        if (!is_array($c)) continue;
        $name = (string)($c['name'] ?? 'check');
        $snip = (string)($c['snippet'] ?? '');
        if ($snip === '') continue;
        echo esc_html("[".$name."]\n".$snip."\n\n");
      }
      echo '</pre>';
    }
  } else {
    echo '<p>No test executed yet.</p>';
  }

  echo '<hr><h2>Current Settings Snapshot (no secrets)</h2>';
  $safe = $s;
  foreach (['openai_api_key','google_places_api_key','mapbox_token','ticketmaster_api_key','eventbrite_token'] as $k) {
    if (!empty($safe[$k])) $safe[$k] = '***set***';
  }
  echo '<pre style="background:#fff;border:1px solid #ccd0d4;padding:12px;max-width:1200px;overflow:auto;">'
    . esc_html(wp_json_encode($safe, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES))
    . '</pre>';

  echo '</div>';
}

/**
 * Handler: run provider tests (server-side)
 */
add_action('admin_post_unyd_provider_test', function () {
  if (!current_user_can(unyd_admin_cap())) wp_die('Forbidden', 403);
  if (!check_admin_referer('unyd_provider_test')) wp_die('Bad nonce', 403);

  $s = unyd_get_settings();

  $t    = sanitize_text_field((string)($_POST['t'] ?? ''));
  $lat  = (float)($_POST['lat'] ?? 0);
  $lon  = (float)($_POST['lon'] ?? 0);
  $city = sanitize_text_field((string)($_POST['city'] ?? 'Bottrop'));
  $ebNoOrg = (int)($_POST['eb_no_org'] ?? 0);

  $out = [
    'provider' => $t,
    'ok' => false,
    'http' => 0,
    'message' => '',
    'hint' => '',
    'url' => '',
    'snippet' => '',
    'checks' => [],
  ];

  // Prepare endpoint checks (always include meta; plus relevant endpoint)
  $checks = [];
  $metaUrls = unyd_provider_endpoint_urls('meta');
  $checks[] = ['name'=>'Gateway meta','method'=>'GET','url'=>$metaUrls['gateway']];
  $checks[] = ['name'=>'REST meta (pretty)','method'=>'GET','url'=>$metaUrls['rest_pretty']];
  $checks[] = ['name'=>'REST meta (query)','method'=>'GET','url'=>$metaUrls['rest_query']];

  // helpers for discover/events
  $dateYmd = gmdate('Y-m-d');
  try { $dateYmd = current_time('Y-m-d'); } catch (Exception $e) {}
  $win = null;
  try { $win = unyd_build_time_window_utc($dateYmd, '10:00', '20:00', 'Europe/Berlin'); } catch (Exception $e) { $win = ['start_utc'=>'','end_utc'=>'']; }

  try {
    if ($t === 'mapbox') {
      $geo = unyd_mapbox_forward_geocode($city, $s);
      $out['ok'] = true;
      $out['http'] = 200;
      $out['message'] = 'Mapbox geocode ok: '.$geo['place_name'].' ('.$geo['lat'].','.$geo['lon'].')';
      $out['hint'] = 'Wenn hier FAIL: Token/Restrictions prüfen.';
      $out['snippet'] = wp_json_encode($geo, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);

      // mapbox hat keinen eigenen endpoint -> nur meta checks
    }

    elseif ($t === 'gplaces') {
      $places = unyd_google_places_search_nearby($lat, $lon, $s);
      $out['ok'] = true;
      $out['http'] = 200;
      $out['message'] = 'Google Places LEGACY ok: '.count($places).' places returned';
      $out['hint'] = 'Wenn du status REQUEST_DENIED/INVALID_REQUEST bekommst: Key/Billing/API/Restrictions prüfen.';
      $out['snippet'] = wp_json_encode(array_slice($places, 0, 2), JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
      $out['url'] = 'https://maps.googleapis.com/maps/api/place/nearbysearch/json?location='.$lat.','.$lon.'&radius='.(int)$s['discover_radius_m'].'&type=...&key=***';

      // endpoint: discover
      $dUrls = unyd_provider_endpoint_urls('discover', ['lat'=>$lat,'lon'=>$lon,'city'=>$city]);
      $checks[] = ['name'=>'Gateway discover','method'=>'GET','url'=>$dUrls['gateway']];
      $checks[] = ['name'=>'REST discover (pretty)','method'=>'GET','url'=>$dUrls['rest_pretty']];
      $checks[] = ['name'=>'REST discover (query)','method'=>'GET','url'=>$dUrls['rest_query']];
    }

    elseif ($t === 'ticketmaster') {
      $key = (string)$s['ticketmaster_api_key'];
      $url = 'https://app.ticketmaster.com/discovery/v2/events.json'
        .'?apikey='.rawurlencode($key)
        .'&latlong='.rawurlencode($lat.','.$lon)
        .'&radius=20&unit=km&size=1';
      $r = unyd_http_get($url, (int)$s['http_timeout']);
      $out['url'] = $url;
      if (!$r['ok']) throw new Exception('tm_http:'.($r['error'] ?? 'unknown'));
      $out['http'] = (int)$r['code'];
      $out['snippet'] = substr((string)$r['body'], 0, 700);

      if ($out['http'] >= 200 && $out['http'] < 300) {
        $out['ok'] = true;
        $out['message'] = 'Ticketmaster OK (Discovery).';
        $out['hint'] = 'Wenn 401: falscher Key/kein Discovery Key.';
      } else {
        $out['message'] = 'Ticketmaster FAIL.';
        $out['hint'] = ($out['http'] === 401) ? '401 = Key ungültig/falscher Produkttyp (Discovery Key!).' : 'HTTP '.$out['http'].' – prüfe Response/Sperren.';
      }

      // endpoint: events
      $eUrls = unyd_provider_endpoint_urls('events', [
        'lat'=>$lat,'lon'=>$lon,
        'start'=>(string)($win['start_utc'] ?? ''),
        'end'=>(string)($win['end_utc'] ?? ''),
        'date'=>$dateYmd
      ]);
      $checks[] = ['name'=>'Gateway events','method'=>'GET','url'=>$eUrls['gateway']];
      $checks[] = ['name'=>'REST events (pretty)','method'=>'GET','url'=>$eUrls['rest_pretty']];
      $checks[] = ['name'=>'REST events (query)','method'=>'GET','url'=>$eUrls['rest_query']];
    }

    elseif ($t === 'eventbrite_me') {
      $token = (string)$s['eventbrite_token'];
      $url = 'https://www.eventbriteapi.com/v3/users/me/';
      $r = unyd_http_get($url, (int)$s['http_timeout'], [
        'Authorization' => 'Bearer '.$token,
      ]);
      $out['url'] = $url;
      if (!$r['ok']) throw new Exception('eb_http:'.($r['error'] ?? 'unknown'));
      $out['http'] = (int)$r['code'];
      $out['snippet'] = substr((string)$r['body'], 0, 700);

      if ($out['http'] >= 200 && $out['http'] < 300) {
        $out['ok'] = true;
        $out['message'] = 'Eventbrite Token OK (/users/me).';
        $out['hint'] = 'Token ist gültig. Auto-Test (Org→Search) ist als Nächstes sinnvoll.';
      } else {
        $out['message'] = 'Eventbrite Token FAIL.';
        $out['hint'] = ($out['http'] === 401) ? '401 = Token ungültig/abgelaufen.' : 'HTTP '.$out['http'].' – prüfe Token/Scopes.';
      }

      // endpoint: events
      $eUrls = unyd_provider_endpoint_urls('events', [
        'lat'=>$lat,'lon'=>$lon,
        'start'=>(string)($win['start_utc'] ?? ''),
        'end'=>(string)($win['end_utc'] ?? ''),
        'date'=>$dateYmd
      ]);
      $checks[] = ['name'=>'Gateway events','method'=>'GET','url'=>$eUrls['gateway']];
      $checks[] = ['name'=>'REST events (pretty)','method'=>'GET','url'=>$eUrls['rest_pretty']];
      $checks[] = ['name'=>'REST events (query)','method'=>'GET','url'=>$eUrls['rest_query']];
    }

    elseif ($t === 'eventbrite_auto') {
      // honor checkbox "ohne org"
      if ($ebNoOrg === 1) {
        $url = add_query_arg([
          'location.latitude' => $lat,
          'location.longitude'=> $lon,
          'location.within'   => max(1,(int)$s['eventbrite_radius_km']).'km',
          'expand'            => 'venue',
          'sort_by'           => 'date',
          'page'              => 1,
        ], 'https://www.eventbriteapi.com/v3/events/search/');

        $r = unyd_http_get($url, (int)$s['http_timeout'], unyd_eventbrite_headers($s));
        $out['url'] = $url;
        if (!$r['ok']) throw new Exception('eb_search_http:'.($r['error'] ?? 'unknown'));
        $out['http'] = (int)$r['code'];
        $out['snippet'] = substr((string)$r['body'], 0, 900);

        if ($out['http'] >= 200 && $out['http'] < 300) {
          $out['ok'] = true;
          $out['message'] = 'Eventbrite SEARCH OK (ohne Org-ID).';
          $out['hint'] = 'Das ist der Modus, mit dem du sofort im Frontend weiterarbeiten kannst.';
        } else {
          $out['message'] = 'Eventbrite SEARCH FAIL.';
          $out['hint'] = 'HTTP '.$out['http'].' – prüfe Token/Scopes/Restrictions.';
        }
      } else {
        try {
          $orgId = unyd_eventbrite_resolve_org_id($s);
          if ($orgId !== '') {
            $url = 'https://www.eventbriteapi.com/v3/organizations/'.rawurlencode($orgId).'/events/?status=live,started&order_by=start_asc';
            $r = unyd_http_get($url, (int)$s['http_timeout'], unyd_eventbrite_headers($s));
            $out['url'] = $url;
            if (!$r['ok']) throw new Exception('eb_http:'.($r['error'] ?? 'unknown'));
            $out['http'] = (int)$r['code'];
            $out['snippet'] = substr((string)$r['body'], 0, 900);

            if ($out['http'] >= 200 && $out['http'] < 300) {
              $out['ok'] = true;
              $out['message'] = 'Eventbrite ORG OK (auto-resolved org_id='.$orgId.').';
              $out['hint'] = 'Auto-Org funktioniert. Falls du trotzdem “public events in der Nähe” willst: Checkbox “ohne org” nutzen.';
            } else {
              throw new Exception('eb_org_http_'.$out['http']);
            }
          } else {
            throw new Exception('eb_no_org_resolved');
          }
        } catch (Exception $e) {
          $url = add_query_arg([
            'location.latitude' => $lat,
            'location.longitude'=> $lon,
            'location.within'   => max(1,(int)$s['eventbrite_radius_km']).'km',
            'expand'            => 'venue',
            'sort_by'           => 'date',
            'page'              => 1,
          ], 'https://www.eventbriteapi.com/v3/events/search/');

          $r = unyd_http_get($url, (int)$s['http_timeout'], unyd_eventbrite_headers($s));
          $out['url'] = $url;
          if (!$r['ok']) throw new Exception('eb_search_http:'.($r['error'] ?? 'unknown'));
          $out['http'] = (int)$r['code'];
          $out['snippet'] = "ORG failed → fallback SEARCH\n".$e->getMessage()."\n\n".substr((string)$r['body'], 0, 900);

          if ($out['http'] >= 200 && $out['http'] < 300) {
            $out['ok'] = true;
            $out['message'] = 'Eventbrite AUTO: Org failed → SEARCH OK.';
            $out['hint'] = 'Perfekt: ohne Org-ID läuft es. Du kannst Eventbrite jetzt direkt im Frontend nutzen.';
          } else {
            $out['message'] = 'Eventbrite AUTO FAIL.';
            $out['hint'] = 'Org & Search fail. Prüfe Token/Scopes.';
          }
        }
      }

      // endpoint: events
      $eUrls = unyd_provider_endpoint_urls('events', [
        'lat'=>$lat,'lon'=>$lon,
        'start'=>(string)($win['start_utc'] ?? ''),
        'end'=>(string)($win['end_utc'] ?? ''),
        'date'=>$dateYmd
      ]);
      $checks[] = ['name'=>'Gateway events','method'=>'GET','url'=>$eUrls['gateway']];
      $checks[] = ['name'=>'REST events (pretty)','method'=>'GET','url'=>$eUrls['rest_pretty']];
      $checks[] = ['name'=>'REST events (query)','method'=>'GET','url'=>$eUrls['rest_query']];
    }

    elseif ($t === 'openai') {
      // Minimal schema test (cheap): use your existing schema + a tiny input
      $input = [
        'city' => $city,
        'lat' => $lat,
        'lon' => $lon,
        'days' => 1,
        'base_date' => $dateYmd,
        'time_window' => ['start'=>'10:00','end'=>'12:00'],
        'timezone' => 'Europe/Berlin',
        'style' => ['pace'=>'balanced','budget'=>'normal','interests'=>[]],
        'places_candidates' => [
          ['id'=>'','name'=>'Test Spot','address'=>$city,'types'=>['walk'],'rating'=>null,'maps'=>'','photo'=>'','img'=>unyd_picsum('test'),'fallback_image'=>unyd_picsum('test')]
        ],
        'events_candidates' => [],
        'health' => ['sources'=>['provider_test'],'runtime_errors'=>[],'geo_place_name'=>$city],
        'rules' => ['days[0].date must equal base_date exactly','shopping_list must exist (can be empty)'],
      ];

      $plan = unyd_openai_call_plan($input, $s);
      $out['ok'] = true;
      $out['http'] = 200;
      $out['message'] = 'OpenAI OK (schema strict).';
      $out['hint'] = 'Wenn FAIL: Key/Model/Timeout oder SAFE MODE prüfen.';
      $out['snippet'] = wp_json_encode([
        'title'=>$plan['title'] ?? '',
        'timezone'=>$plan['timezone'] ?? '',
        'day0'=>$plan['days'][0]['date'] ?? '',
        'blocks_count'=>isset($plan['days'][0]['blocks']) && is_array($plan['days'][0]['blocks']) ? count($plan['days'][0]['blocks']) : 0,
      ], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    }

    else {
      throw new Exception('unknown_test');
    }

  } catch (Exception $e) {
    $out['ok'] = false;
    if (!$out['message']) $out['message'] = 'Exception: '.$e->getMessage();
    if (!$out['hint'])    $out['hint'] = 'Siehe Message + Snippet. Prüfe Keys/Restrictions/Billing/SAFE MODE.';
    if (!$out['snippet']) $out['snippet'] = 'Exception: '.$e->getMessage();
  }

  // Run endpoint checks
  $out['checks'] = unyd_run_endpoint_checks($checks);

  set_transient('unyd_provider_test_last_result', $out, 10 * MINUTE_IN_SECONDS);

  $redir = admin_url('admin.php?page=unyd-provider-tests');
  $redir = add_query_arg([
    'lat' => $lat,
    'lon' => $lon,
    'city'=> $city,
    'eb_no_org' => $ebNoOrg ? 1 : 0,
  ], $redir);

  wp_safe_redirect($redir);
  exit;
});