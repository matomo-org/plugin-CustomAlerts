<?php

/**
 * Matomo - free/libre analytics platform
 *
 * @link    https://matomo.org
 * @license http://www.gnu.org/licenses/gpl-3.0.html GPL v3 or later
 */

namespace Piwik\Plugins\CustomAlerts\tests\Integration;

use Piwik\API\Request;
use Piwik\Common;
use Piwik\Date;
use Piwik\Db;
use Piwik\Piwik;
use Piwik\Plugin\Manager;
use Piwik\Plugins\CustomAlerts\Model;
use Piwik\Tests\Framework\Fixture;
use Piwik\Tests\Framework\Mock\FakeAccess;

/**
 * @group CustomAlerts
 * @group ApiTest
 * @group Plugins
 */
class ApiTest extends BaseTest
{
    public function setUp(): void
    {
        parent::setUp();

        $this->createAlert('Initial1', 'day');
        $this->createAlert('Initial2', 'week', array($this->idSite, $this->idSite2));
        $this->createAlert('Initial3', 'month', array($this->idSite2));
        $this->setUser();
    }

    protected function createAlert(
        $name,
        $period = 'week',
        $idSites = null,
        $metric = 'nb_visits',
        $report = 'MultiSites_getOne',
        $metricCondition = 'less_than',
        $reportCondition = 'matches_exactly',
        $emails = array('test1@example.com', 'test2@example.com'),
        $comparedTo = 1,
        $description = ''
    ) {
        if (is_null($idSites)) {
            $idSites = $this->idSite;
        }

        // those should be dropped by the api as they do not exist in Piwik
        $phoneNumbers = array('+1234567890', '1234567890');

        $id = $this->api->addAlert(
            $name,
            $idSites,
            $period,
            0,
            $emails,
            $phoneNumbers,
            $metric,
            $metricCondition,
            $metricMatched = 5,
            $comparedTo,
            $report,
            $reportCondition,
            'Piwik',
            ['email', 'mobile'],
            '',
            '',
            $description
        );
        return $id;
    }

    public function test_addAlert_ShouldFail_IfNotEnoughPermissions()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('checkUserHasViewAccess Fake exception');

        $this->createAlert('NotEnoughPermissions');
    }

    public function test_addAlert_ShouldFail_IfEmptyName()
    {
        $this->expectException(\Piwik\Http\BadRequestException::class);
        $this->expectExceptionCode(400);
        $this->expectExceptionMessage('General_PleaseSpecifyValue');

        $this->setSuperUser();
        $this->createAlert('');
    }

    public function test_addAlert_ShouldFail_IfInvalidMetricProvided()
    {
        $this->expectException(\Piwik\Http\BadRequestException::class);
        $this->expectExceptionCode(400);
        $this->expectExceptionMessage('CustomAlerts_InvalidMetric');

        $this->setSuperUser();
        $this->createAlert('InvalidMetric', 'week', null, $metric = 'nb_notExisting');
    }

    public function test_addAlert_ShouldFail_IfInvalidReportProvided()
    {
        $this->expectException(\Piwik\Http\BadRequestException::class);
        $this->expectExceptionCode(400);
        $this->expectExceptionMessage('CustomAlerts_InvalidReport');

        $this->setSuperUser();
        $this->createAlert('InvalidReport', 'week', null, 'nb_visits', 'IkReport_NotExisTing');
    }

    /**
     * @dataProvider getRetiredReports
     */
    public function test_addAlert_ShouldStoreTheReportHoldingTheFiguresOfARetiredReport($report, $ecommerceSites, $expectedReport)
    {
        $this->setSuperUser();
        $idSites = [$this->idSite];

        if ($ecommerceSites) {
            $idSites = [
                Fixture::createWebsite('2012-08-11 11:22:33', $ecommerce = 1),
                Fixture::createWebsite('2012-08-12 11:22:33', $ecommerce = 1),
            ];
        }

        $id = $this->createAlert('RetiredReport', 'week', $idSites, 'nb_conversions', $report);

        $this->assertSame($expectedReport, $this->api->getAlert($id)['report']);
    }

    public function getRetiredReports()
    {
        return [
            ['Goals_get_idGoal--0', true, 'Goals_get_idGoal--ecommerceOrder'],
            ['Goals_get_idGoal--0', false, 'Goals_get'],
            ['Goals_getVisitsUntilConversion_idGoal--0', true, 'Goals_getVisitsUntilConversion'],
            ['Goals_getDaysToConversion_idGoal--0', false, 'Goals_getDaysToConversion'],
        ];
    }

    public function test_addAlert_ShouldStoreTheAllGoalsReport_IfOnlySomeSitesHaveEcommerce()
    {
        $this->setSuperUser();
        $idSites = [$this->idSite, Fixture::createWebsite('2012-08-11 11:22:33', $ecommerce = 1)];

        $id = $this->createAlert('RetiredReport', 'week', $idSites, 'nb_conversions', 'Goals_get_idGoal--0');

        $this->assertSame('Goals_get', $this->api->getAlert($id)['report']);
    }

    public function test_addAlert_ShouldFail_IfAllSitesHaveEcommerce_WhileTheEcommercePluginIsInactive()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('CustomAlerts_InvalidReport');

        $this->setSuperUser();
        $idSites = [
            Fixture::createWebsite('2012-08-11 11:22:33', $ecommerce = 1),
            Fixture::createWebsite('2012-08-12 11:22:33', $ecommerce = 1),
        ];

        Manager::getInstance()->loadPlugins(array_diff(Manager::getInstance()->getActivatedPlugins(), ['Ecommerce']));

        $this->createAlert('RetiredReport', 'week', $idSites, 'nb_conversions', 'Goals_get_idGoal--0');
    }

    public function test_addAlert_ShouldFail_ShouldFailIfPeriodNotValid()
    {
        $this->expectException(\Piwik\Http\BadRequestException::class);
        $this->expectExceptionCode(400);
        $this->expectExceptionMessage('CustomAlerts_InvalidPeriod');

        $this->setSuperUser();
        $this->createAlert('InvalidPeriod', 'unvAlidPerioD');
    }

    public function test_addAlert_ShouldFail_IfInvalidMetricCondition()
    {
        $this->expectException(\Piwik\Http\BadRequestException::class);
        $this->expectExceptionCode(400);
        $this->expectExceptionMessage('CustomAlerts_InvalidMetricCondition');

        $this->setSuperUser();
        $this->createAlert('InvalidMetricCondition', 'week', null, 'nb_visits', 'MultiSites_getOne', 'InvaLiD');
    }

    public function test_addAlert_ShouldFail_IfEmptyMetricCondition()
    {
        $this->expectException(\Piwik\Http\BadRequestException::class);
        $this->expectExceptionCode(400);
        $this->expectExceptionMessage('CustomAlerts_InvalidMetricCondition');

        $this->setSuperUser();
        $this->createAlert('EmptyMetricCondition', 'week', null, 'nb_visits', 'MultiSites_getOne', '');
    }

    public function test_addAlert_ShouldFail_IfInvalidReportCondition()
    {
        $this->expectException(\Piwik\Http\BadRequestException::class);
        $this->expectExceptionCode(400);
        $this->expectExceptionMessage('CustomAlerts_InvalidReportCondition');

        $this->setSuperUser();
        $this->createAlert('InvalidReportCondition', 'week', null, 'nb_visits', 'MultiSites_getOne', 'less_than', 'InvaLiD');
    }

    public function test_addAlert_ShouldFail_IfInvalidComparableDate()
    {
        $this->expectException(\Piwik\Http\BadRequestException::class);
        $this->expectExceptionCode(400);
        $this->expectExceptionMessage('CustomAlerts_InvalidComparableDate');

        $this->setSuperUser();
        $this->createAlert('InvalidComparableDate', 'week', null, 'nb_visits', 'MultiSites_getOne', 'less_than', 'matches_exactly', array(), 99);
    }

    public function test_addAlert_ShouldFail_IfInvalidEmail()
    {
        $this->expectException(\Piwik\Http\BadRequestException::class);
        $this->expectExceptionCode(400);
        $this->expectExceptionMessage('UsersManager_ExceptionInvalidEmail (inv+34i32s?y)');

        $this->setSuperUser();
        $this->createAlert('InvalidEmail', 'week', null, 'nb_visits', 'MultiSites_getOne', 'less_than', 'matches_any', array('test@example.com', 'inv+34i32s?y', 'test2@example.com'));
    }

    public function test_addAlert_ShouldFail_IfNoEmailProvided()
    {
        $this->setSuperUser();
        $this->expectException(\Piwik\Http\BadRequestException::class);
        $this->expectExceptionCode(400);
        $this->expectExceptionMessage('CustomAlerts_InvalidEmailReportParameter');

        $this->api->addAlert('test', $this->idSite, 'week', false, [], [], 'nb_visits', 'less_than', 3, 1, 'MultiSites_getOne', $reportCondition = false, $reportValue = false, $reportMediums = ['email']);
    }

    public function test_addAlert_ShouldFail_IfReportMediumEmpty()
    {
        $this->setSuperUser();
        $this->expectException(\Piwik\Http\BadRequestException::class);
        $this->expectExceptionCode(400);
        $this->expectExceptionMessage('CustomAlerts_EmptyReportMediums');

        $this->api->addAlert('test', $this->idSite, 'week', true, [], [], 'nb_visits', 'less_than', 3, 1, 'MultiSites_getOne', $reportCondition = false, $reportValue = false, $reportMediums = []);
    }

    public function test_addAlert_ShouldFail_IfReportMediumInvalid()
    {
        $this->setSuperUser();
        $this->expectException(\Piwik\Http\BadRequestException::class);
        $this->expectExceptionCode(400);
        $this->expectExceptionMessage('CustomAlerts_InvalidReportMediums');

        $this->api->addAlert('test', $this->idSite, 'week', true, [], [], 'nb_visits', 'less_than', 3, 1, 'MultiSites_getOne', $reportCondition = false, $reportValue = false, $reportMediums = ['emailSms']);
    }

    public function test_addAlert_ShouldCreateANewAlert()
    {
        $this->setSuperUser();

        $id = $this->createAlert('MyCustomAlert', 'week', null, 'nb_visits', 'MultiSites_getOne', 'less_than', 'matches_exactly', array('test1@example.com', 'test2@example.com'), 1, 'Description text');
        $this->assertGreaterThan(3, $id);

        $this->assertIsAlert($id, 'MyCustomAlert', 'week', null, 'superUserLogin', 'nb_visits', 'less_than', 5, 'MultiSites_getOne', 'matches_exactly', 'Piwik', 'Description text');
    }

    /**
     * @dataProvider getEmptyOptionalListFieldValues
     */
    public function test_addAlert_shouldAcceptMissingOrEmptyOptionalListFields(array $listFields)
    {
        $this->setSuperUser();

        $params = array_merge($this->getAlertRequestParams('NoRecipientsAlert'), $listFields);
        $id = Request::processRequest('CustomAlerts.addAlert', $params);

        $this->assertGreaterThan(3, $id);
        $this->assertAlertHasNoListEntries($id, 'NoRecipientsAlert');
    }

    /**
     * @dataProvider getEmptyOptionalListFieldValues
     */
    public function test_editAlert_shouldAcceptMissingOrEmptyOptionalListFields(array $listFields)
    {
        $this->setSuperUser();

        $params = array_merge(['idAlert' => 2], $this->getAlertRequestParams('EditedAlert'), $listFields);
        $id = Request::processRequest('CustomAlerts.editAlert', $params);

        $this->assertEquals(2, $id);
        $this->assertAlertHasNoListEntries(2, 'EditedAlert');
    }

    public function getEmptyOptionalListFieldValues(): iterable
    {
        yield 'fields missing' => [[]];
        yield 'empty arrays' => [['additionalEmails' => [], 'phoneNumbers' => []]];
        yield 'null' => [['additionalEmails' => null, 'phoneNumbers' => null]];
        yield 'arrays with empty string' => [['additionalEmails' => [''], 'phoneNumbers' => ['']]];
        yield 'arrays with null' => [['additionalEmails' => [null], 'phoneNumbers' => [null]]];
        yield 'empty strings' => [['additionalEmails' => '', 'phoneNumbers' => '']];
    }

    /**
     * Runs the whole API request path. Request::processRequest() replaces the thrown exception by a plain
     * Exception without code in tests, so only the message is checked here; the tests below pin the class and code.
     *
     * @dataProvider getNonArrayOptionalListFieldValues
     */
    public function test_addAlert_shouldFail_IfOptionalListFieldIsNotAnArray(string $paramName, array $listFields)
    {
        $this->setSuperUser();
        $alertCountBefore = count($this->api->getAlerts([$this->idSite]));

        try {
            Request::processRequest('CustomAlerts.addAlert', array_merge($this->getAlertRequestParams('NonArrayAlert'), $listFields));
            $this->fail('Expected a BadRequestException for a non-array ' . $paramName);
        } catch (\Exception $e) {
            $this->assertStringContainsString('General_InvalidValueForParameter', $e->getMessage());
        }

        $this->assertCount($alertCountBefore, $this->api->getAlerts([$this->idSite]));
    }

    /**
     * @dataProvider getNonArrayOptionalListFieldValues
     */
    public function test_editAlert_shouldFail_IfOptionalListFieldIsNotAnArray(string $paramName, array $listFields)
    {
        $this->setSuperUser();
        $alertBefore = $this->api->getAlert(2);

        try {
            Request::processRequest('CustomAlerts.editAlert', array_merge(['idAlert' => 2], $this->getAlertRequestParams('EditedAlert'), $listFields));
            $this->fail('Expected a BadRequestException for a non-array ' . $paramName);
        } catch (\Exception $e) {
            $this->assertStringContainsString('General_InvalidValueForParameter', $e->getMessage());
        }

        $this->assertEquals($alertBefore, $this->api->getAlert(2));
    }

    /**
     * A core that hands the API method null for a non-array value must still get an HTTP 400 from the plugin.
     *
     * @dataProvider getNonArrayOptionalListFieldValues
     */
    public function test_addAlert_shouldThrowBadRequest_IfOptionalListFieldWasSentAsNonArray(string $paramName, array $listFields)
    {
        $this->setSuperUser();
        $this->expectNonArrayListFieldBadRequest();

        $this->callWithRequestParameters($listFields, function () use ($paramName) {
            $this->api->addAlert(
                'NonArrayAlert',
                $this->idSite,
                'day',
                1,
                $paramName === 'additionalEmails' ? null : [],
                $paramName === 'phoneNumbers' ? null : [],
                'nb_visits',
                'greater_than',
                100,
                1,
                'MultiSites_getOne'
            );
        });
    }

    /**
     * @dataProvider getNonArrayOptionalListFieldValues
     */
    public function test_editAlert_shouldThrowBadRequest_IfOptionalListFieldWasSentAsNonArray(string $paramName, array $listFields)
    {
        $this->setSuperUser();
        $this->expectNonArrayListFieldBadRequest();

        $this->callWithRequestParameters($listFields, function () use ($paramName) {
            $this->api->editAlert(
                2,
                'EditedAlert',
                $this->idSite,
                'day',
                1,
                $paramName === 'additionalEmails' ? null : [],
                $paramName === 'phoneNumbers' ? null : [],
                'nb_visits',
                'greater_than',
                100,
                1,
                'MultiSites_getOne'
            );
        });
    }

    public function getNonArrayOptionalListFieldValues(): iterable
    {
        yield 'additionalEmails as a string' => ['additionalEmails', ['additionalEmails' => 'a@example.com']];
        yield 'phoneNumbers as a string' => ['phoneNumbers', ['phoneNumbers' => '+15550100']];
    }

    private function expectNonArrayListFieldBadRequest(): void
    {
        $this->expectException(\Piwik\Http\BadRequestException::class);
        $this->expectExceptionCode(400);
        $this->expectExceptionMessage('General_InvalidValueForParameter');
    }

    private function callWithRequestParameters(array $parameters, callable $callback): void
    {
        $backupGet = $_GET;
        $_GET = array_merge($_GET, $parameters);

        try {
            $callback();
        } finally {
            $_GET = $backupGet;
        }
    }

    private function getAlertRequestParams(string $name): array
    {
        return [
            'name'            => $name,
            'idSites'         => [$this->idSite],
            'period'          => 'day',
            'emailMe'         => 1,
            'metric'          => 'nb_visits',
            'metricCondition' => 'greater_than',
            'metricValue'     => 100,
            'comparedTo'      => 1,
            'reportUniqueId'  => 'MultiSites_getOne',
            'reportMediums'   => ['email', 'mobile'],
        ];
    }

    private function assertAlertHasNoListEntries(int $idAlert, string $name): void
    {
        $alert = $this->api->getAlert($idAlert);

        $this->assertSame($name, $alert['name']);
        $this->assertSame([], $alert['additional_emails']);
        $this->assertSame([], $alert['phone_numbers']);
        $this->assertEquals(1, $alert['email_me']);
    }

    public function test_addAlert_ShouldStoreAdditionalEmailsAsAList()
    {
        $this->setSuperUser();

        $id = $this->createAlert('MyCustomAlert', 'week', null, 'nb_visits', 'MultiSites_getOne', 'less_than', 'matches_exactly', array('test1@example.com', '', 'test2@example.com'));

        $this->assertSame('["test1@example.com","test2@example.com"]', $this->getStoredAlertColumn($id, 'additional_emails'));
        $this->assertSame(['test1@example.com', 'test2@example.com'], $this->api->getAlert($id)['additional_emails']);
    }

    public function test_addAlert_ShouldStoreReportMediumsAsAList()
    {
        $this->setSuperUser();

        $id = $this->api->addAlert('MyCustomAlert', $this->idSite, 'week', 0, ['test1@example.com'], [], 'nb_visits', 'less_than', 5, 1, 'MultiSites_getOne', false, false, [1 => 'email']);

        $this->assertSame('["email"]', $this->getStoredAlertColumn($id, 'report_mediums'));
        $this->assertSame(['email'], $this->api->getAlert($id)['report_mediums']);
    }

    public function test_editAlert_ShouldStoreReportMediumsAsAList()
    {
        $this->setSuperUser();

        $id = $this->createAlert('MyCustomAlert');
        $this->api->editAlert($id, 'MyCustomAlert', $this->idSite, 'week', 0, ['test1@example.com'], [], 'nb_visits', 'less_than', 5, 1, 'MultiSites_getOne', false, false, [2 => 'mobile', 5 => 'email']);

        $this->assertSame('["mobile","email"]', $this->getStoredAlertColumn($id, 'report_mediums'));
        $this->assertSame(['mobile', 'email'], $this->api->getAlert($id)['report_mediums']);
    }

    /**
     * @dataProvider getStoredListColumnValues
     */
    public function test_getAlert_ShouldReturnListColumnsAsLists(string $column, string $storedValue, ?array $expected)
    {
        $this->setSuperUser();

        $id = $this->createAlert('MyCustomAlert');
        Db::query('UPDATE ' . Common::prefixTable('alert') . ' SET ' . $column . ' = ? WHERE idalert = ?', [$storedValue, $id]);

        $this->assertSame($expected, $this->api->getAlert($id)[$column]);
    }

    public function getStoredListColumnValues(): iterable
    {
        yield ['additional_emails', '{"0":"test1@example.com","2":"test2@example.com"}', ['test1@example.com', 'test2@example.com']];
        yield ['additional_emails', '"test1@example.com"', []];
        yield ['phone_numbers', '{"1":"+1234567890"}', ['+1234567890']];
        yield ['phone_numbers', 'null', null];
        yield ['report_mediums', '{"1":"email","3":"mobile"}', ['email', 'mobile']];
        yield ['report_mediums', '1', []];
    }

    private function getStoredAlertColumn(int $idAlert, string $column): string
    {
        return Db::fetchOne('SELECT ' . $column . ' FROM ' . Common::prefixTable('alert') . ' WHERE idalert = ?', [$idAlert]);
    }

    public function test_addAlert_ShouldFail_IfDescriptionTooLong()
    {
        $this->setSuperUser();
        $this->expectException(\Piwik\Http\BadRequestException::class);
        $this->expectExceptionCode(400);
        $this->expectExceptionMessage('CustomAlerts_ParmeterIsTooLong');

        $this->createAlert('MyCustomAlert', 'week', null, 'nb_visits', 'MultiSites_getOne', 'less_than', 'matches_exactly', array('test1@example.com', 'test2@example.com'), 1, str_repeat('x', 256));
    }

    protected function assertIsAlert(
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

        $alert = $this->api->getAlert($id);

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
            'phone_numbers'     => array(),
            'slack_channel_id'  => '',
            'ms_teams_webhook_url'  => '',
            'compared_to'       => 1,
            'id_sites'          => $idSites,
            'report_mediums'     => ['email', 'mobile']
        );

        $this->assertEquals($expected, $alert);
    }

    public function test_editAlert_ShouldFail_IfNotPermission()
    {
        $this->expectException(\Piwik\Exception\ThingNotFoundException::class);
        $this->expectExceptionCode(404);
        $this->expectExceptionMessage('CustomAlerts_AlertDoesNotExist');

        $this->editAlert(2, 'MyCustomAlert', 'day');
    }

    public function test_editAlert_ShouldFail_IfNotOwnerOfAlertEvenIfUserIsSuperUser()
    {
        $this->expectException(\Piwik\Exception\NoPrivilegesException::class);
        $this->expectExceptionCode(403);
        $this->expectExceptionMessage('CustomAlerts_AccessException');

        $this->setSuperUser();
        FakeAccess::$identity = 'test';
        $this->editAlert(2, 'MyCustomAlert', 'day');
    }

    protected function editAlert(
        $id,
        $name,
        $period = 'week',
        $idSites = null,
        $metric = 'nb_visits',
        $report = 'MultiSites_getOne',
        $metricCondition = 'less_than',
        $reportCondition = 'matches_exactly',
        $emails = array('test1@example.com', 'test2@example.com'),
        $description = ''
    ) {
        if (is_null($idSites)) {
            $idSites = $this->idSite;
        }

        // those should be dropped by the api as they do not exist in Piwik
        $phoneNumbers = array('+1234567890', '1234567890');
        $comparedTo   = 1;

        $id = $this->api->editAlert(
            $id,
            $name,
            $idSites,
            $period,
            0,
            $emails,
            $phoneNumbers,
            $metric,
            $metricCondition,
            $metricMatched = 5,
            $comparedTo,
            $report,
            $reportCondition,
            'Piwik',
            ['email', 'mobile'],
            '',
            '',
            $description
        );
        return $id;
    }

    public function test_editAlert_ShouldFail_IfNotExists()
    {
        $this->expectException(\Piwik\Exception\ThingNotFoundException::class);
        $this->expectExceptionCode(404);
        $this->expectExceptionMessage('CustomAlerts_AlertDoesNotExist');

        $this->editAlert(99999, 'MyCustomAlert', 'day');
    }

    public function test_editAlert_ShouldFail_IfNotPermissionForWebsites()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('checkUserHasViewAccess Fake exception');

        $id = $this->createAlert('MyAlert');
        $this->editAlert($id, 'MyCustomAlert', 'day', array(9999));
    }

    public function test_editAlert_ShouldFail_IfInvalidMetricCondition()
    {
        $this->expectException(\Piwik\Http\BadRequestException::class);
        $this->expectExceptionCode(400);
        $this->expectExceptionMessage('CustomAlerts_InvalidMetricCondition');

        $this->setSuperUser();

        $id = $this->createAlert('MyAlert');
        $this->editAlert($id, 'InvalidMetricCondition', 'week', null, 'nb_visits', 'MultiSites_getOne', 'InvaLiD');
    }

    public function test_editAlert_ShouldFail_IfEmptyMetricCondition()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('CustomAlerts_InvalidMetricCondition');

        $this->setSuperUser();

        $id = $this->createAlert('MyAlert');
        $this->editAlert($id, 'EmptyMetricCondition', 'week', null, 'nb_visits', 'MultiSites_getOne', '');
    }

    public function test_editAlert_ShouldFail_IfInvalidReportCondition()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('CustomAlerts_InvalidReportCondition');

        $this->setSuperUser();

        $id = $this->createAlert('MyAlert');
        $this->editAlert($id, 'InvalidReportCondition', 'week', null, 'nb_visits', 'MultiSites_getOne', 'less_than', 'InvaLiD');
    }

    public function test_editAlert_ShouldFail_IfInvalidEmail()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('UsersManager_ExceptionInvalidEmail (inv+34i32s?y)');

        $this->setSuperUser();

        $id = $this->createAlert('MyAlert');
        $this->editAlert($id, 'InvalidEmail', 'week', null, 'nb_visits', 'MultiSites_getOne', 'less_than', 'matches_any', array('test@example.com', 'inv+34i32s?y', 'test2@example.com'));
    }

    public function test_editAlert_ShouldStoreTheReportHoldingTheFiguresOfARetiredReport()
    {
        $this->setSuperUser();
        $idSite = Fixture::createWebsite('2012-08-11 11:22:33', $ecommerce = 1);

        $id = $this->createAlert('MyAlert', 'week', [$idSite]);
        $this->editAlert($id, 'MyAlert', 'week', [$idSite], 'nb_conversions', 'Goals_get_idGoal--0');

        $this->assertSame('Goals_get_idGoal--ecommerceOrder', $this->api->getAlert($id)['report']);
    }

    public function test_editAlert_ShouldUpdateExistingEntry()
    {
        $this->setSuperUser();

        $id = $this->editAlert(2, 'MyCustomAlert', 'day', null, 'nb_visits', 'MultiSites_getOne', 'less_than', 'matches_exactly', array('test1@example.com', 'test2@example.com'), 'Updated description');
        $this->assertEquals(2, $id);

        $this->assertIsAlert(2, 'MyCustomAlert', 'day', array(1), 'superUserLogin', 'nb_visits', 'less_than', 5, 'MultiSites_getOne', 'matches_exactly', 'Piwik', 'Updated description');
    }

    public function test_editAlert_ShouldOnlyWriteToAnAlertOfTheCheckedOwner()
    {
        $this->setSuperUser();

        $replaced = false;
        Piwik::addAction('CustomAlerts.validateReportParameters', function () use (&$replaced) {
            if ($replaced) {
                return;
            }
            $replaced = true;

            $model = new Model();
            $model->deleteAlert(3);
            $model->createAlert('OtherOwnersAlert', [$this->idSite2], 'otherUser', 'month', 0, ['test1@example.com', 'test2@example.com'], [], 'nb_visits', 'less_than', 5, 1, 'MultiSites_getOne', 'matches_exactly', 'Piwik', ['email', 'mobile'], '', '');
        });

        $this->editAlert(3, 'MyCustomAlert', 'day', $this->idSite);

        $this->assertTrue($replaced);
        $alert = (new Model())->getAlert(3);
        $this->assertSame('OtherOwnersAlert', $alert['name']);
        $this->assertSame('otherUser', $alert['login']);
        $this->assertSame('month', $alert['period']);
        $this->assertEquals([$this->idSite2], $alert['id_sites']);
    }

    public function test_getAlert_ShouldLoadAlertAndRelatedWebsiteIds_IfExists()
    {
        $this->setSuperUser();

        $this->assertIsAlert(1, 'Initial1', 'day', array(1));
        $this->assertIsAlert(2, 'Initial2', 'week', array(1, 2));
        $this->assertIsAlert(3, 'Initial3', 'month', array(2));
    }

    public function test_getAlerts_shouldReturnAllAlertsThatMatchTheIdSites()
    {
        $this->setSuperUser();

        $alerts = $this->api->getAlerts(array($this->idSite));
        $this->assertCount(2, $alerts);
        $this->assertEquals('Initial1', $alerts[0]['name']);
        $this->assertEquals('Initial2', $alerts[1]['name']);

        $alerts = $this->api->getAlerts(array($this->idSite2));
        $this->assertCount(2, $alerts);
        $this->assertEquals('Initial2', $alerts[0]['name']);
        $this->assertEquals('Initial3', $alerts[1]['name']);

        $alerts = $this->api->getAlerts(array($this->idSite2, $this->idSite));
        $this->assertCount(3, $alerts);
    }

    public function test_getAlerts_shouldReturnOnlyAlertsThatMatchTheLogin()
    {
        $siteIds = array($this->idSite2, $this->idSite);

        FakeAccess::$idSitesView = $siteIds;

        $alerts = $this->api->getAlerts($siteIds);
        $this->assertCount(0, $alerts);

        FakeAccess::$identity = 'superUserLogin';
        $alerts               = $this->api->getAlerts($siteIds);
        $this->assertCount(3, $alerts);
    }

    public function test_getAlerts_shouldReturnAllAlertsIfSuperUserAndReturnAllFlagIsEnabled()
    {
        $siteIds = array($this->idSite2, $this->idSite);

        $this->setSuperUser();
        FakeAccess::$identity    = 'AnyLogin';
        FakeAccess::$idSitesView = $siteIds;

        $alerts = $this->api->getAlerts($siteIds, true);
        $this->assertCount(3, $alerts);

        $alerts = $this->api->getAlerts($siteIds, false);
        $this->assertCount(0, $alerts);
    }

    public function test_getAlerts_shouldNotReturnAllAlertsIfReturnAllFlagIsEnabledButUserIsNotSuperUser()
    {
        $siteIds = array($this->idSite2, $this->idSite);

        $this->setUser();
        FakeAccess::$identity    = 'AnyLogin';
        FakeAccess::$idSitesView = $siteIds;

        $alerts = $this->api->getAlerts($siteIds, true);
        $this->assertCount(0, $alerts);
    }

    public function test_getAlerts_shouldFail_IfUserDoesNotHaveAccessToWebsite()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('checkUserHasViewAccess Fake exception');

        FakeAccess::clearAccess();

        $this->api->getAlerts(array($this->idSite));
    }

    public function test_getAllAlerts_shouldReturnAllAlerts()
    {
        $this->setSuperUser();

        $alerts = $this->api->getAlerts(array($this->idSite2, $this->idSite));
        $this->assertCount(3, $alerts);
        $this->assertEquals('Initial1', $alerts[0]['name']);
        $this->assertEquals('Initial2', $alerts[1]['name']);
        $this->assertEquals('Initial3', $alerts[2]['name']);
    }

    public function test_getAlert_ShouldFail_IfInvalidIdProvided()
    {
        $this->expectException(\Piwik\Exception\ThingNotFoundException::class);
        $this->expectExceptionCode(404);
        $this->expectExceptionMessage('CustomAlerts_AlertDoesNotExist');

        $this->setSuperUser();

        $this->api->getAlert(9999);
    }

    public function test_getAlert_ShouldFail_IfNotOwnerOfAlert()
    {
        $this->expectException(\Piwik\Exception\ThingNotFoundException::class);
        $this->expectExceptionCode(404);
        $this->expectExceptionMessage('CustomAlerts_AlertDoesNotExist');

        $this->api->getAlert(2);
    }

    public function test_getAlert_ShouldFail_IfNotOwnerOfAlertEventIfUserIsSuperUser()
    {
        $this->expectException(\Piwik\Exception\NoPrivilegesException::class);
        $this->expectExceptionCode(403);
        $this->expectExceptionMessage('CustomAlerts_AccessException');

        $this->setSuperUser();
        FakeAccess::$identity = 'test';
        $this->api->getAlert(2);
    }

    public function test_getAlert_ShouldAnswerAnotherUsersAlertLikeAMissingOne()
    {
        $foreignAlert = $this->getAlertException(2);
        $missingAlert = $this->getAlertException(9999);

        $this->assertInstanceOf(\Piwik\Exception\ThingNotFoundException::class, $foreignAlert);
        $this->assertSame(get_class($missingAlert), get_class($foreignAlert));
        $this->assertSame($missingAlert->getCode(), $foreignAlert->getCode());
        $this->assertSame($missingAlert->getMessage(), $foreignAlert->getMessage());
    }

    private function getAlertException(int $idAlert): \Exception
    {
        try {
            $this->api->getAlert($idAlert);
        } catch (\Exception $e) {
            return $e;
        }

        $this->fail('Expected getAlert(' . $idAlert . ') to fail');
    }

    public function test_getAlert_ShouldReturnAlertIfAllowedAndExists()
    {
        $this->setSuperUser();
        $this->api->getAlert(2);

        $this->assertIsAlert(2, 'Initial2', 'week', array($this->idSite, $this->idSite2));
    }

    public function test_getValuesForAlertInPast_ShouldFail_IfInvalidIdProvided()
    {
        $this->expectException(\Piwik\Exception\ThingNotFoundException::class);
        $this->expectExceptionCode(404);
        $this->expectExceptionMessage('CustomAlerts_AlertDoesNotExist');

        $this->setSuperUser();

        $this->api->getValuesForAlertInPast(9999, 1);
    }

    public function test_getValuesForAlertInPast_ShouldFail_IfNotOwnerOfAlert()
    {
        $this->expectException(\Piwik\Exception\ThingNotFoundException::class);
        $this->expectExceptionCode(404);
        $this->expectExceptionMessage('CustomAlerts_AlertDoesNotExist');

        $this->api->getValuesForAlertInPast(2, 1);
    }

    public function test_getValuesForAlertInPast_ShouldFail_IfNotOwnerOfAlertEventIfUserIsSuperUser()
    {
        $this->expectException(\Piwik\Exception\NoPrivilegesException::class);
        $this->expectExceptionCode(403);
        $this->expectExceptionMessage('CustomAlerts_AccessException');

        $this->setSuperUser();
        FakeAccess::$identity = 'test';
        $this->api->getValuesForAlertInPast(2, 1);
    }

    public function test_getValuesForAlertInPast_ShouldReturnAValueForAllSites()
    {
        $this->setSuperUser();
        $values = $this->api->getValuesForAlertInPast(2, 0);

        $expected = array(
            array('idSite' => $this->idSite, 'value' => null),
            array('idSite' => $this->idSite2, 'value' => null),
        );

        $this->assertEquals($expected, $values);
    }

    public function test_deleteAlert_ShouldRemoveAlert()
    {
        $this->setSuperUser();
        $alerts    = $this->api->getAlerts(array($this->idSite, $this->idSite2));
        $numAlerts = count($alerts);

        $this->api->deleteAlert(2);

        $alerts         = $this->api->getAlerts(array($this->idSite, $this->idSite2));
        $numAlertsAfter = count($alerts);

        $this->assertEquals($numAlerts - 1, $numAlertsAfter);
    }

    public function test_deleteAlert_ShouldFail_IfNotOwnerOfAlert()
    {
        $this->expectException(\Piwik\Exception\ThingNotFoundException::class);
        $this->expectExceptionCode(404);
        $this->expectExceptionMessage('CustomAlerts_AlertDoesNotExist');

        $this->api->deleteAlert(2);
    }

    public function test_deleteAlert_ShouldFail_IfNotOwnerOfAlertEvenIfUserIsSuperuser()
    {
        $this->expectException(\Piwik\Exception\NoPrivilegesException::class);
        $this->expectExceptionCode(403);
        $this->expectExceptionMessage('CustomAlerts_AccessException');

        $this->setSuperUser();
        FakeAccess::$identity = 'test';

        $this->api->deleteAlert(2);
    }

    /**
     * @dataProvider getAlertIdMethodsAndNonIntegerIds
     */
    public function test_alertIdMethods_ShouldRejectNonIntegerAlertId_AndKeepOtherUsersAlert(string $method, bool $isArray)
    {
        $idOtherAlert = $this->createAlertOwnedByOtherUser();

        $this->setSuperUser();

        $idAlert = $isArray ? [$idOtherAlert] : $idOtherAlert . 'abc';
        $params  = array_merge(['idAlert' => $idAlert], $this->getRequiredParamsForAlertIdMethod($method));

        try {
            Request::processRequest('CustomAlerts.' . $method, $params);
            $this->fail('Expected request with non-integer idAlert to be rejected');
        } catch (\Exception $e) {
            $this->assertStringContainsString('General_PleaseSpecifyValue', $e->getMessage());
        }

        $this->assertOtherUsersAlertIsUnchanged($idOtherAlert);
        $this->assertSame('Initial1', $this->api->getAlert(1)['name']);
    }

    public function getAlertIdMethodsAndNonIntegerIds(): iterable
    {
        foreach (['getAlert', 'getValuesForAlertInPast', 'editAlert', 'deleteAlert'] as $method) {
            yield $method . ' with array' => [$method, true];
            yield $method . ' with non-numeric string' => [$method, false];
        }
    }

    private function getRequiredParamsForAlertIdMethod(string $method): array
    {
        if ($method === 'getValuesForAlertInPast') {
            return ['subPeriodN' => 1];
        }

        if ($method !== 'editAlert') {
            return [];
        }

        return [
            'name'             => 'Edited',
            'idSites'          => [$this->idSite],
            'period'           => 'week',
            'emailMe'          => 0,
            'additionalEmails' => [],
            'phoneNumbers'     => [],
            'metric'           => 'nb_visits',
            'metricCondition'  => 'less_than',
            'metricValue'      => 5,
            'comparedTo'       => 1,
            'reportUniqueId'   => 'MultiSites_getOne',
            'reportMediums'    => ['email'],
        ];
    }

    private function createAlertOwnedByOtherUser(): int
    {
        $this->setSuperUser();
        FakeAccess::$identity = 'otherUser';
        $idAlert = (int) $this->createAlert('OtherUsersAlert', 'week', [$this->idSite, $this->idSite2]);
        FakeAccess::$identity = 'superUserLogin';

        return $idAlert;
    }

    private function assertOtherUsersAlertIsUnchanged(int $idAlert): void
    {
        FakeAccess::$identity = 'otherUser';
        $alert = $this->api->getAlert($idAlert);
        FakeAccess::$identity = 'superUserLogin';

        $this->assertSame('OtherUsersAlert', $alert['name']);
        $this->assertEquals([$this->idSite, $this->idSite2], $alert['id_sites']);
    }

    public function test_triggerAlert_getTriggeredAlertsForPeriod_ShouldMarkAlertAsTriggeredForGivenWebsite()
    {
        $this->setSuperUser();

        $this->model->triggerAlert(2, 1, 94, 48, Date::now()->getDatetime());
        $triggeredAlerts = $this->api->getTriggeredAlerts(array(1));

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
            'value_new'         => 94,
            'value_old'         => 48,
            'additional_emails' => array('test1@example.com', 'test2@example.com'),
            'phone_numbers'     => array(),
            'slack_channel_id'  => '',
            'ms_teams_webhook_url'  => '',
            'email_me'          => 0,
            'compared_to'       => 1,
            'id_sites'          => array(1, 2),
            'report_mediums'    => array('email', 'mobile')
        );

        $this->assertEquals(array($expected), $triggeredAlerts);
    }

    public function test_getTriggeredAlerts_ShouldThrowException_IfNotEnoughPermission()
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('checkUserHasViewAccess Fake exception');

        $this->setUser();
        $this->api->getTriggeredAlerts(array(1));
    }

    public function test_getTriggeredAlerts_ShouldReturnAllThatMatchesLoginAndIdSite()
    {
        $idSite = 1;

        $this->setSuperUser();
        $this->model->triggerAlert(2, $idSite, 99, 48, Date::now()->getDatetime());

        $triggeredAlerts = $this->api->getTriggeredAlerts(array($idSite));
        $this->assertCount(1, $triggeredAlerts);

        $triggeredAlerts = $this->api->getTriggeredAlerts(array($idSite, 2));
        $this->assertCount(1, $triggeredAlerts);

        // no matching site
        $triggeredAlerts = $this->api->getTriggeredAlerts(array(2));
        $this->assertCount(0, $triggeredAlerts);

        // different login
        FakeAccess::$identity = 'differentLoginButStillSuperuser';
        $triggeredAlerts      = $this->api->getTriggeredAlerts(array($idSite, 2));
        $this->assertCount(0, $triggeredAlerts);

        // different login
        $this->setUser();
        FakeAccess::$idSitesView = array(1);
        $triggeredAlerts         = $this->api->getTriggeredAlerts(array(1));
        $this->assertCount(0, $triggeredAlerts);
    }
}
