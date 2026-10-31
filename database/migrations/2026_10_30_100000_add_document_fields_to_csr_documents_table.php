<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddDocumentFieldsToCsrDocumentsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('csr_documents', function (Blueprint $table) {
            // Not unique: one row per revision of the same document
            $table->string('document_no', 50)->nullable()->after('control_no')->index();
            $table->string('document_title')->nullable()->after('document_no');
            $table->date('review_due_date')->nullable()->after('change_description');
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
            $table->dropIndex(['document_no']);
            $table->dropColumn(['document_no', 'document_title', 'review_due_date']);
        });
    }
}
