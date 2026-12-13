<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pengajuan_kehadiran', function (Blueprint $table) {
            $table->timestamp('waktu_checkout')->nullable();
            $table->decimal('lat_checkout', 10, 7)->nullable();
            $table->decimal('long_checkout', 10, 7)->nullable();
            $table->decimal('akurasi_checkout', 8, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('pengajuan_kehadiran', function (Blueprint $table) {
            $table->dropColumn(['waktu_checkout', 'lat_checkout', 'long_checkout', 'akurasi_checkout']);
        });
    }
};
