<?php
declare(strict_types=1);

namespace App\Test\TestCase\Scheduling;

use App\Scheduling\LiveKnockoutStore;
use Cake\Datasource\ConnectionManager;
use DomainException;
use PHPUnit\Framework\TestCase;

class LiveKnockoutStoreTest extends TestCase
{
    private $db;
    private LiveKnockoutStore $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->db = ConnectionManager::get('default');
        $this->db->execute('CREATE TEMPORARY TABLE conventionseasons (id BIGINT PRIMARY KEY, knockout_schedule_token VARCHAR(64) NULL) ENGINE=InnoDB');
        $this->db->execute('CREATE TEMPORARY TABLE schedulingtimings (
            id BIGINT PRIMARY KEY, conventionseasons_id INT, event_id INT, schedule_category INT,
            round_number INT, match_number INT, is_bye INT, schtimeautoid1 BIGINT, schtimeautoid2 BIGINT,
            user_id INT, user_id_opponent INT, group_name VARCHAR(255), group_name_opponent VARCHAR(255)
        ) ENGINE=InnoDB');
        $this->db->execute('CREATE TEMPORARY TABLE knockout_match_results (
            schedulingtiming_id BIGINT PRIMARY KEY, winner_key VARCHAR(40), recorded_by_user_id BIGINT, modified DATETIME
        ) ENGINE=InnoDB');
        $this->db->execute('CREATE TEMPORARY TABLE conventionregistrations (id INT PRIMARY KEY, user_id INT, conventionseason_id INT) ENGINE=InnoDB');
        $this->db->execute('CREATE TEMPORARY TABLE crstudentevents (conventionregistration_id INT, conventionseason_id INT, event_id INT, student_id INT, group_name VARCHAR(255)) ENGINE=InnoDB');
        $this->db->execute('CREATE TEMPORARY TABLE judgeevaluations (id BIGINT PRIMARY KEY, conventionseason_id INT, slug VARCHAR(255)) ENGINE=InnoDB');
        $this->db->execute('CREATE TEMPORARY TABLE judgeevaluationmarks (id BIGINT PRIMARY KEY, judgeevaluation_id BIGINT) ENGINE=InnoDB');
        $this->db->execute('INSERT INTO conventionseasons VALUES (1,NULL)');
        $this->db->execute("INSERT INTO schedulingtimings VALUES
            (1,1,1,2,1,1,0,0,0,11,12,NULL,NULL),
            (2,1,1,2,1,2,0,0,0,13,14,NULL,NULL),
            (3,1,1,2,2,1,0,1,2,0,0,NULL,NULL),
            (4,1,1,2,2,2,0,1,2,0,0,NULL,NULL),
            (5,1,2,3,1,1,0,0,0,50,50,'A','B')");
        $this->db->execute('INSERT INTO conventionregistrations VALUES (10,50,1)');
        $this->db->execute("INSERT INTO crstudentevents VALUES (10,1,2,300,'A'),(10,1,2,400,'A'),(10,1,2,301,'B')");
        $this->store = new LiveKnockoutStore($this->db);
    }

    protected function tearDown(): void
    {
        foreach (['judgeevaluationmarks', 'judgeevaluations', 'crstudentevents', 'conventionregistrations', 'knockout_match_results', 'schedulingtimings', 'conventionseasons'] as $table) {
            $this->db->execute('DROP TEMPORARY TABLE IF EXISTS ' . $table);
        }
        parent::tearDown();
    }

    public function testResultsAdvanceAndLaterResultsProtectCorrections(): void
    {
        $allow = static function (): void {};
        $this->store->saveResult(1, 1, 1, '1:2', '', 9, $allow);
        $this->store->saveResult(1, 1, 2, '2:1', '', 9, $allow);
        $draw = $this->store->load(1, 1);
        self::assertSame(['1:2', '2:1'], array_column($draw['matches'][3]['sides'], 'key'));
        self::assertSame(['1:1', '2:2'], array_column($draw['matches'][4]['sides'], 'key'));
        $this->store->saveResult(1, 1, 4, '1:1', '', 9, $allow);
        try {
            $this->store->saveResult(1, 1, 1, '1:1', '1:2', 9, $allow);
            self::fail('A dependent result must block correction.');
        } catch (DomainException $error) {
            self::assertStringContainsString('later match results', $error->getMessage());
        }
        $this->store->saveResult(1, 1, 4, null, '1:1', 9, $allow);
        $this->store->saveResult(1, 1, 1, '1:1', '1:2', 9, $allow);
        self::assertSame('1:1', $this->store->load(1, 1)['results'][1]);
    }

    public function testRerunsAndResultWritesBlockEachOther(): void
    {
        $allow = static function (): void {};
        $token = $this->store->startScheduling(1, null, true);
        try {
            $this->store->saveResult(1, 1, 1, '1:1', '', 9, $allow);
            self::fail('A running schedule must block results.');
        } catch (DomainException $error) {
            self::assertStringContainsString('Scheduling is in progress', $error->getMessage());
        }
        $this->store->finishScheduling(1, $token);
        $this->store->saveResult(1, 1, 1, '1:1', '', 9, $allow);
        $this->expectException(DomainException::class);
        $this->store->startScheduling(1, null, true);
    }

    public function testStaleOrUnauthorizedChangesDoNotOverwrite(): void
    {
        $allow = static function (): void {};
        $this->store->saveResult(1, 1, 1, '1:1', '', 9, $allow);
        try {
            $this->store->saveResult(1, 1, 1, '1:2', '', 9, $allow);
            self::fail('A stale form must not overwrite a result.');
        } catch (DomainException $error) {
            self::assertStringContainsString('changed since', $error->getMessage());
        }
        try {
            $this->store->saveResult(1, 1, 1, '1:2', '1:1', 9, static function (): void {
                throw new DomainException('Access denied.');
            });
            self::fail('A denied request must not save a result.');
        } catch (DomainException $error) {
            self::assertSame('Access denied.', $error->getMessage());
        }
        self::assertSame('1:1', $this->store->load(1, 1)['results'][1]);
    }

    public function testCombinedTeamMembersAndSameSchoolTeamsStayDistinct(): void
    {
        $draw = $this->store->load(1, 2);
        $members = $this->store->entrantStudents(1, 2, $draw['matches']);
        self::assertSame([300, 400], $members['5:1']);
        self::assertSame([301], $members['5:2']);
    }

    public function testSeasonResetOnlyClearsThatSeasonsResults(): void
    {
        $this->store->saveResult(1, 1, 1, '1:1', '', 9, static function (): void {});
        $this->db->execute("INSERT INTO schedulingtimings VALUES (6,2,1,2,1,1,0,0,0,21,22,NULL,NULL)");
        $this->db->execute("INSERT INTO knockout_match_results VALUES (6,'6:1',9,NOW())");

        $this->db->execute("INSERT INTO judgeevaluations VALUES
            (1,1,'knockout-placement-1-1-1'),(2,1,'manual-evaluation'),(3,2,'knockout-placement-2-1-1')");
        $this->db->execute('INSERT INTO judgeevaluationmarks VALUES (1,1),(2,2),(3,3)');

        self::assertSame(1, $this->store->clearSeasonResults(1));
        self::assertSame(2, (int)$this->db->execute('SELECT COUNT(*) FROM judgeevaluations')->fetchColumn(0));
        self::assertSame(2, (int)$this->db->execute('SELECT COUNT(*) FROM judgeevaluationmarks')->fetchColumn(0));
        self::assertSame([], $this->store->load(1, 1)['results']);
        self::assertSame('6:1', $this->store->load(2, 1)['results'][6]);
    }

    public function testConcurrentSchedulerRequestsAreExclusive(): void
    {
        $name = 'knockout-lock-' . bin2hex(random_bytes(6));
        ConnectionManager::setConfig($name, ConnectionManager::getConfig('default'));
        $secondDb = ConnectionManager::get($name);
        $other = new LiveKnockoutStore($secondDb);
        $lock = $this->store->acquireSchedulerLock(1);
        try {
            try {
                $other->acquireSchedulerLock(1);
                self::fail('Concurrent scheduler requests must be blocked.');
            } catch (DomainException $error) {
                self::assertStringContainsString('Another scheduling request', $error->getMessage());
            }
        } finally {
            $this->store->releaseSchedulerLock($lock);
            ConnectionManager::drop($name);
        }
    }
}
