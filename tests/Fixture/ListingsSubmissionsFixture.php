<?php
declare(strict_types=1);

namespace App\Test\Fixture;

use Cake\TestSuite\Fixture\TestFixture;

/**
 * ListingsSubmissionsFixture
 */
class ListingsSubmissionsFixture extends TestFixture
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
                'listing_id' => 1,
                'submission_id' => 1,
                'score' => 1,
            ],
        ];
        parent::init();
    }
}
