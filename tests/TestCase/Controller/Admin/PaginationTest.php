<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin;

use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use DOMDocument;
use DOMXPath;

final class PaginationTest extends TestCase
{
    use IntegrationTestTrait;

    public function testServerPaginatedListsExposeNextPage(): void
    {
        $db = ConnectionManager::get('default');
        $adminId = $db->execute('SELECT id FROM admins LIMIT 1')->fetchColumn(0);
        if (!$adminId) {
            $this->markTestSkipped('An administrator is required.');
        }
        $this->session(['admin_id' => (int)$adminId, 'sess_admin_header_season_id' => 0]);

        $lists = [
            ['/admin/users/teachers', "SELECT COUNT(*) FROM users WHERE user_type = 'Teacher_Parent'", 20],
            ['/admin/users/students', "SELECT COUNT(*) FROM users WHERE user_type = 'Student'", 20],
            ['/admin/judgeevaluations', 'SELECT COUNT(*) FROM judgeevaluations', 50],
        ];
        $checked = 0;
        foreach ($lists as [$url, $countSql, $limit]) {
            if ((int)$db->execute($countSql)->fetchColumn(0) <= $limit) {
                continue;
            }
            $checked++;
            $this->configRequest(['headers' => ['X-Requested-With' => '']]);
            $this->get($url);
            $this->assertResponseOk();
            $next = $this->responseXPath()->query('//*[@id="pagingLinks"]/li[contains(@class, "next")]/a')->item(0);
            $this->assertNotNull($next);
            parse_str((string)parse_url($next->getAttribute('href'), PHP_URL_QUERY), $query);
            $this->assertSame('2', $query['page'] ?? null);

            $this->configRequest(['headers' => ['X-Requested-With' => 'XMLHttpRequest']]);
            $this->get($next->getAttribute('href'));
            $this->assertResponseOk();
            $this->assertResponseContains('2 of ');
        }
        if ($checked === 0) {
            $this->markTestSkipped('A list with more than one page is required.');
        }
    }

    public function testSubmissionTablesIncludeMoreThanOneHundredMatchingRows(): void
    {
        $db = ConnectionManager::get('default');
        $adminId = $db->execute('SELECT id FROM admins LIMIT 1')->fetchColumn(0);
        if (!$adminId) {
            $this->markTestSkipped('An administrator is required.');
        }
        $this->session(['admin_id' => (int)$adminId, 'sess_admin_header_season_id' => 0]);

        $lists = [
            ['/admin/eventsubmissions/guidelinebreach', 'guideline_breach', 'guideline_breach != 0'],
            ['/admin/eventsubmissions/commandperformance', 'command_performance', 'command_performance = 1'],
        ];
        $checked = 0;
        foreach ($lists as [$url, $tableId, $condition]) {
            $count = (int)$db->execute('SELECT COUNT(*) FROM eventsubmissions WHERE ' . $condition)->fetchColumn(0);
            if ($count <= 100) {
                continue;
            }
            $checked++;
            $this->get($url);
            $this->assertResponseOk();
            $this->assertCount($count, $this->responseXPath()->query('//table[@id="' . $tableId . '"]/tbody/tr'));
        }
        if ($checked === 0) {
            $this->markTestSkipped('A submission table with more than 100 entries is required.');
        }
    }

    private function responseXPath(): DOMXPath
    {
        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML((string)$this->_response->getBody());
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return new DOMXPath($document);
    }
}
