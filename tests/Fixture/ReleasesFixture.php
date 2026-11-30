<?php
declare(strict_types=1);

namespace App\Test\Fixture;

use Cake\TestSuite\Fixture\TestFixture;

/**
 * ReleasesFixture
 */
class ReleasesFixture extends TestFixture
{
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
                'acronym' => 'Lorem ip',
                'release_date' => '2021-08-28',
                'enable_ranked_list' => 1,
                'enable_10_node_list' => 1,
                'enable_full_list' => 1,
                'enable_historical_list' => 1,
            ],
        ];
        parent::init();
    }
}
