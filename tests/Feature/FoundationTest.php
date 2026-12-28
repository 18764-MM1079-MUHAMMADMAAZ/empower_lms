<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class FoundationTest extends TestCase
{
    /** Not RefreshDatabase: its wrapping transaction would hide what a commit or rollback does. */
    use DatabaseTruncation;

    public function test_the_database_connection_uses_utc(): void
    {
        $this->assertSame('+00:00', DB::scalar('select @@session.time_zone'));
    }

    public function test_a_job_is_queued_only_once_the_transaction_commits(): void
    {
        config(['queue.default' => 'database']);

        DB::transaction(function (): void {
            dispatch(fn () => null);

            $this->assertDatabaseEmpty('jobs');
        });

        $this->assertDatabaseCount('jobs', 1);
    }

    public function test_a_job_from_a_rolled_back_transaction_is_never_queued(): void
    {
        config(['queue.default' => 'database']);

        try {
            DB::transaction(function (): void {
                dispatch(fn () => null);

                throw new RuntimeException('Roll back.');
            });
        } catch (RuntimeException) {
            // Expected.
        }

        $this->assertDatabaseEmpty('jobs');
    }
}
