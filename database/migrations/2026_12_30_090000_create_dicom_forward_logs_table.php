<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateDicomForwardLogsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('dicom_forward_logs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('accession_no', 64)->nullable()->index();
            $table->string('patient_name')->nullable();
            $table->string('modality', 16)->nullable();
            $table->string('study_instance_uid', 64)->nullable()->index();
            $table->string('destination_aet', 16);
            $table->string('status', 20)->default('queued')->index();
            $table->string('c_move_status', 8)->nullable();
            $table->unsignedInteger('completed')->default(0);
            $table->unsignedInteger('failed')->default(0);
            $table->unsignedInteger('warning')->default(0);
            $table->unsignedInteger('remaining')->default(0);
            $table->text('error_message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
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
        Schema::dropIfExists('dicom_forward_logs');
    }
}
