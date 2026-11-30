<?php
declare(strict_types=1);

namespace App\Test\TestCase\Database;

use Cake\Database\Schema\TableSchema;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\TestCase;

/**
 * ListingsController::create_table()/delete_table() issue live DDL when a list is
 * released, building the per-release `list_*` table with TableSchema and running the
 * generated SQL on the `default` connection. Cake 5 reshaped that API, so the generated
 * statements are exercised here against the local test database - never a shared one.
 */
class RuntimeTableDdlTest extends TestCase
{
    private const TABLE = 'list_ddl_check';

    public function tearDown(): void
    {
        ConnectionManager::get('test')->execute('DROP TABLE IF EXISTS ' . self::TABLE);
        parent::tearDown();
    }

    public function testCreateAndDropListTable(): void
    {
        $db = ConnectionManager::get('test');

        // The same schema ListingsController::create_table() builds.
        $schema = (new TableSchema(self::TABLE))
            ->addColumn('id', ['type' => 'integer'])
            ->addColumn('listing_id', ['type' => 'integer', 'length' => 11])
            ->addColumn('submission_id', ['type' => 'integer', 'length' => 11])
            ->addColumn('score', ['type' => 'float'])
            ->addConstraint('primary', ['type' => 'primary', 'columns' => ['id']]);

        foreach ($schema->createSql($db) as $sql) {
            $db->execute($sql);
        }

        $tables = $db->getSchemaCollection()->listTables();
        $this->assertContains(self::TABLE, $tables, 'create_table DDL did not create the table');

        $created = $db->getSchemaCollection()->describe(self::TABLE);
        $this->assertSame(['id', 'listing_id', 'submission_id', 'score'], $created->columns());
        $this->assertSame(['id'], $created->getConstraint('primary')['columns']);

        // The table must accept the rows the release code writes into it.
        $db->execute(
            'INSERT INTO ' . self::TABLE . ' (listing_id, submission_id, score) VALUES (:l, :s, :sc)',
            ['l' => 1, 's' => 1, 'sc' => 12.5],
            ['l' => 'integer', 's' => 'integer', 'sc' => 'float']
        );
        $this->assertSame(
            1,
            (int)$db->execute('SELECT COUNT(*) AS c FROM ' . self::TABLE)->fetch('assoc')['c']
        );

        foreach ($schema->dropSql($db) as $sql) {
            $db->execute($sql);
        }

        $this->assertNotContains(
            self::TABLE,
            $db->getSchemaCollection()->listTables(),
            'delete_table DDL did not drop the table'
        );
    }
}
