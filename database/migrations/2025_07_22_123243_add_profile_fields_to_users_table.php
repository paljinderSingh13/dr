<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
   public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('specialist_in')->nullable();
            $table->text('education')->nullable();
            $table->text('detail')->nullable();
            $table->text('awards')->nullable();
            $table->string('organization')->nullable();
            $table->text('address');
            $table->string('state');
            $table->string('city');
            $table->string('phone');
            $table->tinyInteger('status')->default(1);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'specialist_in',
                'education',
                'detail',
                'awards',
                'organization',
                'address',
                'state',
                'city',
                'phone',
                'status',
            ]);
        });
    }
};
