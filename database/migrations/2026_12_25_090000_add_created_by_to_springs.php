<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Adding the column copies all 1.4 million springs and blocks writes to them for about half
        // a minute: the full-text index rules out a faster way. The column is empty, so skipping
        // the check of existing rows is safe and saves a second copy for the foreign key.
        Schema::withoutForeignKeyConstraints(function (): void {
            Schema::table('springs', function (Blueprint $table): void {
                // Who added the source. Null for OSM imports, unknown authors and deleted accounts.
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            });
        });
    }

    public function down(): void
    {
        Schema::table('springs', function (Blueprint $table): void {
            $table->dropForeign(['created_by']);
            $table->dropColumn('created_by');
        });
    }
};
