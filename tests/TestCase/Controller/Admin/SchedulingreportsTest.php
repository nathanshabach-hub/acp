<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin;

use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use DOMDocument;
use DOMXPath;

final class SchedulingreportsTest extends TestCase
{
    use IntegrationTestTrait;

    public function testStudentAndSchoolReportFiltersLoadRegisteredSchools(): void
    {
        $db = ConnectionManager::get('default');
        $adminId = $db->execute('SELECT id FROM admins LIMIT 1')->fetchColumn(0);
        $registration = $db->execute(
            "SELECT cs.slug, u.id FROM conventionseasons cs
             JOIN conventionregistrations cr ON cr.conventionseason_id = cs.id AND cr.status = 1
             JOIN users u ON u.id = cr.user_id AND u.user_type = 'School'
             LIMIT 1"
        )->fetch('assoc');
        if (!$adminId || !$registration) {
            $this->markTestSkipped('An administrator and an approved school registration are required.');
        }

        $this->session(['admin_id' => (int)$adminId, 'sess_admin_header_season_id' => 0]);
        foreach (['bystudents', 'byschools'] as $action) {
            $this->get('/admin/schedulingreports/' . $action . '/' . $registration['slug']);
            $this->assertResponseOk();
            $document = new DOMDocument();
            $previous = libxml_use_internal_errors(true);
            $document->loadHTML((string)$this->_response->getBody());
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
            $options = (new DOMXPath($document))->query('//select[@id="school_id"]/option[@value="' . (int)$registration['id'] . '"]');
            $this->assertCount(1, $options);
        }
    }
}
