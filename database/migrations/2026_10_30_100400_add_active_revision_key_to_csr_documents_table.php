<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddActiveRevisionKeyToCsrDocumentsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * Blocks the same document_no + revision_no (case-insensitive) from existing twice,
     * unless the other row is Cancelled (status 3) or soft-deleted. MySQL computes the key;
     * it is NULL for Cancelled/deleted rows and rows without document_no/revision_no,
     * and a UNIQUE index allows any number of NULLs.
     *
     * Length 71 = document_no (50) + '|' + revision_no (20).
     * Index size: 71 chars x 4 bytes (utf8mb4) = 284 bytes, under MySQL 5.7's 767-byte limit.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('csr_documents', function (Blueprint $table) {
            $table->string('active_revision_key', 71)->nullable()->after('revision_no')->storedAs(
                "CASE WHEN status <> 3 AND deleted_at IS NULL AND document_no IS NOT NULL AND revision_no IS NOT NULL "
                . "THEN CONCAT(UPPER(document_no), '|', UPPER(revision_no)) END"
            );
            $table->unique('active_revision_key');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('csr_documents', function (Blueprint $table) {
            $table->dropUnique(['active_revision_key']);
            $table->dropColumn('active_revision_key');
        });
    }
}
