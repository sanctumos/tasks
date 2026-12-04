<?php
/**
 * Companion chat — floating webchat bubble (logged-in users; gated by Settings → Ask Q / companion).
 */
require_once dirname(__DIR__) . '/q-bridge/includes/connection_config.php';

if (!isLoggedIn() || !q_bridge_is_ui_enabled()) {
    return;
}

require_once dirname(__DIR__) . '/q-bridge/includes/page_context.php';

$conn = q_bridge_get_connection_config();
$qTitle = trim((string)($conn['agent_label'] ?? '')) !== ''
    ? (string)$conn['agent_label']
    : Q_BRIDGE_DEFAULT_AGENT_LABEL;
$qUiLabel = trim((string)($conn['ui_label'] ?? '')) !== ''
    ? (string)$conn['ui_label']
    : Q_BRIDGE_DEFAULT_UI_LABEL;
$qAvatar = trim((string)($conn['avatar_url'] ?? '')) !== ''
    ? (string)$conn['avatar_url']
    : Q_BRIDGE_DEFAULT_AVATAR_URL;
$qColor = '#4a5568';
$qChatterUsername = trim((string)($_SESSION['username'] ?? ''));
$askQPageContext = [];
$layoutUser = getCurrentUser();
if ($layoutUser) {
    $askQPageContext = q_bridge_enrich_page_context(
        q_bridge_detect_admin_page_context(),
        $layoutUser
    );
}
$qGreeting = 'Hi — I\'m ' . $qTitle . '. Ask me anything about your tasks.';
?>
<link rel="stylesheet" href="/q-bridge/widget/assets/css/widget.css?v=7">
<script src="/q-bridge/widget/assets/js/markdown-lite.js?v=1"></script>
<script src="/q-bridge/widget/assets/js/composer-paste.js?v=1"></script>
<script src="/q-bridge/widget/assets/js/chat-widget.js?v=18"></script>
<script>
window.TASKS_ASK_Q_PAGE = <?= json_encode($askQPageContext, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
document.addEventListener('DOMContentLoaded', function () {
    if (typeof SanctumChat === 'undefined') {
        return;
    }
    try {
        SanctumChat.init({
            apiBase: '/q-bridge/api/v1/',
            useSessionAuth: true,
            apiKey: 'session',
            csrfToken: <?= json_encode(getCsrfToken(), JSON_UNESCAPED_UNICODE) ?>,
            position: 'bottom-right',
            theme: 'light',
            title: <?= json_encode($qTitle, JSON_UNESCAPED_UNICODE) ?>,
            uiLabel: <?= json_encode($qUiLabel, JSON_UNESCAPED_UNICODE) ?>,
            avatarUrl: <?= json_encode($qAvatar, JSON_UNESCAPED_UNICODE) ?>,
            chatterUsername: <?= json_encode($qChatterUsername, JSON_UNESCAPED_UNICODE) ?>,
            primaryColor: <?= json_encode($qColor) ?>,
            greeting: <?= json_encode($qGreeting, JSON_UNESCAPED_UNICODE) ?>,
            persistSession: true,
            historyLimit: 6,
            autoOpen: false,
            pageContext: window.TASKS_ASK_Q_PAGE || null
        });
    } catch (e) {
        console.warn('Companion chat widget failed to init', e);
    }
});
</script>
