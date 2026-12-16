<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license http://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\CustomAlerts\tests\Integration;

use Piwik\Common;
use Piwik\Date;
use Piwik\Db;
use Piwik\Plugins\CustomAlerts\Model;

/**
 * @group CustomAlerts
 * @group ModelTest
 * @group Plugins
 */
class ModelTest extends BaseTest
{
    public function setUp(): void
    {
        parent::setUp();

        $this->createAlert('Initial1', 'day');
        $this->createAlert('Initial2', 'week', array($this->idSite, $this->idSite2));
        $this->createAlert('Initial3', 'month', array($this->idSite2));
        $this->setUser();
    }

    private function createAlert(
        $name,
        $period = 'week',
        $idSites = null,
        $metric = 'nb_visits',
        $report = 'MultiSites_getOne',
        $login = 'superUserLogin',
        $description = ''
    ) {
        if (is_null($idSites)) {
            $idSites = $this->idSite;
        }
        if (!is_array($idSites)) {
            $idSites = array($idSites);
        }

        $emails       = array('test1@example.com', 'test2@example.com');
        $phoneNumbers = array('0123456789');

        $id = $this->model->createAlert($name, $idSites, $login, $period, 0, $emails, $phoneNumbers, $metric, 'less_than', 5, $comparedTo = 1, $report, 'matches_exactly', 'Piwik', ['email', 'mobile'], '', '', $description);
        return $id;
    }

    public function test_install_ShouldNotFailAndActuallyCreateTheDatabases()
    {
        $this->assertContainTables(array('alert', 'alert_site', 'alert_triggered'));

        $columns = Db::fetchAll('show columns from ' . Common::prefixTable('alert'));
        $this->assertCount(18, $columns);

        $columns = Db::fetchAll('show columns from ' . Common::prefixTable('alert_site'));
        $this->assertCount(2, $columns);

        $columns = Db::fetchAll('show columns from ' . Common::prefixTable('alert_triggered'));
        $this->assertCount(24, $columns);
    }

    private function assertContainTables($expectedTables)
    {
        $tableNames = $this->getCurrentAvailableTableNames();

        foreach ($expectedTables as $expectedTable) {
            self::assertTrue(in_array(Common::prefixTable($expectedTable), $tableNames));
        }
    }

    private function getCurrentAvailableTableNames()
    {
        $tables = Db::fetchAll('show tables');

        $tableNames = array();
        foreach ($tables as $table) {
            $tableNames[] = array_shift($table);
        }

        return $tableNames;
    }

    public function test_uninstall_ShouldNotFailAndRemovesAllAlertTables()
    {
        Model::uninstall();

        $this->assertNotContainTables(array('alert', 'alert_site', 'alert_triggered'));

        Model::install();
    }

    private function assertNotContainTables($expectedTables)
    {
        $tableNames = $this->getCurrentAvailableTableNames();

        foreach ($expectedTables as $expectedTable) {
            self::assertTrue(!in_array(Common::prefixTable($expectedTable), $tableNames));
        }
    }

    public function test_addAlert_ShouldCreateANewAlert()
    {
        $id = $this->createAlert('MyCustomAlert', 'week', null, 'nb_visits', 'MultiSites_getOne', 'superUserLogin', 'Description text');
        $this->assertGreaterThan(3, $id);

        $this->assertIsAlert($id, 'MyCustomAlert', 'week', null, 'superUserLogin', 'nb_visits', 'less_than', 5, 'MultiSites_getOne', 'matches_exactly', 'Piwik', 'Description text');
    }

    private function assertIsAlert(
        $id,
        $name,
        $period = 'week',
        $idSites = null,
        $login = 'superUserLogin',
        $metric = 'nb_visits',
        $metricCondition = 'less_than',
        $metricMatched = 5,
        $report = 'MultiSites_getOne',
        $reportCondition = 'matches_exactly',
        $reportMatched = 'Piwik',
        $description = ''
    ) {
        if (is_null($idSites)) {
            $idSites = array($this->idSite);
        }

        $alert = $this->model->getAlert($id);

        $expected = array(
            'idalert'           => $id,
            'name'              => $name,
            'description'       => $description,
            'login'             => $login,
            'period'            => $period,
            'report'            => $report,
            'report_condition'  => $reportCondition,
            'report_matched'    => $reportMatched,
            'metric'            => $metric,
            'metric_condition'  => $metricCondition,
            'metric_matched'    => $metricMatched,
            'email_me'          => 0,
            'additional_emails' => array('test1@example.com', 'test2@example.com'),
            'phone_numbers'     => array('0123456789'),
            'slack_channel_id'  => '',
            'ms_teams_webhook_url'  => '',
            'compared_to'       => 1,
            'id_sites'          => $idSites,
            'report_mediums'    => ['email', 'mobile'],
        );

        $this->assertEquals($expected, $alert);
    }

    public function test_addAlert_ShouldIncreaseId()
    {
        $firstId = $this->createAlert('MyCustomAlert', 'week');
        $id      = $this->createAlert('MyCustomAlert2', 'week');
        $this->assertEquals($firstId + 1, $id);
    }

    public function test_editAlert_ShouldUpdateExistingEntry()
    {
        $id = $this->editAlert(2, 'MyCustomAlert', 'day', null, 'nb_visits', 'MultiSites_getOne', 'Updated description');
        $this->assertEquals(2, $id);

        $this->assertIsAlert(2, 'MyCustomAlert', 'day', array(1), 'superUserLogin', 'nb_visits', 'less_than', 5, 'MultiSites_getOne', 'matches_exactly', 'Piwik', 'Updated description');
    }

    private function editAlert(
        $id,
        $name,
        $period = 'week',
        $idSites = null,
        $metric = 'nb_visits',
        $report = 'MultiSites_getOne',
        $description = '',
        ?string $login = null
    ) {
        if (is_null($idSites)) {
            $idSites = $this->idSite;
        }
        if (!is_array($idSites)) {
            $idSites = array($idSites);
        }

        $emails       = array('test1@example.com', 'test2@example.com');
        $phoneNumbers = array('0123456789');

        $id = $this->model->updateAlert(
            $id,
            $name,
            $idSites,
            $period,
            0,
            $emails,
            $phoneNumbers,
            $metric,
            'less_than',
            5,
            $comparedTo = 1,
            $report,
            'matches_exactly',
            'Piwik',
            ['email', 'mobile'],
            '',
            '',
            $description,
            $login
        );
        return $id;
    }

    public function test_editAlert_WithOwner_ShouldUpdateAlertAndSites()
    {
        $id = $this->editAlert(2, 'MyCustomAlert', 'day', array($this->idSite2), 'nb_visits', 'MultiSites_getOne', 'Updated description', 'superUserLogin');
        $this->assertEquals(2, $id);

        $this->assertIsAlert(2, 'MyCustomAlert', 'day', array($this->idSite2), 'superUserLogin', 'nb_visits', 'less_than', 5, 'MultiSites_getOne', 'matches_exactly', 'Piwik', 'Updated description');
    }

    public function test_writesWithOwner_ShouldNotChangeAnAlertOfAnotherOwner()
    {
        $this->model->deleteAlert(3);
        $id = $this->createAlert('OtherUsersAlert', 'month', array($this->idSite2), 'nb_visits', 'MultiSites_getOne', 'otherUser');
        $this->assertEquals(3, $id);
        $this->model->triggerAlert($id, $this->idSite2, 99, 48, Date::now()->getDatetime());

        $this->editAlert($id, 'Changed', 'day', array($this->idSite), 'nb_visits', 'MultiSites_getOne', 'Changed description', 'superUserLogin');
        $this->model->setSiteIds($id, array($this->idSite), 'superUserLogin');
        $this->model->deleteAlertSitesForSites($id, array($this->idSite2), 'superUserLogin');
        $this->model->deleteAlert($id, 'superUserLogin');

        $this->assertIsAlert($id, 'OtherUsersAlert', 'month', array($this->idSite2), 'otherUser');
        $this->assertEquals(1, $this->countTriggeredAlerts($id));
    }

    public function test_setSiteIds_WithOwner_ShouldUpdateSites()
    {
        $this->model->setSiteIds(2, array($this->idSite2), 'superUserLogin');

        $alert = $this->model->getAlert(2);
        $this->assertEquals(array($this->idSite2), $alert['id_sites']);
    }

    public function test_deleteAlert_WithOwner_ShouldRemoveAlertWithItsSitesAndTriggeredAlertsOnly()
    {
        $this->model->triggerAlert(1, $this->idSite, 99, 48, Date::now()->getDatetime());
        $this->model->triggerAlert(2, $this->idSite, 99, 48, Date::now()->getDatetime());

        $this->model->deleteAlert(2, 'superUserLogin');

        $this->assertEmpty($this->model->getAlert(2));
        $this->assertEquals(0, Db::fetchOne('SELECT COUNT(*) FROM ' . Common::prefixTable('alert_site') . ' WHERE idalert = 2'));
        $this->assertEquals(0, $this->countTriggeredAlerts(2));

        $otherAlert = $this->model->getAlert(1);
        $this->assertEquals(array($this->idSite), $otherAlert['id_sites']);
        $this->assertEquals(1, $this->countTriggeredAlerts(1));
    }

    private function countTriggeredAlerts(int $idAlert): int
    {
        return (int) Db::fetchOne('SELECT COUNT(*) FROM ' . Common::prefixTable('alert_triggered') . ' WHERE idalert = ?', array($idAlert));
    }

    public function test_setSiteId_ShouldUpdateExistingSiteIds()
    {
        $this->model->setSiteIds(1, array(1));
        $alert = $this->model->getAlert(1);
        $this->assertEquals(array(1), $alert['id_sites']);

        $this->model->setSiteIds(1, array());
        $alert = $this->model->getAlert(1);
        $this->assertEquals(array(), $alert['id_sites']);

        $this->model->setSiteIds(1, array(1, 2));
        $alert = $this->model->getAlert(1);
        $this->assertEquals(array(1, 2), $alert['id_sites']);
    }

    public function test_setSiteId_ShouldNotFail_IfAlertDoesNotExist()
    {
        $this->assertNull($this->model->setSiteIds(999995, array(1)));
    }

    public function test_getAlert_ShouldLoadAlertAndRelatedWebsiteIds_IfExists()
    {
        $this->assertIsAlert(1, 'Initial1', 'day', array(1));
        $this->assertIsAlert(2, 'Initial2', 'week', array(1, 2));
        $this->assertIsAlert(3, 'Initial3', 'month', array(2));
    }

    public function test_getAlerts_shouldReturnAllAlertsThatMatchTheIdSitesAndLogin()
    {
        $alerts = $this->model->getAlerts(array($this->idSite));
        $this->assertCount(2, $alerts);
        $this->assertEquals('Initial1', $alerts[0]['name']);
        $this->assertEquals('Initial2', $alerts[1]['name']);

        $alerts = $this->model->getAlerts(array($this->idSite2));
        $this->assertCount(2, $alerts);
        $this->assertEquals('Initial2', $alerts[0]['name']);
        $this->assertEquals('Initial3', $alerts[1]['name']);

        $alerts = $this->model->getAlerts(array($this->idSite2, $this->idSite));
        $this->assertCount(3, $alerts);

        $alerts = $this->model->getAlerts(array($this->idSite2, $this->idSite), 'unknownuser');
        $this->assertCount(0, $alerts);

        $this->createAlert('myname', 'week', array($this->idSite), 'nb_visits', 'MultiSites_getOne', 'unknownuser');
        $alerts = $this->model->getAlerts(array($this->idSite2, $this->idSite), 'unknownuser');
        $this->assertCount(1, $alerts);
    }

    public function test_getAllAlerts_shouldReturnAllAlerts()
    {
        $alerts = $this->model->getAllAlerts();
        $this->assertCount(3, $alerts);
        $this->assertEquals('Initial1', $alerts[0]['name']);
        $this->assertEquals('Initial2', $alerts[1]['name']);
        $this->assertEquals('Initial3', $alerts[2]['name']);
    }

    public function test_getAllAlerts_shouldReturnAllAlertsHavingSamePeriod()
    {
        $this->createAlert('Custom', 'week', array());
        $alerts = $this->model->getAllAlertsForPeriod('week');
        $this->assertCount(2, $alerts);
        $this->assertEquals('Initial2', $alerts[0]['name']);
        $this->assertEquals('Custom', $alerts[1]['name']);

        $alerts = $this->model->getAllAlertsForPeriod('day');
        $this->assertCount(1, $alerts);
        $this->assertEquals('Initial1', $alerts[0]['name']);
    }

    public function test_deleteAlert_ShouldNotReallyRemoveTheAlert()
    {
        // make sure there is an entry that we delete
        $alert = $this->model->getAlert(2);
        $this->assertNotEmpty($alert);

        $this->model->deleteAlert(2);

        $alert = $this->model->getAlert(2);
        $this->assertEmpty($alert);
    }

    public function test_triggerAlert_getTriggeredAlertsForPeriod_ShouldMarkAlertAsTriggeredForGivenWebsite()
    {
        $this->model->triggerAlert(2, 1, 99, 48.519, Date::now()->getDatetime());
        $triggeredAlerts = $this->model->getTriggeredAlertsForPeriod('week', 'today', 'superUserLogin');

        $this->assertCount(1, $triggeredAlerts);

        $this->assertNotEmpty($triggeredAlerts[0]['ts_triggered']);
        unset($triggeredAlerts[0]['ts_triggered']);

        $expected = array(
            'idtriggered'       => 1,
            'idalert'           => 2,
            'idsite'            => 1,
            'ts_last_sent'      => null,
            'name'              => 'Initial2',
            'description'       => '',
            'period'            => 'week',
            'login'             => 'superUserLogin',
            'report'            => 'MultiSites_getOne',
            'report_condition'  => 'matches_exactly',
            'report_matched'    => 'Piwik',
            'metric'            => 'nb_visits',
            'metric_condition'  => 'less_than',
            'metric_matched'    => '5',
            'compared_to'       => 1,
            'value_new'         => 99,
            'value_old'         => 48.519,
            'additional_emails' => array('test1@example.com', 'test2@example.com'),
            'phone_numbers'     => array('0123456789'),
            'slack_channel_id'  => '',
            'ms_teams_webhook_url'  => '',
            'email_me'          => 0,
            'id_sites'          => array(1, 2),
            'report_mediums'    => ['email', 'mobile']
        );

        $this->assertEquals(array($expected), $triggeredAlerts);
    }

    public function test_getTriggeredAlertsForPeriod_ShouldReturnListColumnsAsLists()
    {
        $this->model->triggerAlert(2, 1, 99, 48.519, Date::now()->getDatetime());
        Db::query(
            'UPDATE ' . Common::prefixTable('alert_triggered') . ' SET additional_emails = ?, phone_numbers = ?, report_mediums = ? WHERE idalert = ?',
            ['{"1":"test1@example.com"}', '{"2":"0123456789"}', '{"1":"email","2":"mobile"}', 2]
        );

        $triggeredAlerts = $this->model->getTriggeredAlertsForPeriod('week', 'today');

        $this->assertCount(1, $triggeredAlerts);
        $this->assertSame(['test1@example.com'], $triggeredAlerts[0]['additional_emails']);
        $this->assertSame(['0123456789'], $triggeredAlerts[0]['phone_numbers']);
        $this->assertSame(['email', 'mobile'], $triggeredAlerts[0]['report_mediums']);
    }

    public function test_triggerAlert_ShouldIncreaseId()
    {
        $this->model->triggerAlert(2, 1, 99, 48.519, Date::now()->getDatetime());
        $this->model->triggerAlert(2, 1, 99, 48.519, Date::now()->getDatetime());

        $triggeredAlerts = $this->model->getTriggeredAlertsForPeriod('week', 'today', 'superUserLogin');

        $this->assertCount(2, $triggeredAlerts);

        $this->assertEquals(1, $triggeredAlerts[0]['idtriggered']);
        $this->assertEquals(2, $triggeredAlerts[1]['idtriggered']);
    }

    public function test_getTriggeredAlerts_ShouldReturnAllThatMatchesLoginAndIdSite()
    {
        $idSite = 1;

        $this->model->triggerAlert(2, $idSite, 99, 48, Date::now()->getDatetime());

        $triggeredAlerts = $this->model->getTriggeredAlerts(array($idSite), 'superUserLogin');
        $this->assertCount(1, $triggeredAlerts);

        $triggeredAlerts = $this->model->getTriggeredAlerts(array($idSite, 2), 'superUserLogin');
        $this->assertCount(1, $triggeredAlerts);

        $triggeredAlerts = $this->model->getTriggeredAlerts(array(3), 'superUserLogin');
        $this->assertCount(0, $triggeredAlerts);

        $triggeredAlerts = $this->model->getTriggeredAlerts(array($idSite), 'nonmatchinglogin');
        $this->assertCount(0, $triggeredAlerts);
    }

    public function test_getTriggeredAlertsForPeriod_ShouldReturnAnAlertOnlyIfPeriodMatches()
    {
        $this->model->triggerAlert(2, 1, 99, 48, Date::now()->getDatetime());
        $triggeredAlerts = $this->model->getTriggeredAlertsForPeriod('day', 'today');

        $this->assertEquals(array(), $triggeredAlerts);
    }

    public function test_getTriggeredAlertsForPeriod_ShouldReturnAnAlertOnlyIfDateMatches()
    {
        $this->model->triggerAlert(1, 1, 99, 48, Date::now()->getDatetime());
        $triggeredAlerts = $this->model->getTriggeredAlertsForPeriod('day', 'yesterday');

        $this->assertEquals(array(), $triggeredAlerts);
    }

    public function test_getTriggeredAlertsForPeriod_ShouldReturnAllAlertsThatMatchesDateAndPeriod()
    {
        $this->model->triggerAlert(1, 1, 99, 48, Date::now()->getDatetime());
        $triggeredAlerts = $this->model->getTriggeredAlertsForPeriod('day', 'today');

        $this->assertCount(1, $triggeredAlerts);
    }

    public function test_markTriggeredAlertAsSent_shouldSetTsLastSent()
    {
        $this->model->triggerAlert(1, 1, 99, 48, Date::now()->getDatetime());
        $this->model->markTriggeredAlertAsSent(1, 1389301798);

        // verify
        $triggeredAlerts = $this->model->getTriggeredAlertsForPeriod('day', 'today');
        $this->assertEquals('2014-01-09 21:09:58', $triggeredAlerts[0]['ts_last_sent']);
    }

    public function test_markTriggeredAlertAsSent_shouldNotSetTsLastSent_IfSiteIdDoesNotMatch()
    {
        $this->model->triggerAlert(1, 1, 99, 48, Date::now()->getDatetime());
        $this->model->markTriggeredAlertAsSent(3, 1389301798);

        // verify
        $triggeredAlerts = $this->model->getTriggeredAlertsForPeriod('day', 'today');
        $this->assertNull($triggeredAlerts[0]['ts_last_sent']);
    }

    public function test_deleteTriggeredAlertsForSite()
    {
        $this->model->triggerAlert(1, 1, 99, 48, Date::now()->getDatetime());
        $this->model->triggerAlert(1, 2, 99, 48, Date::now()->getDatetime());
        $this->model->triggerAlert(1, 3, 99, 48, Date::now()->getDatetime());
        $this->model->triggerAlert(1, 2, 99, 48, Date::now()->getDatetime());

        $alerts = $this->model->getTriggeredAlerts(array(1, 2, 3), 'superUserLogin');
        $this->assertCount(4, $alerts);

        $this->model->deleteTriggeredAlertsForSite(2);

        // verify actually removed the correct ones
        $alerts = $this->model->getTriggeredAlerts(array(1, 2, 3), 'superUserLogin');
        $this->assertCount(2, $alerts);

        $this->assertEquals(1, $alerts[0]['idtriggered']);
        $this->assertEquals(3, $alerts[1]['idtriggered']);
    }

    public function test_deleteTriggeredAlertsForUser_shouldRemoveOnlyMatchingAlertAndLogin()
    {
        $alertIdA = $this->createAlert('UserAlertA', 'day', array($this->idSite, $this->idSite2), 'nb_visits', 'MultiSites_getOne', 'userA');
        $alertIdB = $this->createAlert('UserAlertB', 'day', array($this->idSite), 'nb_visits', 'MultiSites_getOne', 'userA');

        $now = Date::now()->getDatetime();
        $this->model->triggerAlert($alertIdA, $this->idSite, 11, 5, $now);
        $this->model->triggerAlert($alertIdA, $this->idSite2, 12, 6, $now);
        $this->model->triggerAlert($alertIdB, $this->idSite, 13, 7, $now);

        $alerts = $this->model->getTriggeredAlerts(array($this->idSite, $this->idSite2), 'userA');
        $this->assertCount(3, $alerts);

        $this->model->deleteTriggeredAlertsForUserAndSites($alertIdA, array($this->idSite, $this->idSite2), 'userA');

        $alerts = $this->model->getTriggeredAlerts(array($this->idSite, $this->idSite2), 'userA');
        $this->assertCount(1, $alerts);
        $this->assertEquals($alertIdB, $alerts[0]['idalert']);
    }

    public function test_deleteAlertSitesForSites_shouldRemoveOnlySpecifiedSites()
    {
        $alertId = $this->createAlert('SiteAlert', 'week', array($this->idSite, $this->idSite2));

        $this->model->deleteAlertSitesForSites($alertId, array($this->idSite2));

        $alert = $this->model->getAlert($alertId);
        $expectedSites = array($this->idSite);
        $actualSites = $alert['id_sites'];
        sort($expectedSites);
        sort($actualSites);
        $this->assertEquals($expectedSites, $actualSites);

        $otherAlert = $this->model->getAlert(2);
        $expectedOtherSites = array($this->idSite, $this->idSite2);
        $actualOtherSites = $otherAlert['id_sites'];
        sort($expectedOtherSites);
        sort($actualOtherSites);
        $this->assertEquals($expectedOtherSites, $actualOtherSites);
    }

    public function test_deleteAlertSitesForSites_WithOwner_ShouldRemoveOnlySpecifiedSites()
    {
        $this->model->deleteAlertSitesForSites(2, array($this->idSite2), 'superUserLogin');

        $alert = $this->model->getAlert(2);
        $this->assertEquals(array($this->idSite), $alert['id_sites']);
    }

    public function testGetTriggeredAlertsFromPastNHours()
    {
        $now = Date::now();
        $this->model->triggerAlert(1, 1, 99, 48, $now->getDatetime());
        $this->model->triggerAlert(1, 2, 99, 48, $now->getDatetime());
        $this->model->triggerAlert(1, 3, 99, 48, $now->getDatetime());
        $this->model->triggerAlert(1, 1, 99, 48, $now->addHour(-1)->getDatetime());
        $this->model->triggerAlert(1, 2, 99, 48, $now->addHour(-1)->getDatetime());
        $this->model->triggerAlert(1, 3, 99, 48, $now->addHour(-1)->getDatetime());
        $this->model->triggerAlert(1, 1, 99, 48, $now->addHour(-2)->getDatetime());
        $this->model->triggerAlert(1, 2, 99, 48, $now->addHour(-2)->getDatetime());
        $this->model->triggerAlert(1, 3, 99, 48, $now->addHour(-2)->getDatetime());
        $this->model->triggerAlert(1, 1, 99, 48, $now->addHour(-3)->getDatetime());
        $this->model->triggerAlert(1, 2, 99, 48, $now->addHour(-3)->getDatetime());
        $this->model->triggerAlert(1, 3, 99, 48, $now->addHour(-3)->getDatetime());
        $this->model->triggerAlert(1, 1, 99, 48, $now->addHour(-4)->getDatetime());
        $this->model->triggerAlert(1, 2, 99, 48, $now->addHour(-4)->getDatetime());
        $this->model->triggerAlert(1, 3, 99, 48, $now->addHour(-4)->getDatetime());
        $this->model->triggerAlert(1, 1, 99, 48, $now->addHour(-5)->getDatetime());
        $this->model->triggerAlert(1, 2, 99, 48, $now->addHour(-5)->getDatetime());
        $this->model->triggerAlert(1, 3, 99, 48, $now->addHour(-5)->getDatetime());
        $this->model->triggerAlert(1, 1, 99, 48, $now->addHour(-6)->getDatetime());
        $this->model->triggerAlert(1, 2, 99, 48, $now->addHour(-6)->getDatetime());
        $this->model->triggerAlert(1, 3, 99, 48, $now->addHour(-6)->getDatetime());
        $this->model->triggerAlert(1, 1, 99, 48, $now->addHour(-7)->getDatetime());
        $this->model->triggerAlert(1, 2, 99, 48, $now->addHour(-7)->getDatetime());
        $this->model->triggerAlert(1, 3, 99, 48, $now->addHour(-7)->getDatetime());

        // Test looking up only the latest 2 triggered alerts
        $alerts = $this->model->getTriggeredAlertsFromPastNHours('day', 1, 2);
        $this->assertCount(2, $alerts);

        $this->assertEquals(1, $alerts[0]['idtriggered']);
        $this->assertEquals(4, $alerts[1]['idtriggered']);

        // Test looking up the latest 6 triggered alerts
        $alerts = $this->model->getTriggeredAlertsFromPastNHours('day', 1, 6);
        $this->assertCount(6, $alerts);

        $this->assertEquals(1, $alerts[0]['idtriggered']);
        $this->assertEquals(4, $alerts[1]['idtriggered']);
        $this->assertEquals(7, $alerts[2]['idtriggered']);
        $this->assertEquals(10, $alerts[3]['idtriggered']);
        $this->assertEquals(13, $alerts[4]['idtriggered']);
        $this->assertEquals(16, $alerts[5]['idtriggered']);

        // Test looking up the latest triggered alerts for a different site
        $alerts = $this->model->getTriggeredAlertsFromPastNHours('day', 2, 4);
        $this->assertCount(4, $alerts);

        $this->assertEquals(2, $alerts[0]['idtriggered']);
        $this->assertEquals(5, $alerts[1]['idtriggered']);
        $this->assertEquals(8, $alerts[2]['idtriggered']);
        $this->assertEquals(11, $alerts[3]['idtriggered']);

        // Test looking up the latest triggered alerts for the last site
        $alerts = $this->model->getTriggeredAlertsFromPastNHours('day', 3, 3);
        $this->assertCount(3, $alerts);

        $this->assertEquals(3, $alerts[0]['idtriggered']);
        $this->assertEquals(6, $alerts[1]['idtriggered']);
        $this->assertEquals(9, $alerts[2]['idtriggered']);
    }
}
