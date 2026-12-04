<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class QBridgeConnectionConfigTest extends TestCase
{
    protected function setUp(): void
    {
        require_once dirname(__DIR__, 3) . '/public/q-bridge/includes/connection_config.php';
        q_bridge_clear_connection_config_cache();
    }

    public function test_defaults_include_agent_label_and_empty_target(): void
    {
        $d = q_bridge_connection_defaults();
        $this->assertArrayHasKey('enabled', $d);
        $this->assertSame('Q. Vernal', $d['agent_label']);
        $this->assertSame('Ask Q', $d['ui_label']);
        $this->assertSame('/q-bridge/widget/assets/icons/q-vernal.png', $d['avatar_url']);
        $this->assertSame('', $d['sanctum_url']);
        $this->assertSame('', $d['agent_id']);
    }

    public function test_normalize_avatar_url_accepts_relative_and_https(): void
    {
        $rel = q_bridge_normalize_avatar_url('/uploads/q-bridge/companion-avatar.png');
        $this->assertTrue($rel['success']);
        $this->assertSame('/uploads/q-bridge/companion-avatar.png', $rel['avatar_url']);

        $https = q_bridge_normalize_avatar_url('https://cdn.example.com/vera.png');
        $this->assertTrue($https['success']);
        $this->assertSame('https://cdn.example.com/vera.png', $https['avatar_url']);

        $bad = q_bridge_normalize_avatar_url('../etc/passwd');
        $this->assertFalse($bad['success']);

        $http = q_bridge_normalize_avatar_url('http://insecure.example/x.png');
        $this->assertFalse($http['success']);
    }
}
