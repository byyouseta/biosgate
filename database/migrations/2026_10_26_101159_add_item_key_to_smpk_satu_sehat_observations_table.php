<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddItemKeyToSmpkSatuSehatObservationsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('smpk_satu_sehat_observations', function (Blueprint $table) {
            $table->string('item_key', 100)
                ->nullable()
                ->after('variable_key');
            $table->dropUnique('smpk_observation_variable_unique');

            $table->unique(
                ['smpk_case_id', 'variable_key', 'item_key'],
                'smpk_observation_variable_item_unique'
            );
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('smpk_satu_sehat_observations', function (Blueprint $table) {
            $table->dropColumn('item_key');
            $table->dropUnique('smpk_observation_variable_item_unique');

            $table->unique(
                ['smpk_case_id', 'variable_key'],
                'smpk_observation_variable_unique'
            );
        });
    }
}
