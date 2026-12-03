<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateCsrActivityLogsTable extends Migration
{
    /**
     * Activity log of Steps 3 (QAS Review) and 4 (SCM Approval): download, upload, submit, approve, disapprove.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('csr_activity_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('csr_id')->index()->comment('References csr_documents.id');
            $table->string('action', 30)->comment('See App\Models\CsrActivityLogs ACTION_*');
            $table->string('stage', 50)->nullable()->comment('CSR status label when the action happened');
            $table->unsignedBigInteger('user_id')->nullable()->comment('References users.id');
            $table->string('file_ref', 255)->nullable()->comment('e.g. "CSR Matrix v3" or "CSR Manual"');
            $table->unsignedSmallInteger('matrix_version_no')->nullable();
            $table->text('remarks')->nullable();
            $table->timestamps();
        });
    }

    /**
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('csr_activity_logs');
    }
}
