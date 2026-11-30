<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;

/**
 * Cake 5 silently ignores `contain` in paginator settings, which is how the submission
 * list columns that come from associations (release, status) went blank after the upgrade.
 * The warning it logs is easy to miss, so assert the associations are actually hydrated.
 */
class SubmissionsPaginationTest extends TestCase
{
    use IntegrationTestTrait;

    protected array $fixtures = [
        'app.Users',
        'app.Submissions',
        'app.Releases',
        'app.Status',
        'app.Questionnaires',
    ];

    public function testMineContainsAssociations(): void
    {
        $this->get('/login');

        $users = TableRegistry::getTableLocator()->get('Users');
        $user = $users->newEntity([
            'username' => 'pagination_check',
            'email' => 'pagination-check@example.org',
            'password' => 'Str0ng-Passw0rd!',
            'first_name' => 'Pagination',
            'last_name' => 'Check',
            'active' => true,
            'is_superuser' => false,
            'role' => 'user',
            'role_id' => 1,
        ], ['validate' => false]);
        $users->saveOrFail($user);

        // The fixture submission belongs to the fixture user; hand it to this one.
        ConnectionManager::get('test')->execute(
            'UPDATE submissions SET user_id = :id WHERE id = 1',
            ['id' => $user->id]
        );

        $this->session(['Auth' => $user->toArray()]);
        $this->get('/submissions/mine');
        $this->assertResponseOk();

        $submissions = $this->viewVariable('submissions');
        $this->assertNotNull($submissions, 'the action set no submissions');

        $first = null;
        foreach ($submissions as $submission) {
            $first = $submission;
            break;
        }
        $this->assertNotNull($first, 'the submission list came back empty');
        $this->assertNotNull($first->release, '`contain` was dropped: release is not loaded');
        $this->assertNotNull($first->status, '`contain` was dropped: status is not loaded');
    }
}
