<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateCsrMatrixVersionsTable extends Migration
{
    /**
     * Step 3: CSR Matrix (Excel) versions uploaded by QAS Staff, one row per upload, never overwritten.
     * version_no starts at 2; version 1 is the DCC file in csr_attachments (not copied here).
     *
     * @return void
     */
    public function up()
    {
        Schema::create('csr_matrix_versions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('csr_id')->comment('References csr_documents.id');
            $table->unsignedSmallInteger('version_no')->comment('2, 3, ...; 1 is the DCC CSR Matrix in csr_attachments');
            $table->text('file_name')->comment('Stored name in storage/app/public/file_attachments');
            $table->text('original_name')->nullable();
            $table->text('remarks')->nullable();
            $table->unsignedBigInteger('uploaded_by')->nullable()->comment('References users.id');
            $table->softDeletes();
            $table->timestamps();

            $table->unique(['csr_id', 'version_no'], 'csr_matrix_versions_csr_version_unique');
        });
    }

    /**
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('csr_matrix_versions');
    }
}
