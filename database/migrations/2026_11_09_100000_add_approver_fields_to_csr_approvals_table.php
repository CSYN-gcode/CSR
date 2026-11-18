<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AddApproverFieldsToCsrApprovalsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * One row per approval step per round (the QAS Head row is created only after the Section Head approves):
     *   approval_level  1 - Section Head, 2 - QAS Head
     *   status          0 - Pending, 1 - Approved, 2 - Disapproved
     *   round           1, 2, 3... a new round each time the CSR is sent for approval; the current
     *                   round is the highest round of that CSR. Old rounds are never changed.
     *
     * The unique key stops the same round/step being created twice. It starts with round (not csr_id)
     * on purpose: an index starting with csr_id would replace the index MySQL created for the
     * csr_id foreign key, and down() could then not drop it (error 1553).
     * Key size: 2 (round) + 20 x 4 + 2 (approval_level, utf8mb4) + 8 (csr_id) = 92 bytes.
     *
     * @return void
     */
    public function up()
    {
        // VARCHAR(255) -> VARCHAR(20) to keep the unique key short; it only holds '1' or '2'
        DB::statement("ALTER TABLE csr_approvals MODIFY approval_level VARCHAR(20) NULL COMMENT '1 - Section Head, 2 - QAS Head'");

        Schema::table('csr_approvals', function (Blueprint $table) {
            $table->unsignedSmallInteger('round')->default(1)->after('csr_id')->comment('Approval round; the highest round is the current one');
            $table->unsignedBigInteger('assigned_user_id')->nullable()->after('approval_level')->comment('References users.id; set for Section Head, NULL for QAS Head');
            $table->unsignedBigInteger('acted_by')->nullable()->after('status')->comment('References users.id; who approved/disapproved');
            $table->timestamp('acted_at')->nullable()->after('acted_by');

            $table->index('assigned_user_id');
            $table->unique(['round', 'approval_level', 'csr_id'], 'csr_approvals_round_level_csr_unique');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('csr_approvals', function (Blueprint $table) {
            $table->dropUnique('csr_approvals_round_level_csr_unique');
            $table->dropIndex(['assigned_user_id']);
            $table->dropColumn(['round', 'assigned_user_id', 'acted_by', 'acted_at']);
        });

        DB::statement("ALTER TABLE csr_approvals MODIFY approval_level VARCHAR(255) NULL COMMENT '1 - Section Head, 2 - QAS Validation'");
    }
}
