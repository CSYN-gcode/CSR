<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddSectionHeadToCsrEvidencesTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('csr_evidences', function (Blueprint $table) {
            $table->unsignedBigInteger('section_head')->nullable()->after('reviewed_by')->index()->comment('References users.id (position 3 - Section Head)');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('csr_evidences', function (Blueprint $table) {
            $table->dropIndex(['section_head']);
            $table->dropColumn('section_head');
        });
    }
}
