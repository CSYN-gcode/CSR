<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateCsrEmailRecipientsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('csr_email_recipients', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('csr_id')->index()->comment('References csr_documents.id');
            $table->unsignedBigInteger('recipient_id')->index()->comment('References yec_email_recipients.id');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('csr_email_recipients');
    }
}
