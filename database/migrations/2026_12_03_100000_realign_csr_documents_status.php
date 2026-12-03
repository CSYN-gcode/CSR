<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class RealignCsrDocumentsStatus extends Migration
{
    /**
     * Renumbers csr_documents.status in workflow order, to make room for For QAS Review (Step 3) and
     * For SCM Approval (Step 4). The codes live in App\Models\CsrDocuments (STATUS_* constants).
     *
     *   old -> new
     *    1  ->  1  Pending
     *    -  ->  2  For QAS Review    (new)
     *    -  ->  3  For SCM Approval  (new)
     *    2  ->  4  For Review
     *    4  ->  5  For Approval
     *    5  ->  6  Disapproved
     *    6  ->  7  Done
     *    3  ->  8  Cancelled
     *
     * active_revision_key is computed from "status <> Cancelled", so it is dropped first and re-created with
     * the new Cancelled code. Otherwise the renumbered Cancelled rows would count as active and could hit the unique key.
     * The same rows are active before and after, so re-creating the unique index cannot find new duplicates.
     *
     * BACK UP csr_documents BEFORE RUNNING. Deploy this together with the code that uses the new numbers.
     * Soft-deleted rows are renumbered too. csr_approvals.status (0/1/2) is a different field and is not touched.
     *
     * @return void
     */
    public function up()
    {
        // 1. Drop the computed key that depends on the old Cancelled code
        Schema::table('csr_documents', function (Blueprint $table) {
            $table->dropUnique(['active_revision_key']);
        });
        Schema::table('csr_documents', function (Blueprint $table) {
            $table->dropColumn('active_revision_key');
        });

        // 2. Renumber every row in one statement (CASE reads the old value of each row)
        DB::statement(
            'UPDATE csr_documents SET status = CASE status '
            . 'WHEN 2 THEN 4 WHEN 3 THEN 8 WHEN 4 THEN 5 WHEN 5 THEN 6 WHEN 6 THEN 7 ELSE status END'
        );

        DB::statement(
            "ALTER TABLE csr_documents MODIFY status TINYINT UNSIGNED NOT NULL DEFAULT 1 COMMENT "
            . "'1 - Pending, 2 - For QAS Review, 3 - For SCM Approval, 4 - For Review, 5 - For Approval, 6 - Disapproved, 7 - Done, 8 - Cancelled'"
        );

        // 3. Re-create the key with the new Cancelled code (8)
        $this->addActiveRevisionKey(8);
    }

    /**
     * Back to the old numbers. CSRs at the new statuses 2 (For QAS Review) and 3 (For SCM Approval)
     * have no old equivalent and go back to 1 (Pending).
     *
     * @return void
     */
    public function down()
    {
        Schema::table('csr_documents', function (Blueprint $table) {
            $table->dropUnique(['active_revision_key']);
        });
        Schema::table('csr_documents', function (Blueprint $table) {
            $table->dropColumn('active_revision_key');
        });

        DB::statement(
            'UPDATE csr_documents SET status = CASE status '
            . 'WHEN 2 THEN 1 WHEN 3 THEN 1 WHEN 4 THEN 2 WHEN 5 THEN 4 WHEN 6 THEN 5 WHEN 7 THEN 6 WHEN 8 THEN 3 ELSE status END'
        );

        DB::statement("ALTER TABLE csr_documents MODIFY status TINYINT UNSIGNED NOT NULL DEFAULT 1 COMMENT '1 - Pending, 2 - Done'");

        $this->addActiveRevisionKey(3);
    }

    // Same definition as 2026_10_30_100400_add_active_revision_key_to_csr_documents_table, with the given Cancelled code
    private function addActiveRevisionKey($cancelledStatus){
        $cancelledStatus = (int) $cancelledStatus;

        Schema::table('csr_documents', function (Blueprint $table) use ($cancelledStatus) {
            $table->string('active_revision_key', 71)->nullable()->after('revision_no')->storedAs(
                "CASE WHEN status <> {$cancelledStatus} AND deleted_at IS NULL AND document_no IS NOT NULL AND revision_no IS NOT NULL "
                . "THEN CONCAT(UPPER(document_no), '|', UPPER(revision_no)) END"
            );
            $table->unique('active_revision_key');
        });
    }
}
