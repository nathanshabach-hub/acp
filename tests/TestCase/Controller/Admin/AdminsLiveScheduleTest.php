<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin;

use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;

final class AdminsLiveScheduleTest extends TestCase
{
    use IntegrationTestTrait;

    public function testLiveScheduleFeedRequiresSeasonSelection(): void
    {
        $adminId = ConnectionManager::get('default')
            ->execute('SELECT id FROM admins LIMIT 1')
            ->fetchColumn(0);
        if (!$adminId) {
            $this->markTestSkipped('An administrator account is required.');
        }

        $this->session(['admin_id' => (int)$adminId, 'sess_admin_header_season_id' => 0]);
        $this->get('/admin/admins/liveschedulefeed');
        $this->assertResponseCode(400);

        $body = (string)$this->_response->getBody();
        $decoded = json_decode($body, true);
        $this->assertIsArray($decoded);
        $this->assertSame('Please select a convention season first.', $decoded['error'] ?? null);
    }
}
