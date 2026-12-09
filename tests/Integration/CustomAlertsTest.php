<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license http://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\CustomAlerts\tests\Integration;

use Piwik\Common;
use Piwik\Container\StaticContainer;
use Piwik\Date;
use Piwik\Db;
use Piwik\Piwik;
use Piwik\Plugin\Manager as PluginManager;
use Piwik\Plugins\CustomAlerts\CustomAlerts;
use Piwik\Plugins\UsersManager\API as UsersManagerApi;
use Piwik\Plugins\UsersManager\Model as UsersManagerModel;
use Piwik\Scheduler\Task;
use Piwik\Scheduler\Timetable;

/**
 * @group CustomAlerts
 * @group CustomAlertsTest
 * @group Plugins
 */
class CustomAlertsTest extends BaseTest
{
    /**
     * @var \Piwik\Plugins\CustomAlerts\CustomAlerts
     */
    private $plugin = null;

    public function setUp(): void
    {
        parent::setUp();

        $this->plugin = new CustomAlerts();

        CustomAlerts::$currentlyRunningScheduledTaskName = null;
        CustomAlerts::$currentlyRunningScheduledTaskRetryCount = 0;
    }

    private function getTestTask(bool $useOtherPluginTask = false): Task
    {
        $schedule = \Piwik\Scheduler\Schedule\Schedule::factory('daily');

        if ($useOtherPluginTask) {
            return new Task(\Piwik\Plugins\ActivityLog\Tasks::class, 'anonymizeIps', 1, $schedule, \Piwik\Plugin\Tasks::NORMAL_PRIORITY);
        }

        return new Task(\Piwik\Plugins\CustomAlerts\Tasks::class, 'runAlertsDaily', 1, $schedule, \Piwik\Plugin\Tasks::NORMAL_PRIORITY);
    }

    private function checkOptionStringValue(bool $isNullTaskName = false, int $expectedRetryCount = 0)
    {
        if ($isNullTaskName) {
            $this->assertNull(CustomAlerts::$currentlyRunningScheduledTaskName);
        } else {
            $this->assertSame('Piwik\Plugins\CustomAlerts\Tasks.runAlertsDaily_1', CustomAlerts::$currentlyRunningScheduledTaskName);
        }
        $this->assertSame($expectedRetryCount, CustomAlerts::$currentlyRunningScheduledTaskRetryCount);
    }

    public function test_getSiteIdsHavingAlerts()
    {
        $siteIds = $this->plugin->getSiteIdsHavingAlerts();
        $this->assertEquals(array(), $siteIds);


        $this->createAlert('Initial1', array(), array(1));
        $siteIds = $this->plugin->getSiteIdsHavingAlerts();
        $this->assertEquals(array(1), $siteIds);


        $this->createAlert('Initial2', array(), array(1, 3));
        $siteIds = $this->plugin->getSiteIdsHavingAlerts();
        $this->assertEquals(array(1, 3), $siteIds);


        $this->createAlert('Initial3', array(), array(2));
        $siteIds = $this->plugin->getSiteIdsHavingAlerts();
        $this->assertEquals(array(1, 3, 2), $siteIds);
    }

    private function createAlert($name, $phoneNumbers, $idSites = array(1), $login = false)
    {
        $report = 'MultiSites_getOne';
        $emails = array('test1@example.com', 'test2@example.com');

        if (false === $login) {
            $login = Piwik::getCurrentUserLogin();
        }

        $mediums = ['email'];
        if (!empty($phoneNumbers)) {
            $mediums[] = 'mobile';
        }

        $id = $this->model->createAlert(
            $name,
            $idSites,
            $login,
            'week',
            0,
            $emails,
            $phoneNumbers,
            'nb_visits',
            'less_than',
            5,
            $comparedTo = 7,
            $report,
            'matches_exactly',
            'Piwik',
            $mediums,
            '',
            ''
        );

        return $this->model->getAlert($id);
    }

    public function test_removePhoneNumberFromAllAlerts()
    {
        $alert1 = $this->createAlert('Initial1', array());
        $alert2 = $this->createAlert('Initial2', null);
        $alert3 = $this->createAlert('Initial3', array('+123445679'));
        $alert4 = $this->createAlert('Initial4', array('123445679'));
        $alert5 = $this->createAlert('Initial5', array('123445679', '2384'));
        $alert6 = $this->createAlert('Initial6', array('+123445679', '123445679'));

        $this->plugin->removePhoneNumberFromAllAlerts('+123445679');

        $this->assertOnlyPhoneNumberChanged(1, $alert1, array());
        $this->assertOnlyPhoneNumberChanged(2, $alert2, null);
        $this->assertOnlyPhoneNumberChanged(3, $alert3, array());
        $this->assertOnlyPhoneNumberChanged(4, $alert4, array('123445679'));
        $this->assertOnlyPhoneNumberChanged(5, $alert5, array('123445679', '2384'));
        $this->assertOnlyPhoneNumberChanged(6, $alert6, array('123445679'));
    }

    public function test_removePhoneNumberFromAllAlerts_WithAlertsOfSeveralUsers()
    {
        $ownAlert   = $this->createAlert('Own', array('+123445679'));
        $otherAlert = $this->createAlert('Other', array('+123445679'), array(1), 'anotherLogin');
        Db::query('UPDATE ' . Common::prefixTable('alert') . ' SET description = ?', ['Alert description']);

        $this->plugin->removePhoneNumberFromAllAlerts('+123445679');

        $own = $this->model->getAlert($ownAlert['idalert']);
        $this->assertSame(array(), $own['phone_numbers']);
        $this->assertSame('Alert description', $own['description']);
        $this->assertSame(array('+123445679'), $this->model->getAlert($otherAlert['idalert'])['phone_numbers']);
    }

    private function assertOnlyPhoneNumberChanged($id, $alertBefore, $phoneNumbers)
    {
        $alert = $this->model->getAlert($id);

        $this->assertSame($phoneNumbers, $alert['phone_numbers']);

        $alertBefore['phone_numbers'] = $phoneNumbers;

        $this->assertSame($alertBefore, $alert);
    }

    public function test_deleteAlertsForWebsite()
    {
        $this->createAlert('Initial1', array(), array(2));
        $this->createAlert('Initial2', array(), array(1, 2, 3));
        $this->createAlert('Initial3', array(), array(1));
        $this->createAlert('Initial4', array(), array(1, 3));
        $this->createAlert('Initial5', array(), array(2));
        $this->createAlert('Initial6', array(), array(2));

        $this->model->triggerAlert(1, 1, 99, 48, Date::now()->getDatetime());
        $this->model->triggerAlert(1, 2, 99, 48, Date::now()->getDatetime());
        $this->model->triggerAlert(2, 3, 99, 48, Date::now()->getDatetime());
        $this->model->triggerAlert(3, 2, 99, 48, Date::now()->getDatetime());

        $alerts = $this->model->getTriggeredAlerts(array(1, 2, 3), 'superUserLogin');
        $this->assertCount(4, $alerts);

        $this->plugin->deleteAlertsForSite(2);

        $alerts = $this->model->getAllAlerts();

        $this->assertCount(6, $alerts);
        $this->assertEquals($alerts[0]['id_sites'], array());
        $this->assertEquals($alerts[1]['id_sites'], array(1, 3));
        $this->assertEquals($alerts[2]['id_sites'], array(1));
        $this->assertEquals($alerts[3]['id_sites'], array(1, 3));
        $this->assertEquals($alerts[4]['id_sites'], array());
        $this->assertEquals($alerts[5]['id_sites'], array());

        $alerts = $this->model->getTriggeredAlerts(array(1, 2, 3), 'superUserLogin');
        $this->assertCount(2, $alerts);
    }

    public function test_deleteAlertsForLogin()
    {
        $this->createAlert('Initial1', array(), array(), 'testlogin1');
        $this->createAlert('Initial2', array(), array(), 'testlogin2');
        $this->createAlert('Initial3', array(), array(), 'testlogin3');
        $this->createAlert('Initial4', array(), array(), 'testlogin2');
        $this->createAlert('Initial5', array(), array(), 'testlogin2');
        $this->createAlert('Initial6', array(), array(), 'testlogin1');

        // a login differing only in case is the same user, so its alerts go too
        $this->plugin->deleteAlertsForLogin('TestLogin2');

        $alerts = $this->model->getAllAlerts();

        $this->assertCount(3, $alerts);
        $this->assertEquals('Initial1', $alerts[0]['name']);
        $this->assertEquals('Initial3', $alerts[1]['name']);
        $this->assertEquals('Initial6', $alerts[2]['name']);
    }

    public function testAddingAUserRemovesAlertsLeftBehindByAnEarlierAccountWithThatLogin()
    {
        $idAlert = $this->addTriggeredAlertForDeletedLogin('recycledLogin');
        $idOtherAlert = (int) $this->createAlert('OtherLogin', [], [1], 'otherLogin')['idalert'];
        $this->model->triggerAlert($idOtherAlert, 1, 99, 48, Date::now()->getDatetime());

        UsersManagerApi::getInstance()->addUser('recycledLogin', 'password', 'recycled2@example.org');

        $this->assertAlertRowCounts($idAlert, 0);
        $this->assertAlertRowCounts($idOtherAlert, 1);
    }

    public function testAddingAUserThroughTheModelRemovesAlertsLeftBehindByAnEarlierAccountWithThatLogin()
    {
        $idAlert = $this->addTriggeredAlertForDeletedLogin('recycledModelLogin');

        // added through the model directly, the way just in time provisioning creates users
        (new UsersManagerModel())->addUser(
            'recycledModelLogin',
            'password',
            'recycledmodel@example.org',
            Date::now()->getDatetime()
        );

        $this->assertAlertRowCounts($idAlert, 0);
    }

    public function testAddingAUserRemovesAlertsLeftBehindByAnEarlierAccountWhoseLoginDiffersOnlyInCase()
    {
        $idAlert = $this->addTriggeredAlertForDeletedLogin('RecycledCaseLogin');

        UsersManagerApi::getInstance()->addUser('recycledcaselogin', 'password', 'recycledcase2@example.org');

        $this->assertAlertRowCounts($idAlert, 0);
    }

    private function addTriggeredAlertForDeletedLogin(string $login): int
    {
        UsersManagerApi::getInstance()->addUser($login, 'password', $login . '@example.org');
        $idAlert = (int) $this->createAlert('Recycled', [], [1], $login)['idalert'];
        $this->model->triggerAlert($idAlert, 1, 99, 48, Date::now()->getDatetime());

        // delete the account, leaving its alert in place
        Db::query('DELETE FROM ' . Common::prefixTable('user') . ' WHERE login = ?', [$login]);
        $this->assertAlertRowCounts($idAlert, 1);

        return $idAlert;
    }

    private function assertAlertRowCounts(int $idAlert, int $expected): void
    {
        foreach (['alert', 'alert_site', 'alert_triggered'] as $table) {
            $count = (int) Db::fetchOne(
                'SELECT COUNT(*) FROM ' . Common::prefixTable($table) . ' WHERE idalert = ?',
                [$idAlert]
            );
            $this->assertSame($expected, $count, $table);
        }
    }

    public function test_removeSiteAccessEventRemovesAlertsForSitesAndLogin()
    {
        $this->createAlert('DeleteMe', array(), array(1), 'userLogin');

        $this->assertCount(1, $this->model->getAlerts(array(1), 'userLogin'));
        Piwik::postEvent('UsersManager.removeSiteAccess', array('userLogin', array(1)));
        $this->assertCount(0, $this->model->getAlerts(array(1), 'userLogin'));
    }

    public function test_removeSiteAccessEventRemovesSiteAndTriggersButKeepsAlert()
    {
        $alert = $this->createAlert('KeepMe', array(), array(1, 2), 'userLogin');
        $this->model->triggerAlert($alert['idalert'], 1, 99, 48, Date::now()->getDatetime());

        Piwik::postEvent('UsersManager.removeSiteAccess', array('userLogin', array(1)));

        $this->assertNotNull($this->model->getAlert($alert['idalert']));
        $this->assertCount(0, $this->model->getTriggeredAlerts(array(1), 'userLogin'));
    }

    public function testStartingScheduledTask()
    {
        $this->checkOptionStringValue(true);

        $task = $this->getTestTask();
        $this->plugin->startingScheduledTask($task);

        $this->checkOptionStringValue();
    }

    public function testStartingScheduledTaskAsRetry()
    {
        $this->checkOptionStringValue(true);

        $task = $this->getTestTask();

        // Increment the retry count
        StaticContainer::get(Timetable::class)->incrementRetryCount($task->getName());

        $this->plugin->startingScheduledTask($task);

        $this->checkOptionStringValue(false, 1);

        // Increment and check again
        StaticContainer::get(Timetable::class)->incrementRetryCount($task->getName());

        $this->plugin->startingScheduledTask($task);

        $this->checkOptionStringValue(false, 2);
    }

    public function testStartingScheduledTaskOtherPlugin()
    {
        $this->checkOptionStringValue(true);

        $task = $this->getTestTask(true);
        $this->plugin->startingScheduledTask($task);

        $this->assertNull(CustomAlerts::$currentlyRunningScheduledTaskName);
    }

    public function testEndingScheduledTask()
    {
        $this->checkOptionStringValue(true);

        $task = $this->getTestTask();

        // Create the record and confirm that it's there
        $this->plugin->startingScheduledTask($task);
        $this->checkOptionStringValue();

        // Call the method to clear the values and confirm that it has been done
        $this->plugin->endingScheduledTask($task);
        $this->checkOptionStringValue(true);
    }

    public function testEndingScheduledTaskOtherPlugin()
    {
        $this->checkOptionStringValue(true);

        $task = $this->getTestTask();

        // Create the record and confirm that it's there
        $this->plugin->startingScheduledTask($task);
        $this->checkOptionStringValue();

        // Confirm that a task for a different plugin doesn't clear the CustomAlerts values
        $task = $this->getTestTask(true);
        $this->plugin->endingScheduledTask($task);
        $this->checkOptionStringValue();
    }

    public function testGetReportMediumOptions()
    {
        $this->assertEquals([
            ['key' => 'email', 'value' => 'CustomAlerts_MediumEmail', 'disabled' => false],
            ['key' => 'mobile', 'value' => 'CustomAlerts_MediumMobile', 'disabled' => false],
            ['key' => 'slack', 'value' => 'CustomAlerts_MediumSlack', 'disabled' => true],
            ['key' => 'teams', 'value' => 'CustomAlerts_MediumMicrosoftTeams', 'disabled' => true],
        ], CustomAlerts::getReportMediumOptions());
    }

    public function testGetReportMediumOptionsWhenMobileMessagingPluginDisabled()
    {
        PluginManager::getInstance()->deactivatePlugin('MobileMessaging');
        $this->assertEquals([
            ['key' => 'email', 'value' => 'CustomAlerts_MediumEmail', 'disabled' => false],
            ['key' => 'mobile', 'value' => 'CustomAlerts_MediumMobile', 'disabled' => true],
            ['key' => 'slack', 'value' => 'CustomAlerts_MediumSlack', 'disabled' => true],
            ['key' => 'teams', 'value' => 'CustomAlerts_MediumMicrosoftTeams', 'disabled' => true],
        ], CustomAlerts::getReportMediumOptions());
    }

    public function testFormatAlertsActionAnswers404()
    {
        $this->expectException(\Piwik\Exception\ThingNotFoundException::class);
        $this->expectExceptionCode(404);

        $this->plugin->checkControllerPermission('CustomAlerts', 'formatAlerts');
    }
}
