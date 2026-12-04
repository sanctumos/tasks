<?php
/**
 * Companion chat connection — enable/disable + Sanctum target (URL + agent) + branding.
 * Stored in Tasks app_settings; UI gated by q_bridge_is_ui_enabled().
 * Defaults keep the historical Ask Q / Q. Vernal branding; instances override via settings.
 */
declare(strict_types=1);

const Q_BRIDGE_CONNECTION_SETTING_KEY = 'q_bridge.connection';
const Q_BRIDGE_DEFAULT_AGENT_LABEL = 'Q. Vernal';
const Q_BRIDGE_DEFAULT_UI_LABEL = 'Ask Q';
const Q_BRIDGE_DEFAULT_AVATAR_URL = '/q-bridge/widget/assets/icons/q-vernal.png';

/**
 * @return array{enabled: bool, sanctum_url: string, agent_id: string, agent_label: string, ui_label: string, avatar_url: string}
 */
function q_bridge_connection_defaults(): array
{
    $label = trim((string)(getenv('TASKS_Q_BRIDGE_AGENT_LABEL') ?: ''));
    if ($label === '') {
        $label = Q_BRIDGE_DEFAULT_AGENT_LABEL;
    }
    $ui = trim((string)(getenv('TASKS_Q_BRIDGE_UI_LABEL') ?: ''));
    if ($ui === '') {
        $ui = Q_BRIDGE_DEFAULT_UI_LABEL;
    }
    $avatar = trim((string)(getenv('TASKS_Q_BRIDGE_AVATAR_URL') ?: ''));
    if ($avatar === '') {
        $avatar = Q_BRIDGE_DEFAULT_AVATAR_URL;
    }

    return [
        // When no app_settings row exists, fall back to TASKS_Q_BRIDGE_ENABLED env
        // (default true for existing DSC installs). Explicit settings always win.
        'enabled' => defined('TASKS_Q_BRIDGE_ENABLED') ? (bool)TASKS_Q_BRIDGE_ENABLED : true,
        'sanctum_url' => '',
        'agent_id' => '',
        'agent_label' => $label,
        'ui_label' => $ui,
        'avatar_url' => $avatar,
    ];
}

/**
 * Allowlisted companion avatar URL: same-origin path or https URL.
 */
function q_bridge_normalize_avatar_url(string $raw): array
{
    $url = trim($raw);
    if ($url === '') {
        return ['success' => true, 'avatar_url' => Q_BRIDGE_DEFAULT_AVATAR_URL];
    }
    if (strlen($url) > 500) {
        return ['success' => false, 'error' => 'Avatar URL is too long'];
    }
    if (str_contains($url, '..') || str_contains($url, "\0") || preg_match('/\s/', $url)) {
        return ['success' => false, 'error' => 'Avatar URL has invalid characters'];
    }
    if (str_starts_with($url, '/')) {
        if (!preg_match('#^/[a-zA-Z0-9._/-]+$#', $url)) {
            return ['success' => false, 'error' => 'Avatar path is not allowlisted'];
        }
        return ['success' => true, 'avatar_url' => $url];
    }
    if (preg_match('#^https://[a-zA-Z0-9._~:/?#\[\]@!$&\'()*+,;=%-]+$#', $url)) {
        return ['success' => true, 'avatar_url' => $url];
    }
    return ['success' => false, 'error' => 'Avatar URL must be a root-relative path or https:// URL'];
}

function q_bridge_ensure_tasks_core_loaded(): void
{
    if (function_exists('getAppSetting')) {
        return;
    }
    $publicRoot = dirname(__DIR__, 2);
    require_once $publicRoot . '/includes/config.php';
    require_once $publicRoot . '/includes/functions.php';
}

/** @var array<string, mixed>|null */
$GLOBALS['q_bridge_connection_config_cache'] = null;

function q_bridge_clear_connection_config_cache(): void
{
    $GLOBALS['q_bridge_connection_config_cache'] = null;
}

/**
 * @return array{enabled: bool, sanctum_url: string, agent_id: string, agent_label: string, ui_label: string, avatar_url: string}
 */
function q_bridge_get_connection_config(): array
{
    if (is_array($GLOBALS['q_bridge_connection_config_cache'] ?? null)) {
        /** @var array{enabled: bool, sanctum_url: string, agent_id: string, agent_label: string, ui_label: string, avatar_url: string} */
        return $GLOBALS['q_bridge_connection_config_cache'];
    }

    $cfg = q_bridge_connection_defaults();
    try {
        q_bridge_ensure_tasks_core_loaded();
        $raw = getAppSetting(Q_BRIDGE_CONNECTION_SETTING_KEY);
        if ($raw !== null && $raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                if (array_key_exists('enabled', $decoded)) {
                    $parsed = filter_var($decoded['enabled'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
                    if ($parsed !== null) {
                        $cfg['enabled'] = $parsed;
                    }
                }
                if (isset($decoded['sanctum_url']) && is_string($decoded['sanctum_url'])) {
                    $cfg['sanctum_url'] = trim($decoded['sanctum_url']);
                }
                if (isset($decoded['agent_id']) && is_string($decoded['agent_id'])) {
                    $cfg['agent_id'] = trim($decoded['agent_id']);
                }
                if (isset($decoded['agent_label']) && is_string($decoded['agent_label'])) {
                    $label = trim($decoded['agent_label']);
                    if ($label !== '') {
                        $cfg['agent_label'] = $label;
                    }
                }
                if (isset($decoded['ui_label']) && is_string($decoded['ui_label'])) {
                    $ui = trim($decoded['ui_label']);
                    if ($ui !== '') {
                        $cfg['ui_label'] = $ui;
                    }
                }
                if (isset($decoded['avatar_url']) && is_string($decoded['avatar_url'])) {
                    $avatar = q_bridge_normalize_avatar_url($decoded['avatar_url']);
                    if (!empty($avatar['success'])) {
                        $cfg['avatar_url'] = (string)$avatar['avatar_url'];
                    }
                }
            }
        }
    } catch (Throwable $e) {
        // Fall back to defaults if Tasks DB unavailable.
    }

    $GLOBALS['q_bridge_connection_config_cache'] = $cfg;
    return $cfg;
}

function q_bridge_is_ui_enabled(): bool
{
    // Hard kill-switch via env still works even if settings say on.
    if (defined('TASKS_Q_BRIDGE_ENABLED') && !TASKS_Q_BRIDGE_ENABLED) {
        return false;
    }
    $cfg = q_bridge_get_connection_config();
    return !empty($cfg['enabled']);
}

/**
 * @param array<string, mixed> $input
 * @return array{success: bool, error?: string, config?: array{enabled: bool, sanctum_url: string, agent_id: string, agent_label: string, ui_label: string, avatar_url: string}}
 */
function q_bridge_save_connection_config(array $input, ?int $actorUserId = null): array
{
    q_bridge_ensure_tasks_core_loaded();

    $enabled = !empty($input['enabled']);
    $sanctumUrl = trim((string)($input['sanctum_url'] ?? ''));
    $agentId = trim((string)($input['agent_id'] ?? ''));
    $agentLabel = trim((string)($input['agent_label'] ?? ''));
    if ($agentLabel === '') {
        $agentLabel = Q_BRIDGE_DEFAULT_AGENT_LABEL;
    }
    $uiLabel = trim((string)($input['ui_label'] ?? ''));
    if ($uiLabel === '') {
        $uiLabel = Q_BRIDGE_DEFAULT_UI_LABEL;
    }
    $avatarNorm = q_bridge_normalize_avatar_url((string)($input['avatar_url'] ?? ''));
    if (empty($avatarNorm['success'])) {
        return ['success' => false, 'error' => $avatarNorm['error'] ?? 'Invalid avatar URL'];
    }
    $avatarUrl = (string)$avatarNorm['avatar_url'];

    if ($sanctumUrl !== '') {
        if (!preg_match('#^https?://#i', $sanctumUrl)) {
            return ['success' => false, 'error' => 'Sanctum URL must start with http:// or https://'];
        }
        if (strlen($sanctumUrl) > 500) {
            return ['success' => false, 'error' => 'Sanctum URL is too long'];
        }
    }
    if ($agentId !== '' && !preg_match('/^[a-zA-Z0-9._:-]{1,120}$/', $agentId)) {
        return ['success' => false, 'error' => 'Agent id has invalid characters'];
    }
    if (strlen($agentLabel) > 80) {
        return ['success' => false, 'error' => 'Agent display name is too long'];
    }
    if (strlen($uiLabel) > 80) {
        return ['success' => false, 'error' => 'UI label is too long'];
    }

    $cfg = [
        'enabled' => $enabled,
        'sanctum_url' => $sanctumUrl,
        'agent_id' => $agentId,
        'agent_label' => $agentLabel,
        'ui_label' => $uiLabel,
        'avatar_url' => $avatarUrl,
    ];

    $json = json_encode($cfg, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    if ($json === false) {
        return ['success' => false, 'error' => 'Could not encode connection settings'];
    }

    $result = setAppSetting(Q_BRIDGE_CONNECTION_SETTING_KEY, $json, $actorUserId);
    if (empty($result['success'])) {
        return ['success' => false, 'error' => $result['error'] ?? 'Could not save connection settings'];
    }

    q_bridge_clear_connection_config_cache();
    return ['success' => true, 'config' => $cfg];
}

/**
 * Persist an uploaded companion avatar under public/uploads/q-bridge/ (deploy-preserved).
 *
 * @return array{success: bool, error?: string, avatar_url?: string}
 */
function q_bridge_store_companion_avatar_upload(array $file): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['success' => false, 'error' => 'No avatar file uploaded'];
    }
    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        return ['success' => false, 'error' => 'Avatar upload failed'];
    }
    $tmp = (string)($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return ['success' => false, 'error' => 'Avatar upload missing'];
    }
    $size = (int)($file['size'] ?? 0);
    if ($size <= 0 || $size > 512 * 1024) {
        return ['success' => false, 'error' => 'Avatar must be an image under 512 KB'];
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = (string)$finfo->file($tmp);
    $extByMime = [
        'image/png' => 'png',
        'image/jpeg' => 'jpg',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
    ];
    if (!isset($extByMime[$mime])) {
        return ['success' => false, 'error' => 'Avatar must be PNG, JPEG, WebP, or GIF'];
    }
    $ext = $extByMime[$mime];

    $publicRoot = dirname(__DIR__, 2);
    $dir = $publicRoot . '/uploads/q-bridge';
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        return ['success' => false, 'error' => 'Could not create avatar upload directory'];
    }

    // One stable filename per extension family; wipe siblings so old formats do not linger.
    foreach (glob($dir . '/companion-avatar.*') ?: [] as $old) {
        @unlink($old);
    }
    $dest = $dir . '/companion-avatar.' . $ext;
    if (!move_uploaded_file($tmp, $dest)) {
        return ['success' => false, 'error' => 'Could not save avatar file'];
    }
    @chmod($dest, 0644);

    return [
        'success' => true,
        'avatar_url' => '/uploads/q-bridge/companion-avatar.' . $ext,
    ];
}
