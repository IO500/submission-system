<?php
declare(strict_types=1);

namespace App\Command;

use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\Datasource\ConnectionManager;

/**
 * bin/cake migrate_production_flag
 *
 * Backfills information_production on existing submissions by combining the
 * two signals that define a production system:
 *
 *   1. List membership (authoritative, always available): any submission that
 *      appears in a "Production" or "10 Node Production" list, across all
 *      releases / BoFs, is production.
 *   2. The submission's own JSON (StorageSystem "usage" attribute): only for
 *      NEW submissions — those in no list yet AND submitted after the last
 *      released list — i.e. candidates for the upcoming release. This catches
 *      production submissions made before submission-time flagging was
 *      deployed, without re-reading old rejected/invalid orphans from past
 *      cycles that were never listed.
 *
 * Historical submissions (already in some list) are left entirely to signal 1;
 * their JSON is never read. The command only ever SETS the flag to 1 — it never
 * downgrades an existing value, so it is safe to re-run.
 */
class MigrateProductionFlagCommand extends Command
{
    /**
     * Type URLs whose lists imply a production system. Matched on `url`
     * (not numeric id) because the url is the stable identifier the app
     * routes on and is guaranteed identical across databases.
     */
    private const PRODUCTION_TYPE_URLS = ['production', 'ten-production'];

    public static function defaultName(): string
    {
        return 'migrate_production_flag';
    }

    protected function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        $parser->setDescription(
            'Backfill information_production from production-list membership and ' .
            'each submission\'s stored JSON (StorageSystem usage).'
        );

        $parser->addOption('dry-run', [
            'boolean' => true,
            'default' => false,
            'help'    => 'Print what would change without writing to the database.',
        ]);

        return $parser;
    }

    public function execute(Arguments $args, ConsoleIo $io): ?int
    {
        $dryRun = (bool)$args->getOption('dry-run');

        if ($dryRun) {
            $io->out('<warning>Dry-run mode — no changes will be written.</warning>');
        }

        /** @var \Cake\Database\Connection $db */
        $db = ConnectionManager::get('default');

        // Signal 1: submissions that appear in any production list.
        $inProductionList = $this->fetchProductionListMembers($db);
        $io->out(count($inProductionList) . ' submission(s) belong to a production list.');

        // Submissions already in any list at all are "historical" — handled by
        // signal 1 only. Everything else is a new/pending submission we may need
        // to flag from its JSON.
        $inAnyList = $this->fetchAllListMembers($db);

        // Only submissions newer than the last released list are candidates for
        // the JSON pass — i.e. submissions for the upcoming release. This keeps
        // us from re-reading old orphans from past cycles.
        $cutoff = $this->lastReleasedListDate($db);
        $io->out('New-submission cutoff (last released list): ' . ($cutoff ?? '(none)'));

        // Walk every submission and collect the ones to flag as production.
        // We only ever set the flag to 1, so we look only at rows currently 0.
        $submissions = $db->execute(
            'SELECT id, information_submission_date FROM submissions ' .
            'WHERE information_production = 0 ORDER BY id ASC'
        )->fetchAll('assoc');

        $toOne   = [];  // ids to set 1
        $byList  = 0;   // flagged via list membership
        $byJson  = 0;   // flagged via JSON usage (new submissions only)
        $skipped = 0;   // new submissions checked but not production / no JSON

        foreach ($submissions as $row) {
            $id = (int)$row['id'];

            if (isset($inProductionList[$id])) {
                $toOne[] = $id;
                $byList++;
                continue;
            }

            // Only check the JSON for NEW submissions: in no list yet AND
            // submitted after the last released list.
            if (isset($inAnyList[$id])) {
                continue;
            }

            $subDate = (string)$row['information_submission_date'];
            if ($cutoff !== null && $subDate <= $cutoff) {
                continue;
            }

            if ($this->jsonUsage($id) === 'production') {
                $toOne[] = $id;
                $byJson++;
            } else {
                $skipped++;
            }
        }

        $io->out(sprintf(
            'To flag: %d (by list: %d, by JSON usage of new submissions: %d). New checked but not production: %d.',
            count($toOne),
            $byList,
            $byJson,
            $skipped
        ));

        if ($toOne) {
            $io->verbose('  -> set 1: ' . implode(', ', $toOne));
        }

        if ($dryRun) {
            $io->out('Dry-run complete — no changes written.');

            return self::CODE_SUCCESS;
        }

        if ($toOne) {
            $this->bulkUpdate($db, $toOne, 1);
        }

        $io->out('Done. Flagged ' . count($toOne) . ' submission(s) as production.');

        return self::CODE_SUCCESS;
    }

    /**
     * @return array<int,bool> Map of submission_id => true for every submission
     *                         in a production / 10-node-production list.
     */
    private function fetchProductionListMembers(\Cake\Database\Connection $db): array
    {
        $placeholders = implode(',', array_fill(0, count(self::PRODUCTION_TYPE_URLS), '?'));

        $rows = $db->execute(
            'SELECT DISTINCT ls.submission_id AS id ' .
            'FROM listings_submissions ls ' .
            'JOIN listings l ON l.id = ls.listing_id ' .
            'JOIN types t ON t.id = l.type_id ' .
            "WHERE t.url IN ({$placeholders})",
            self::PRODUCTION_TYPE_URLS
        )->fetchAll('assoc');

        $members = [];
        foreach ($rows as $r) {
            $members[(int)$r['id']] = true;
        }

        return $members;
    }

    /**
     * The release_date of the most recently released list (a release that has
     * listings and whose date is in the past). Submissions after this date are
     * candidates for the upcoming, not-yet-released list.
     *
     * @return string|null 'YYYY-MM-DD', or null if no released list exists.
     */
    private function lastReleasedListDate(\Cake\Database\Connection $db): ?string
    {
        $row = $db->execute(
            'SELECT MAX(r.release_date) AS d ' .
            'FROM releases r JOIN listings l ON l.release_id = r.id ' .
            'WHERE r.release_date < CURDATE()'
        )->fetch('assoc');

        return $row && $row['d'] !== null ? (string)$row['d'] : null;
    }

    /**
     * @return array<int,bool> Map of submission_id => true for every submission
     *                         that belongs to any list (i.e. is not brand new).
     */
    private function fetchAllListMembers(\Cake\Database\Connection $db): array
    {
        $rows = $db->execute(
            'SELECT DISTINCT submission_id AS id FROM listings_submissions'
        )->fetchAll('assoc');

        $members = [];
        foreach ($rows as $r) {
            $members[(int)$r['id']] = true;
        }

        return $members;
    }

    /**
     * Read the StorageSystem "usage" attribute from a submission's JSON file.
     *
     * @return string|null The usage value, or null if the file is missing or
     *                      unparseable, or has no StorageSystem node.
     */
    private function jsonUsage(int $id): ?string
    {
        $file = ROOT . DS . 'webroot' . DS . 'files' . DS . 'submissions' . DS . $id . '.json';

        if (!file_exists($file)) {
            return null;
        }

        $json = json_decode((string)file_get_contents($file), true);

        if (!is_array($json)) {
            return null;
        }

        $storageSystem = $this->findInformation($json, 'type', 'STORAGESYSTEM');

        if ($storageSystem === null) {
            return null;
        }

        return $storageSystem['att']['usage'] ?? null;
    }

    /**
     * @param array<int> $ids
     */
    private function bulkUpdate(\Cake\Database\Connection $db, array $ids, int $value): void
    {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $db->execute(
            "UPDATE submissions SET information_production = ? WHERE id IN ({$placeholders})",
            array_merge([$value], $ids)
        );
    }

    /**
     * Recursively search $array for an element where $key === $value
     * (case-insensitive) and return the array node that contains it.
     * Mirrors SubmissionsController::find_information().
     */
    private function findInformation(array $array, string $key, string $value): ?array
    {
        $iterator = new \RecursiveArrayIterator($array);
        $recursive = new \RecursiveIteratorIterator(
            $iterator,
            \RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($recursive as $k => $v) {
            if ($k === $key && strtolower((string)$v) === strtolower($value)) {
                return $recursive->getSubIterator($recursive->getDepth() - 1)->current();
            }
        }

        return null;
    }
}
