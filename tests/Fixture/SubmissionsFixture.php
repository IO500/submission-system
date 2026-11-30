<?php
declare(strict_types=1);

namespace App\Test\Fixture;

use Cake\TestSuite\Fixture\TestFixture;

/**
 * SubmissionsFixture
 */
class SubmissionsFixture extends TestFixture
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
                'release_id' => 1,
                'status_id' => 1,
                'information_system' => 'Lorem ipsum dolor sit amet',
                'information_institution' => 'Lorem ipsum dolor sit amet',
                'information_storage_vendor' => 'Lorem ipsum dolor sit amet',
                'information_filesystem_type' => 'Lorem ipsum dolor sit amet',
                'information_client_nodes' => 1,
                'information_client_total_procs' => 1,
                'io500_score' => 1.5,
                'io500_bw' => 1.5,
                'io500_md' => 1.5,
                'io500_tot_iops' => 1.5,
                'information_data' => 'Lorem ipsum dolor sit amet',
                'information_10_node_challenge' => 1,
                'information_list_name' => 'Lorem ipsum dolor sit amet',
                'information_identifier' => 'Lorem ipsum dolor sit amet',
                'information_submitter' => 'Lorem ipsum dolor sit amet',
                'information_submission_date' => '2021-08-28',
                'information_embargo_end_date' => 'Lorem ipsum dolor sit amet',
                'information_storage_install_date' => 'Lorem ipsum dolor sit amet',
                'information_storage_refresh_date' => 'Lorem ipsum dolor sit amet',
                'information_filesystem_name' => 'Lorem ipsum dolor sit amet',
                'information_filesystem_version' => 'Lorem ipsum dolor sit amet',
                'information_client_procs_per_node' => 'Lorem ipsum dolor sit amet',
                'information_client_operating_system' => 'Lorem ipsum dolor sit amet',
                'information_client_operating_system_version' => 'Lorem ipsum dolor sit amet',
                'information_client_kernel_version' => 'Lorem ipsum dolor sit amet',
                'information_md_nodes' => 1,
                'information_md_storage_devices' => 1,
                'information_md_storage_type' => 'Lorem ipsum dolor sit amet',
                'information_md_volatile_memory_capacity' => 'Lorem ipsum dolor sit amet',
                'information_md_storage_interface' => 'Lorem ipsum dolor sit amet',
                'information_md_network' => 'Lorem ipsum dolor sit amet',
                'information_md_software_version' => 'Lorem ipsum dolor sit amet',
                'information_md_operating_system_version' => 'Lorem ipsum dolor sit amet',
                'information_ds_nodes' => 1,
                'information_ds_storage_devices' => 1,
                'information_ds_storage_type' => 'Lorem ipsum dolor sit amet',
                'information_ds_volatile_memory_capacity' => 'Lorem ipsum dolor sit amet',
                'information_ds_storage_interface' => 'Lorem ipsum dolor sit amet',
                'information_ds_network' => 'Lorem ipsum dolor sit amet',
                'information_ds_software_version' => 'Lorem ipsum dolor sit amet',
                'information_ds_operating_system_version' => 'Lorem ipsum dolor sit amet',
                'information_note' => 'Lorem ipsum dolor sit amet',
                'information_best' => 'Lorem ipsum dolor sit amet',
                'ior_easy_write' => 1.5,
                'ior_easy_read' => 1.5,
                'ior_hard_write' => 1.5,
                'ior_hard_read' => 1.5,
                'mdtest_easy_write' => 1.5,
                'mdtest_easy_stat' => 1.5,
                'mdtest_easy_delete' => 1.5,
                'mdtest_hard_write' => 1.5,
                'mdtest_hard_read' => 1.5,
                'mdtest_hard_stat' => 1.5,
                'mdtest_hard_delete' => 1.5,
                'find_easy' => 1.5,
                'find_hard' => 1.5,
                'find_mixed' => 1.5,
                'marker_score' => 'Lorem ipsum dolor sit amet',
                'marker_md' => 'Lorem ipsum dolor sit amet',
                'storage_data' => 'Lorem ipsum dolor sit amet, aliquet feugiat. Convallis morbi fringilla gravida, phasellus feugiat dapibus velit nunc, pulvinar eget sollicitudin venenatis cum nullam, vivamus ut a sed, mollitia lectus. Nulla vestibulum massa neque ut et, id hendrerit sit, feugiat in taciti enim proin nibh, tempor dignissim, rhoncus duis vestibulum nunc mattis convallis.',
                'status' => 'Lorem ipsum dolor sit amet, aliquet feugiat. Convallis morbi fringilla gravida, phasellus feugiat dapibus velit nunc, pulvinar eget sollicitudin venenatis cum nullam, vivamus ut a sed, mollitia lectus. Nulla vestibulum massa neque ut et, id hendrerit sit, feugiat in taciti enim proin nibh, tempor dignissim, rhoncus duis vestibulum nunc mattis convallis.',
                'include_in_io500' => 1,
                'valid_from' => '2021-08-28',
                'valid_to' => '2021-08-28',
                'cdcl_url' => 'Lorem ipsum dolor sit amet',
                // Columns the server requires (NOT NULL, no default) that post-date this
                // fixture: Cake 5 builds the table from tests/schema.sql, not a $fields array.
                'information_client_architecture' => 'x86_64',
                'information_client_clock' => '2.4GHz',
                'information_client_cores_per_socket' => 1,
                'information_client_dpdk' => 0,
                'information_client_interconnect_links' => 1,
                'information_client_interconnect_rdma' => 0,
                'information_client_interconnect_type' => 'Lorem ipsum dolor sit amet',
                'information_client_interconnect_vendor' => 'Lorem ipsum dolor sit amet',
                'information_client_model' => 'Lorem ipsum dolor sit amet',
                'information_client_sockets' => 1,
                'information_client_spdk' => 0,
                'information_client_volatile_memory_capacity' => 'Lorem ipsum dolor sit amet',
                'ior_easy_read_random' => 1.5,
                'job_output' => 'job.out',
                'job_output_dir' => 'webroot/files/submissions/hash/',
                'job_output_size' => 1,
                'job_output_type' => 'text/plain',
                'job_script' => 'job.sh',
                'job_script_dir' => 'webroot/files/submissions/hash/',
                'job_script_size' => 1,
                'job_script_type' => 'text/plain',
                'repository_url' => 'https://example.org/io500',
                'result_tar' => 'result.tar',
                'result_tar_dir' => 'webroot/files/submissions/hash/',
                'result_tar_size' => 1,
                'result_tar_type' => 'application/x-tar',
                'status_old' => '',
                'system_information' => 'system.txt',
                'system_information_dir' => 'webroot/files/submissions/hash/',
                'system_information_size' => 1,
                'system_information_type' => 'text/plain',
                'user_id' => '1',
            ],
        ];
        parent::init();
    }
}
