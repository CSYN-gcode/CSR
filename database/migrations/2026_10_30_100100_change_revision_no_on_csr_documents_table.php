<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

class ChangeRevisionNoOnCsrDocumentsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * Raw ALTER because doctrine/dbal (needed for ->change()) is not installed.
     * Existing values are kept; strict-mode MySQL fails instead of truncating values over 20 chars.
     *
     * @return void
     */
    public function up()
    {
        DB::statement('ALTER TABLE csr_documents MODIFY revision_no VARCHAR(20) NULL');
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        DB::statement('ALTER TABLE csr_documents MODIFY revision_no VARCHAR(255) NULL');
    }
}
