<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateCsrScmApprovalsTable extends Migration
{
    /**
     * Step 4: one row per submission to SCM. A disapproval sends the CSR back to QAS; the next submission is a new round.
     * Separate from csr_approvals (Section Head / QAS Head), whose logic reads every row of a CSR.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('csr_scm_approvals', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('csr_id')->comment('References csr_documents.id');
            $table->unsignedSmallInteger('round')->comment('1 = first submission to SCM, 2 = after the first disapproval, ...');
            $table->unsignedSmallInteger('matrix_version_no')->comment('CSR Matrix version submitted; 1 = the DCC file');
            $table->unsignedBigInteger('submitted_by')->nullable()->comment('References users.id (QAS Staff)');
            $table->timestamp('submitted_at')->nullable();
            $table->unsignedTinyInteger('status')->default(0)->comment('0 - Pending, 1 - Approved, 2 - Disapproved');
            $table->unsignedBigInteger('acted_by')->nullable()->comment('References users.id (SCM Approver)');
            $table->timestamp('acted_at')->nullable();
            $table->text('remarks')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->unique(['csr_id', 'round'], 'csr_scm_approvals_csr_round_unique');
        });
    }

    /**
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('csr_scm_approvals');
    }
}
