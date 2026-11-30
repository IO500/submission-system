<?php
declare(strict_types=1);

namespace App\Test\Fixture;

use Cake\TestSuite\Fixture\TestFixture;

/**
 * ListIsc18Io500Fixture
 */
class ListIsc18Io500Fixture extends TestFixture
{
    /**
     * Table name
     *
     * @var string
     */
    public string $table = 'list_isc18_io500';
    /**
     * Init method
     *
     * @return void
     */
    public function init(): void
    {
        $this->records = [
            [
                'id' => 1,
                'listing_id' => 1,
                'submission_id' => 1,
                'score' => 1,
            ],
        ];
        parent::init();
    }
}
